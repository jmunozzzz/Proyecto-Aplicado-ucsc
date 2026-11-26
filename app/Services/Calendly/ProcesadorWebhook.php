<?php

namespace App\Services\Calendly;

use App\Models\Reunion;
use App\Models\SolicitudReunion;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Aplica los webhooks de Calendly (invitee.created / invitee.canceled) ya verificados.
 *
 * - Idempotencia: cada entrega se registra en evento_integracion (proveedor «calendly») con una
 *   clave derivada del tipo, el invitado y el created_at del evento; un reintento ya procesado no
 *   vuelve a aplicarse. Ahí solo se guardan datos de diagnóstico (sin nombres, correos ni respuestas).
 * - Fuera de orden: una cancelación es terminal y nunca la revierte un invitee.created que llegue
 *   después; los datos de una reserva solo se reemplazan con eventos más recientes.
 * - Reprogramación: Calendly envía invitee.canceled (rescheduled = true, new_invitee) e
 *   invitee.created (old_invitee) sin orden garantizado; se enlazan por URI en cualquier orden.
 * - Correlación con la solicitud: tracking.utm_content (el public_id enviado al embed) viaja en el
 *   payload firmado. Si falta, se hereda de la reserva reprogramada o se concilia por correo solo
 *   cuando hay una única solicitud compatible; si hay varias, queda «ambigua» para revisión.
 */
class ProcesadorWebhook
{
    public const EVENTOS = ['invitee.created', 'invitee.canceled'];

    /** Días hacia atrás en que se busca la solicitud para conciliar por correo. */
    private const DIAS_CONCILIACION = 30;

    /**
     * @return array{resultado: string, reunion_id?: int}  resultado: procesado | duplicado | ignorado
     */
    public function procesar(array $evento): array
    {
        $tipo = (string) ($evento['event'] ?? '');
        $payload = is_array($evento['payload'] ?? null) ? $evento['payload'] : [];

        if (! in_array($tipo, self::EVENTOS, true)) {
            return ['resultado' => 'ignorado'];
        }

        $inviteeUri = (string) ($payload['uri'] ?? '');
        $eventoProgramado = is_array($payload['scheduled_event'] ?? null) ? $payload['scheduled_event'] : [];
        if ($inviteeUri === '' || ($eventoProgramado['uri'] ?? '') === '' || empty($eventoProgramado['start_time']) || empty($eventoProgramado['end_time'])) {
            throw new \InvalidArgumentException('Payload de Calendly incompleto: faltan el invitado o el evento programado.');
        }

        $creadoEn = (string) ($evento['created_at'] ?? '');
        $clave = hash('sha256', $tipo . '|' . $inviteeUri . '|' . $creadoEn);

        try {
            return DB::transaction(function () use ($tipo, $payload, $eventoProgramado, $inviteeUri, $creadoEn, $clave) {
                DB::table('evento_integracion')->insertOrIgnore([
                    'proveedor'          => 'calendly',
                    'clave_idempotencia' => $clave,
                    'tipo'               => $tipo,
                    'payload'            => json_encode($this->diagnostico($tipo, $payload, $creadoEn), JSON_UNESCAPED_SLASHES),
                    'recibido_en'        => now(),
                    'intentos'           => 0,
                    'estado'             => 'pendiente',
                ]);

                $registro = DB::table('evento_integracion')
                    ->where('proveedor', 'calendly')->where('clave_idempotencia', $clave)
                    ->lockForUpdate()->first();

                if ($registro->estado === 'procesado') {
                    return ['resultado' => 'duplicado'];
                }

                $reunion = $tipo === 'invitee.created'
                    ? $this->aplicarCreacion($payload, $eventoProgramado, $inviteeUri, $creadoEn)
                    : $this->aplicarCancelacion($payload, $eventoProgramado, $inviteeUri, $creadoEn);

                DB::table('evento_integracion')->where('id', $registro->id)->update([
                    'estado'       => 'procesado',
                    'procesado_en' => now(),
                    'intentos'     => $registro->intentos + 1,
                    'error'        => null,
                ]);

                Log::info('Webhook de Calendly procesado', [
                    'tipo'         => $tipo,
                    'reunion_id'   => $reunion->id,
                    'solicitud_id' => $reunion->solicitud_reunion_id,
                    'estado'       => $reunion->estado,
                    'correlacion'  => $reunion->correlacion,
                ]);

                return ['resultado' => 'procesado', 'reunion_id' => $reunion->id];
            });
        } catch (UniqueConstraintViolationException) {
            // Otra entrega concurrente del mismo evento: Calendly reintentará y la verá procesada.
            return ['resultado' => 'duplicado'];
        } catch (\Throwable $e) {
            $this->registrarError($tipo, $payload, $creadoEn, $clave, $e);
            throw $e;
        }
    }

    private function aplicarCreacion(array $payload, array $ev, string $inviteeUri, string $creadoEn): Reunion
    {
        $reunion = Reunion::query()->where('id_externo_invitado', $inviteeUri)->lockForUpdate()->first();
        $momento = $this->fecha($creadoEn);

        if ($reunion === null) {
            $reunion = new Reunion(['id_externo_invitado' => $inviteeUri, 'estado' => Reunion::ESTADO_CONFIRMADA]);
            $reunion->registrada_en = now();
        }

        // Los datos solo se actualizan con información igual o más reciente; el estado terminal se conserva.
        if ($reunion->ultimo_evento_en === null || $momento === null || $momento->gte($reunion->ultimo_evento_en)) {
            $this->llenarDatos($reunion, $payload, $ev);
            $reunion->ultimo_evento_en = $momento ?? $reunion->ultimo_evento_en;
        }

        // Reprogramación: este invitado reemplaza al anterior
        $anteriorUri = $this->uriDe($payload['old_invitee'] ?? null);
        if ($anteriorUri !== null) {
            $reunion->reprogramada_desde_invitado = $anteriorUri;
        }

        $reunion->actualizado_en = now();
        $reunion->save();

        $afectadas = [$reunion->solicitud_reunion_id];
        if ($anteriorUri !== null) {
            $anterior = Reunion::query()->where('id_externo_invitado', $anteriorUri)->lockForUpdate()->first();
            if ($anterior !== null) {
                $this->enlazarReprogramacion($anterior, $reunion);
                $afectadas[] = $anterior->solicitud_reunion_id;
            }
        }

        // Si una cancelación por reprogramación llegó antes, ya apunta a este invitado
        $previa = Reunion::query()->where('reprogramada_a_invitado', $inviteeUri)->whereKeyNot($reunion->id)->lockForUpdate()->first();
        if ($previa !== null) {
            $this->enlazarReprogramacion($previa, $reunion);
            $afectadas[] = $previa->solicitud_reunion_id;
        }

        $this->correlacionar($reunion, $payload);
        $afectadas[] = $reunion->solicitud_reunion_id;
        $this->recalcular($afectadas);

        return $reunion->refresh();
    }

    private function aplicarCancelacion(array $payload, array $ev, string $inviteeUri, string $creadoEn): Reunion
    {
        $reunion = Reunion::query()->where('id_externo_invitado', $inviteeUri)->lockForUpdate()->first();
        $momento = $this->fecha($creadoEn);
        $nueva = $reunion === null;

        if ($nueva) {
            // La cancelación llegó antes que la creación: el payload trae el evento completo.
            $reunion = new Reunion(['id_externo_invitado' => $inviteeUri]);
            $reunion->registrada_en = now();
        }

        if ($nueva || $reunion->ultimo_evento_en === null || $momento === null || $momento->gte($reunion->ultimo_evento_en)) {
            $this->llenarDatos($reunion, $payload, $ev);
            $reunion->ultimo_evento_en = $momento ?? $reunion->ultimo_evento_en;
        }

        $reprogramada = ($payload['rescheduled'] ?? false) === true;
        $nuevoUri = $this->uriDe($payload['new_invitee'] ?? null);
        $cancelacion = is_array($payload['cancellation'] ?? null) ? $payload['cancellation'] : [];

        $reunion->estado = $reprogramada ? Reunion::ESTADO_REPROGRAMADA : Reunion::ESTADO_CANCELADA;
        $reunion->cancelada_en ??= $this->fecha($cancelacion['created_at'] ?? null) ?? $momento ?? now();
        $reunion->cancelada_por_tipo = $this->texto($cancelacion['canceler_type'] ?? null, 20) ?? $reunion->cancelada_por_tipo;
        $reunion->motivo_cancelacion = $this->texto($cancelacion['reason'] ?? null, 1000) ?? $reunion->motivo_cancelacion;
        if ($reprogramada && $nuevoUri !== null) {
            $reunion->reprogramada_a_invitado = $nuevoUri;
        }
        $reunion->actualizado_en = now();
        $reunion->save();

        $afectadas = [$reunion->solicitud_reunion_id];
        if ($reprogramada && $nuevoUri !== null) {
            $siguiente = Reunion::query()->where('id_externo_invitado', $nuevoUri)->lockForUpdate()->first();
            if ($siguiente !== null) {
                $this->enlazarReprogramacion($reunion, $siguiente);
                $afectadas[] = $siguiente->solicitud_reunion_id;
            }
        }
        // Una reserva nueva que ya llegó puede apuntar a esta como «old_invitee»
        $posterior = Reunion::query()->where('reprogramada_desde_invitado', $inviteeUri)->whereKeyNot($reunion->id)->lockForUpdate()->first();
        if ($posterior !== null) {
            $this->enlazarReprogramacion($reunion, $posterior);
            $afectadas[] = $posterior->solicitud_reunion_id;
        }

        if ($nueva) {
            $this->correlacionar($reunion, $payload);
        }
        $afectadas[] = $reunion->refresh()->solicitud_reunion_id;
        $this->recalcular($afectadas);

        return $reunion->refresh();
    }

    /** Enlaza una reserva reprogramada con su reemplazo y comparte la solicitud entre ambas. */
    private function enlazarReprogramacion(Reunion $anterior, Reunion $nueva): void
    {
        if ($anterior->estado !== Reunion::ESTADO_CANCELADA) {
            $anterior->estado = Reunion::ESTADO_REPROGRAMADA;
        }
        $anterior->reprogramada_a_invitado = $nueva->id_externo_invitado;
        $anterior->actualizado_en = now();

        $nueva->reprogramada_desde_id = $anterior->id;
        $nueva->reprogramada_desde_invitado = $anterior->id_externo_invitado;
        $nueva->actualizado_en = now();

        // La solicitud viaja con la reprogramación cuando solo una de las dos la tiene
        if ($nueva->solicitud_reunion_id === null && $anterior->solicitud_reunion_id !== null) {
            $nueva->solicitud_reunion_id = $anterior->solicitud_reunion_id;
            $nueva->correlacion = 'reprogramacion';
        } elseif ($anterior->solicitud_reunion_id === null && $nueva->solicitud_reunion_id !== null) {
            $anterior->solicitud_reunion_id = $nueva->solicitud_reunion_id;
            $anterior->correlacion = 'reprogramacion';
        }

        $anterior->save();
        $nueva->save();
    }

    /** Busca la solicitud de una reserva que todavía no la tiene. */
    private function correlacionar(Reunion $reunion, array $payload): void
    {
        if ($reunion->solicitud_reunion_id !== null) {
            return;
        }

        // 1. Identificador verificado: utm_content con el public_id de la solicitud
        $utm = $payload['tracking']['utm_content'] ?? null;
        if (is_string($utm) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $utm)) {
            $solicitud = SolicitudReunion::query()->where('public_id', strtolower($utm))->first();
            if ($solicitud !== null) {
                $reunion->solicitud_reunion_id = $solicitud->id;
                $reunion->correlacion = 'utm_content';
                $reunion->save();

                return;
            }
        }

        // 2. Conciliación: solicitudes recientes del mismo correo que aún no tienen reserva
        $email = strtolower(trim((string) $reunion->invitado_email));
        if ($email === '') {
            $reunion->correlacion = 'pendiente_revision';
            $reunion->save();

            return;
        }
        $referencia = $this->fecha($payload['created_at'] ?? null) ?? now();
        $candidatas = SolicitudReunion::query()
            ->where('email', $email)
            ->where('solicitado_en', '>=', $referencia->copy()->subDays(self::DIAS_CONCILIACION))
            ->where('solicitado_en', '<=', $referencia->copy()->addHour())
            ->whereDoesntHave('reuniones')
            ->limit(2)
            ->pluck('id');

        if ($candidatas->count() === 1) {
            $reunion->solicitud_reunion_id = $candidatas->first();
            $reunion->correlacion = 'conciliacion_email';
        } else {
            $reunion->correlacion = $candidatas->count() > 1 ? 'ambigua' : 'pendiente_revision';
        }
        $reunion->save();
    }

    private function llenarDatos(Reunion $reunion, array $payload, array $ev): void
    {
        $anfitrion = is_array($ev['event_memberships'][0] ?? null) ? $ev['event_memberships'][0] : [];
        $ubicacion = is_array($ev['location'] ?? null) ? $ev['location'] : [];

        $reunion->proveedor = 'calendly';
        $reunion->id_externo_evento = (string) $ev['uri'];
        $reunion->inicio = $this->fecha($ev['start_time']);
        $reunion->fin = $this->fecha($ev['end_time']);
        $reunion->invitado_nombre = $this->texto($payload['name'] ?? null, 255);
        $reunion->invitado_email = ($e = $this->texto($payload['email'] ?? null, 255)) !== null ? strtolower($e) : null;
        $reunion->invitado_zona_horaria = $this->texto($payload['timezone'] ?? null, 64);
        $reunion->responsable_nombre = $this->texto($anfitrion['user_name'] ?? null, 255);
        $reunion->responsable_email = $this->texto($anfitrion['user_email'] ?? null, 255);
        $reunion->responsable_id_externo = $this->texto($anfitrion['user'] ?? null, 512);
        $reunion->enlace_videollamada = $this->url($ubicacion['join_url'] ?? null) ?? $reunion->enlace_videollamada;
        $reunion->enlace_cancelar = $this->url($payload['cancel_url'] ?? null) ?? $reunion->enlace_cancelar;
        $reunion->enlace_reprogramar = $this->url($payload['reschedule_url'] ?? null) ?? $reunion->enlace_reprogramar;
    }

    /** @param  array<int, int|null>  $solicitudes */
    private function recalcular(array $solicitudes): void
    {
        foreach (array_unique(array_filter($solicitudes)) as $id) {
            SolicitudReunion::query()->find($id)?->recalcularEstado();
        }
    }

    /** Datos mínimos para diagnóstico: sin nombre, correo, respuestas ni enlaces personales. */
    private function diagnostico(string $tipo, array $payload, string $creadoEn): array
    {
        return [
            'event'               => $tipo,
            'created_at'          => $creadoEn,
            'invitee'             => $payload['uri'] ?? null,
            'scheduled_event'     => $payload['scheduled_event']['uri'] ?? null,
            'status'              => $payload['status'] ?? null,
            'rescheduled'         => $payload['rescheduled'] ?? null,
            'old_invitee'         => $this->uriDe($payload['old_invitee'] ?? null),
            'new_invitee'         => $this->uriDe($payload['new_invitee'] ?? null),
            'utm_content_present' => isset($payload['tracking']['utm_content']),
        ];
    }

    private function registrarError(string $tipo, array $payload, string $creadoEn, string $clave, \Throwable $e): void
    {
        $mensaje = mb_substr(class_basename($e) . ': ' . $e->getMessage(), 0, 500);
        try {
            $existente = DB::table('evento_integracion')->where('proveedor', 'calendly')->where('clave_idempotencia', $clave)->first();
            if ($existente === null) {
                DB::table('evento_integracion')->insert([
                    'proveedor' => 'calendly', 'clave_idempotencia' => $clave, 'tipo' => $tipo,
                    'payload' => json_encode($this->diagnostico($tipo, $payload, $creadoEn), JSON_UNESCAPED_SLASHES),
                    'recibido_en' => now(), 'intentos' => 1, 'estado' => 'error', 'error' => $mensaje,
                ]);
            } elseif ($existente->estado !== 'procesado') {
                DB::table('evento_integracion')->where('id', $existente->id)->update([
                    'intentos' => $existente->intentos + 1, 'estado' => 'error', 'error' => $mensaje,
                ]);
            }
        } catch (\Throwable) {
            // El registro de diagnóstico nunca debe ocultar el error original.
        }

        Log::warning('Error al procesar webhook de Calendly', ['tipo' => $tipo, 'error' => class_basename($e)]);
    }

    private function uriDe(mixed $valor): ?string
    {
        if (is_array($valor)) {
            $valor = $valor['uri'] ?? null;
        }

        return is_string($valor) && $valor !== '' ? mb_substr($valor, 0, 512) : null;
    }

    private function fecha(mixed $valor): ?Carbon
    {
        if (! is_string($valor) || $valor === '') {
            return null;
        }
        try {
            return Carbon::parse($valor)->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    private function texto(mixed $valor, int $max): ?string
    {
        return is_string($valor) && trim($valor) !== '' ? mb_substr(trim($valor), 0, $max) : null;
    }

    private function url(mixed $valor): ?string
    {
        return is_string($valor) && preg_match('#^https://#i', $valor) ? mb_substr($valor, 0, 2048) : null;
    }
}
