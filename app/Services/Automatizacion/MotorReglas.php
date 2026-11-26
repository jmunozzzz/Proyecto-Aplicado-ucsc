<?php

namespace App\Services\Automatizacion;

use App\Models\CupoContrato;
use App\Models\InteraccionMarketing;
use App\Models\Licencia;
use App\Models\Persona;
use App\Models\ReglaAutomatica;
use App\Models\ReglaEjecucion;
use App\Models\User;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Licencias\GestionLicencias;
use App\Services\Systeme\OperacionesSysteme;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Evalúa las reglas automáticas ante CONTACT_TAG_ADDED / CONTACT_TAG_REMOVED de Systeme.io.
 *
 * Por cada regla activa del evento cuya etiqueta coincide: resuelve la persona, verifica el
 * alcance (empresa), la privacidad (anonimizada / bloqueada) y la protección contra bucles (la
 * misma regla no se ejecuta dos veces para la misma persona en 10 minutos); luego ejecuta la
 * acción. Cada caso deja una fila en regla_ejecucion y en auditoria_acceso (origen «sistema»).
 *
 * «Probar» recorre las mismas decisiones sin efectos y registra el resultado como «simulada».
 */
class MotorReglas
{
    public const MINUTOS_ANTIBUCLE = 10;

    public function __construct(
        private OperacionesSysteme $operaciones,
        private GestionLicencias $licencias,
        private RegistroAuditoria $auditoria,
    ) {}

    /**
     * @param  array{contact?: array, tag?: array}  $payload  cuerpo del webhook CONTACT_TAG_*
     * @return list<ReglaEjecucion>
     */
    public function procesarEvento(string $evento, array $payload, int $eventoId): array
    {
        $contacto = $this->contacto($payload);
        $tag = is_array($payload['tag'] ?? null) ? $payload['tag'] : [];
        $contactoId = isset($contacto['id']) ? (string) $contacto['id'] : null;
        $persona = $this->persona($contactoId, $contacto['email'] ?? null);

        $ejecuciones = [];
        $reglas = ReglaAutomatica::query()->where('evento', $evento)->where('activa', true)->orderBy('id')->get();
        foreach ($reglas as $regla) {
            if (! $this->coincide($regla, $tag)) {
                continue;
            }
            $ejecuciones[] = $this->ejecutar($regla, $persona, $contactoId, $eventoId);
        }

        return $ejecuciones;
    }

    /** Simula la regla para una persona (sin efectos) y deja la traza «simulada». */
    public function probar(ReglaAutomatica $regla, Persona $persona, User $actor): ReglaEjecucion
    {
        $motivo = $this->motivoParaOmitir($regla, $persona, $persona->id_systeme_contacto);

        $ejecucion = ReglaEjecucion::query()->create([
            'regla_id'      => $regla->id,
            'regla_version' => $regla->version,
            'persona_id'    => $persona->id,
            'resultado'     => 'simulada',
            'detalle'       => $motivo === null
                ? ['haria' => $this->descripcionAccion($regla)]
                : ['omitiria' => $motivo],
            'probada_por'   => $actor->usuarioDominio()?->id,
            'ejecutada_en'  => now(),
        ]);
        $this->auditoria->registrar('consulta', 'regla_automatica.prueba', $regla->id, $regla->empresa_id, $actor);

        return $ejecucion;
    }

    // ── Internos ──────────────────────────────────────────────────────────

    private function ejecutar(ReglaAutomatica $regla, ?Persona $persona, ?string $contactoId, int $eventoId): ReglaEjecucion
    {
        $motivo = $this->motivoParaOmitir($regla, $persona, $contactoId);
        if ($motivo !== null) {
            return $this->traza($regla, $persona, $eventoId, 'omitida', ['motivo' => $motivo]);
        }

        try {
            $detalle = DB::transaction(fn () => $this->aplicar($regla, $persona, $contactoId, $eventoId));
            $resultado = 'ejecutada';
        } catch (DomainException $e) {
            [$resultado, $detalle] = ['error', ['error' => $e->getMessage()]];
        } catch (Throwable $e) {
            [$resultado, $detalle] = ['error', ['error' => class_basename($e)]];
            Log::warning('Regla automática con error', ['regla_id' => $regla->id, 'error' => class_basename($e)]);
        }

        $traza = $this->traza($regla, $persona, $eventoId, $resultado, $detalle);
        $this->auditoria->registrarSistema('modificacion', 'regla_automatica.ejecucion', $traza->id, $regla->empresa_id);

        return $traza;
    }

    /** null si la regla puede ejecutarse; si no, el motivo (texto para la traza). */
    private function motivoParaOmitir(ReglaAutomatica $regla, ?Persona $persona, ?string $contactoId): ?string
    {
        $tipo = (string) ($regla->accion['tipo'] ?? '');
        $requierePersona = in_array($tipo, ['habilitar_licencia', 'suspender_licencia', 'registrar_interaccion'], true) || $regla->empresa_id !== null;

        if ($persona === null && ($requierePersona || $contactoId === null)) {
            return 'El contacto no está registrado como persona en el panel.';
        }
        if ($persona?->estaAnonimizada()) {
            return 'La persona fue anonimizada (Ley 21.719).';
        }
        if ($persona?->estaBloqueada()) {
            return 'La persona tiene el tratamiento de datos bloqueado (Ley 21.719).';
        }
        if ($regla->empresa_id !== null && ! DB::table('historial_laboral')->where('persona_id', $persona->id)
            ->where('empresa_id', $regla->empresa_id)->whereNull('fecha_fin')->exists()) {
            return 'La persona no tiene vínculo vigente con la empresa de la regla.';
        }
        if ($persona !== null && ReglaEjecucion::query()->where('regla_id', $regla->id)->where('persona_id', $persona->id)
            ->where('resultado', 'ejecutada')->where('ejecutada_en', '>=', now()->subMinutes(self::MINUTOS_ANTIBUCLE))->exists()) {
            return 'Protección contra bucles: la regla ya se ejecutó para esta persona hace menos de ' . self::MINUTOS_ANTIBUCLE . ' minutos.';
        }

        return null;
    }

    /** @return array<string, mixed> detalle (solo ID) */
    private function aplicar(ReglaAutomatica $regla, ?Persona $persona, ?string $contactoId, int $eventoId): array
    {
        $a = (array) $regla->accion;
        $clave = 'regla:' . $regla->id . ':v' . $regla->version . ':evento:' . $eventoId;
        $contexto = ['persona_id' => $persona?->id, 'empresa_id' => $regla->empresa_id];

        switch ($a['tipo'] ?? '') {
            case 'habilitar_licencia':
                $cupo = CupoContrato::query()->findOrFail((int) ($a['cupo_contrato_id'] ?? 0));
                $existente = Licencia::query()->where('cupo_contrato_id', $cupo->id)->where('persona_id', $persona->id)->first();
                if ($existente?->estado === Licencia::ESTADO_ACTIVA) {
                    return ['licencia_id' => $existente->id, 'nota' => 'ya_activa'];
                }
                if ($existente?->estado === Licencia::ESTADO_SUSPENDIDA) {
                    return ['licencia_id' => $this->licencias->reactivar($existente, null)->id, 'nota' => 'reactivada'];
                }

                return ['licencia_id' => $this->licencias->habilitar($cupo, [$persona->id], null)->first()->id];

            case 'suspender_licencia':
                $licencia = Licencia::query()->where('cupo_contrato_id', (int) ($a['cupo_contrato_id'] ?? 0))
                    ->where('persona_id', $persona->id)->where('estado', Licencia::ESTADO_ACTIVA)->first();
                if ($licencia === null) {
                    return ['nota' => 'sin_licencia_activa'];
                }
                $motivo = filled($a['motivo'] ?? null) ? (string) $a['motivo'] : 'Regla automática «' . $regla->nombre . '»';

                return ['licencia_id' => $this->licencias->suspender($licencia, $motivo, null)->id];

            case 'matricular':
                $op = $this->operaciones->encolar('matricular', array_filter([
                    'course_id'   => (string) ($a['course_id'] ?? ''),
                    'contact_id'  => $contactoId,
                    'access_type' => 'full_access',
                ]), $clave, $contexto);

                return ['operacion_systeme_id' => $op->id];

            case 'asignar_etiqueta':
            case 'quitar_etiqueta':
                $op = $this->operaciones->encolar($a['tipo'], array_filter([
                    'contact_id' => $contactoId,
                    'tag_id'     => (string) ($a['tag_id'] ?? ''),
                ]), $clave, $contexto);

                return ['operacion_systeme_id' => $op->id];

            case 'registrar_interaccion':
                $interaccion = InteraccionMarketing::query()->create([
                    'persona_id' => $persona->id,
                    'fuente'     => 'systeme.io',
                    'evento'     => mb_substr((string) ($a['evento'] ?? 'regla_automatica'), 0, 255),
                    'campana'    => filled($a['campana'] ?? null) ? mb_substr((string) $a['campana'], 0, 255) : null,
                    'fecha'      => now(),
                ]);

                return ['interaccion_marketing_id' => $interaccion->id];
        }

        throw new DomainException('Acción desconocida: «' . ($a['tipo'] ?? '') . '».');
    }

    private function coincide(ReglaAutomatica $regla, array $tag): bool
    {
        $c = (array) $regla->condicion;
        if (filled($c['tag_id'] ?? null)) {
            return isset($tag['id']) && (string) $tag['id'] === (string) $c['tag_id'];
        }
        if (filled($c['tag_nombre'] ?? null)) {
            return isset($tag['name']) && mb_strtolower(trim((string) $tag['name'])) === mb_strtolower(trim((string) $c['tag_nombre']));
        }

        return false; // una regla sin condición nunca se ejecuta
    }

    /** El contacto viene en «contact» (o anidado «contact.contact» en un ejemplo de la documentación). */
    private function contacto(array $payload): array
    {
        $c = is_array($payload['contact'] ?? null) ? $payload['contact'] : [];

        return is_array($c['contact'] ?? null) ? $c['contact'] : $c;
    }

    private function persona(?string $contactoId, mixed $email): ?Persona
    {
        if ($contactoId !== null) {
            $persona = Persona::query()->where('id_systeme_contacto', $contactoId)->first();
            if ($persona !== null) {
                return $persona;
            }
        }
        if (! is_string($email) || trim($email) === '') {
            return null;
        }
        $coincidencias = Persona::query()->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($email))])->limit(2)->get();

        return $coincidencias->count() === 1 ? $coincidencias->first() : null;
    }

    private function descripcionAccion(ReglaAutomatica $regla): string
    {
        $a = (array) $regla->accion;

        return match ($a['tipo'] ?? '') {
            'habilitar_licencia'    => 'Habilitar (o reactivar) su licencia en el cupo #' . ($a['cupo_contrato_id'] ?? '?'),
            'suspender_licencia'    => 'Suspender su licencia activa en el cupo #' . ($a['cupo_contrato_id'] ?? '?'),
            'matricular'            => 'Matricularla en el curso ' . ($a['course_id'] ?? '?') . ' de Systeme.io',
            'asignar_etiqueta'      => 'Asignarle la etiqueta #' . ($a['tag_id'] ?? '?'),
            'quitar_etiqueta'       => 'Quitarle la etiqueta #' . ($a['tag_id'] ?? '?'),
            'registrar_interaccion' => 'Registrar la interacción «' . ($a['evento'] ?? '') . '»',
            default                 => 'Acción desconocida',
        };
    }

    private function traza(ReglaAutomatica $regla, ?Persona $persona, int $eventoId, string $resultado, array $detalle): ReglaEjecucion
    {
        return ReglaEjecucion::query()->create([
            'regla_id'              => $regla->id,
            'regla_version'         => $regla->version,
            'evento_integracion_id' => $eventoId,
            'persona_id'            => $persona?->id,
            'resultado'             => $resultado,
            'detalle'               => $detalle,
            'ejecutada_en'          => now(),
        ]);
    }
}
