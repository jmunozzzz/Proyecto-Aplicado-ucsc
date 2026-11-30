<?php

namespace App\Services\Cuestionarios;

use App\Mail\EnlaceEvaluacion;
use App\Models\Cuestionario;
use App\Models\CuestionarioAlternativa;
use App\Models\CuestionarioIntento;
use App\Models\CuestionarioPregunta;
use App\Models\Persona;
use App\Models\User;
use App\Services\Systeme\OperacionesSysteme;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Intentos de los cuestionarios por módulo: enlace personal, respuestas y nota.
 *
 * - Cada persona tiene un intento (numero 1). Un administrador puede habilitar otro solo si el
 *   último ya fue respondido.
 * - El enlace vence a los DIAS_VIGENCIA días. Enviarlo de nuevo genera otro token (el anterior deja
 *   de servir) y renueva el vencimiento; no se puede pedir otro correo antes de ESPERA_REENVIO_MIN.
 * - Las respuestas se guardan una a una; al enviar se exige haber respondido todas y se calcula la
 *   nota con EscalaNota y la exigencia del cuestionario. Un intento enviado no cambia más.
 * - Un cuestionario con intentos iniciados no se puede despublicar (GestionCuestionarios), así que
 *   las preguntas no cambian mientras alguien responde.
 * - Fase 4: el enlace sale solo al llegar «módulo completado» (enviarAutomatico), hay un recordatorio
 *   a los DIAS_RECORDATORIO días (evaluaciones:recordar) y el resultado se refleja en Systeme.io con
 *   la etiqueta «Eval · programa · M# · Aprobado/Reprobado».
 */
class GestionIntentos
{
    public const DIAS_VIGENCIA = 14;
    public const ESPERA_REENVIO_MIN = 2;
    public const DIAS_RECORDATORIO = 3;

    public function __construct(private OperacionesSysteme $operaciones) {}

    /**
     * Envío automático (aviso «módulo completado» de Systeme.io o envío masivo del panel): solo si el
     * cuestionario está publicado y la persona aún no tiene ningún intento. Nunca lanza excepción.
     */
    public function enviarAutomatico(Cuestionario $cuestionario, Persona $persona): bool
    {
        if (! $cuestionario->publicado() || $this->ultimoIntento($cuestionario, $persona) !== null) {
            return false;
        }

        try {
            $this->enviarEnlace($cuestionario, $persona);

            return true;
        } catch (DomainException $e) {
            Log::info('Enlace de evaluación automático no enviado', ['cuestionario_id' => $cuestionario->id, 'persona_id' => $persona->id, 'motivo' => $e->getMessage()]);

            return false;
        }
    }

    /** Personas que completaron el módulo y todavía no recibieron la evaluación. */
    public function completaronSinEnlace(Cuestionario $cuestionario): Builder
    {
        return Persona::query()
            ->whereIn('id', DB::table('modulo_completado')->where('modulo_id', $cuestionario->modulo_id)->whereNotNull('persona_id')->select('persona_id'))
            ->whereNotIn('id', CuestionarioIntento::query()->where('cuestionario_id', $cuestionario->id)->select('persona_id'))
            ->whereNull('anonimizada_en')->whereNull('bloqueada_en')
            ->whereNotNull('email')->where('email', '<>', '');
    }

    /** @return array{enviados: int, pendientes: int} pendientes = los que quedaron para otro envío */
    public function enviarAQuienesCompletaron(Cuestionario $cuestionario, int $limite = 200): array
    {
        if (! $cuestionario->publicado()) {
            throw new DomainException('Publica el cuestionario antes de enviarlo.');
        }

        $enviados = 0;
        foreach ($this->completaronSinEnlace($cuestionario)->orderBy('id')->limit($limite)->get() as $persona) {
            $enviados += $this->enviarAutomatico($cuestionario, $persona) ? 1 : 0;
        }

        return ['enviados' => $enviados, 'pendientes' => $this->completaronSinEnlace($cuestionario)->count()];
    }

    /**
     * Intentos sin responder cuyo enlace se envió hace DIAS_RECORDATORIO días o más, sin recordatorio
     * previo, que aún no vencen y cuyo cuestionario sigue publicado.
     */
    public function porRecordar(): Builder
    {
        return CuestionarioIntento::query()
            ->whereNull('respondido_en')
            ->whereNull('recordatorio_enviado_en')
            ->whereNotNull('correo_enviado_en')
            ->where('correo_enviado_en', '<=', now()->subDays(self::DIAS_RECORDATORIO))
            ->where('vence_en', '>', now())
            ->whereHas('cuestionario', fn ($q) => $q->where('estado', Cuestionario::ESTADO_PUBLICADO))
            ->whereHas('persona', fn ($q) => $q->whereNull('anonimizada_en')->whereNull('bloqueada_en')->whereNotNull('email'));
    }

    /**
     * Envía el recordatorio con un enlace nuevo (el token solo existe como hash, así que se genera
     * otro; el anterior deja de servir). Conserva el vencimiento y lo respondido.
     */
    public function recordar(CuestionarioIntento $intento): bool
    {
        $token = Str::random(48);

        $marcado = DB::transaction(function () use ($intento, $token) {
            $actual = CuestionarioIntento::query()->whereKey($intento->id)->lockForUpdate()->first();
            if ($actual === null || $actual->respondido() || $actual->recordatorio_enviado_en !== null || $actual->vencido()) {
                return false;
            }
            $actual->update(['token_hash' => CuestionarioIntento::hashToken($token), 'recordatorio_enviado_en' => now()]);

            return true;
        });
        if (! $marcado) {
            return false;
        }

        $intento = $intento->fresh(['cuestionario.modulo.programa', 'persona']);
        Mail::to(mb_strtolower(trim((string) $intento->persona->email)))
            ->send(new EnlaceEvaluacion($intento, route('evaluacion.show', ['token' => $token]), self::DIAS_VIGENCIA, recordatorio: true));
        Log::info('Recordatorio de evaluación enviado', ['intento_id' => $intento->id]);

        return true;
    }

    /** Nombre de la etiqueta de Systeme.io para el resultado de un cuestionario. */
    public static function nombreEtiqueta(Cuestionario $cuestionario, bool $aprobado): string
    {
        $modulo = $cuestionario->modulo;
        $programa = mb_strimwidth((string) $modulo->programa->nombre, 0, 80, '…');

        return "Eval · {$programa} · M{$modulo->orden} · " . ($aprobado ? 'Aprobado' : 'Reprobado');
    }

    /**
     * Pone en Systeme.io la etiqueta del resultado y quita la contraria (por si un intento anterior
     * tuvo otro resultado). Va por la cola operacion_systeme; sin contacto de Systeme no se encola.
     */
    private function etiquetarResultado(CuestionarioIntento $intento): void
    {
        $persona = $intento->persona;
        if ($persona->id_systeme_contacto === null || $persona->id_systeme_contacto === '') {
            Log::info('Resultado de evaluación sin etiquetar: la persona no tiene contacto en Systeme.io', ['intento_id' => $intento->id]);

            return;
        }

        $cuestionario = $intento->cuestionario->loadMissing('modulo.programa');
        $contexto = ['persona_id' => $persona->id, 'referencia_tipo' => 'cuestionario_intento', 'referencia_id' => $intento->id];

        try {
            $this->operaciones->encolar('asignar_etiqueta', ['tag_nombre' => self::nombreEtiqueta($cuestionario, $intento->aprobado)],
                "evaluacion:{$intento->id}:asignar", $contexto);
            $this->operaciones->encolar('quitar_etiqueta', ['tag_nombre' => self::nombreEtiqueta($cuestionario, ! $intento->aprobado)],
                "evaluacion:{$intento->id}:quitar", $contexto);
        } catch (\Throwable $e) {
            // La nota ya quedó guardada: un problema con la cola no debe afectar al trabajador
            Log::warning('No se pudo encolar la etiqueta de la evaluación', ['intento_id' => $intento->id, 'error' => class_basename($e)]);
        }
    }

    /**
     * Crea o renueva el enlace de la persona y se lo envía por correo.
     *
     * @return array{intento: CuestionarioIntento, enlace: string}
     *
     * @throws DomainException si no corresponde enviarlo
     */
    public function enviarEnlace(Cuestionario $cuestionario, Persona $persona, bool $respetarEspera = false): array
    {
        if (! $cuestionario->publicado()) {
            throw new DomainException('El cuestionario no está publicado.');
        }
        if ($persona->estaAnonimizada() || $persona->estaBloqueada()) {
            throw new DomainException('El tratamiento de datos de esta persona está suprimido o bloqueado: no se le envían evaluaciones.');
        }
        $email = mb_strtolower(trim((string) $persona->email));
        if ($email === '') {
            throw new DomainException('La persona no tiene correo registrado.');
        }

        $token = Str::random(48);

        $intento = DB::transaction(function () use ($cuestionario, $persona, $token, $respetarEspera) {
            Persona::query()->whereKey($persona->id)->lockForUpdate()->first();
            $ultimo = $this->ultimoIntento($cuestionario, $persona);

            if ($ultimo?->respondido()) {
                throw new DomainException('Esta persona ya respondió el cuestionario. Si corresponde, habilítale otro intento.');
            }
            if ($respetarEspera && $ultimo?->correo_enviado_en?->gt(now()->subMinutes(self::ESPERA_REENVIO_MIN))) {
                throw new DomainException('Ya se envió un enlace hace poco. Espera unos minutos antes de pedir otro.');
            }

            $datos = [
                'token_hash'        => CuestionarioIntento::hashToken($token),
                'vence_en'          => now()->addDays(self::DIAS_VIGENCIA),
                'correo_enviado_en' => now(),
            ];

            if ($ultimo === null) {
                return CuestionarioIntento::create($datos + ['cuestionario_id' => $cuestionario->id, 'persona_id' => $persona->id, 'numero' => 1]);
            }

            $ultimo->update($datos);

            return $ultimo;
        });

        $enlace = route('evaluacion.show', ['token' => $token]);
        Mail::to($email)->send(new EnlaceEvaluacion($intento->fresh(['cuestionario.modulo.programa', 'persona']), $enlace, self::DIAS_VIGENCIA));
        Log::info('Enlace de evaluación enviado', ['intento_id' => $intento->id, 'cuestionario_id' => $cuestionario->id, 'persona_id' => $persona->id]);

        return ['intento' => $intento, 'enlace' => $enlace];
    }

    /**
     * Habilita un intento adicional (el último debe estar respondido) y envía el enlace.
     *
     * @return array{intento: CuestionarioIntento, enlace: string}
     */
    public function habilitarOtroIntento(Cuestionario $cuestionario, Persona $persona, ?User $actor): array
    {
        DB::transaction(function () use ($cuestionario, $persona, $actor) {
            Persona::query()->whereKey($persona->id)->lockForUpdate()->first();
            $ultimo = $this->ultimoIntento($cuestionario, $persona);
            if ($ultimo === null || ! $ultimo->respondido()) {
                throw new DomainException('Solo se habilita otro intento cuando el anterior ya fue respondido.');
            }

            CuestionarioIntento::create([
                'cuestionario_id' => $cuestionario->id,
                'persona_id'      => $persona->id,
                'numero'          => $ultimo->numero + 1,
                'token_hash'      => CuestionarioIntento::hashToken(Str::random(48)), // se reemplaza al enviar el correo
                'vence_en'        => now()->addDays(self::DIAS_VIGENCIA),
                'habilitado_por'  => $actor?->usuarioDominio()?->id,
            ]);
        });

        return $this->enviarEnlace($cuestionario, $persona);
    }

    /**
     * Pedido desde el recuadro de la lección: si el correo es de una persona que tiene un intento
     * pendiente o que ya completó el módulo, se le envía su enlace. Nunca informa si el correo existe.
     */
    public function solicitarDesdeLeccion(Cuestionario $cuestionario, string $email): void
    {
        $email = mb_strtolower(trim($email));
        $personas = Persona::query()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->limit(2)->get();
        if ($personas->count() !== 1 || ! $cuestionario->publicado()) {
            return;
        }
        $persona = $personas->first();

        $ultimo = $this->ultimoIntento($cuestionario, $persona);
        $completoModulo = DB::table('modulo_completado')
            ->where('persona_id', $persona->id)->where('modulo_id', $cuestionario->modulo_id)->exists();

        if (($ultimo !== null && ! $ultimo->respondido()) || ($ultimo === null && $completoModulo)) {
            try {
                $this->enviarEnlace($cuestionario, $persona, respetarEspera: true);
            } catch (DomainException $e) {
                Log::info('Pedido de enlace de evaluación no atendido', ['cuestionario_id' => $cuestionario->id, 'persona_id' => $persona->id, 'motivo' => $e->getMessage()]);
            }
        }
    }

    public function porToken(string $token): ?CuestionarioIntento
    {
        if (! preg_match('/^[A-Za-z0-9]{48}$/', $token)) {
            return null;
        }

        return CuestionarioIntento::query()->where('token_hash', CuestionarioIntento::hashToken($token))->first();
    }

    /** Disponible para responder: publicado, sin responder y sin vencer. */
    public function abierto(CuestionarioIntento $intento): bool
    {
        return ! $intento->respondido() && ! $intento->vencido() && $intento->cuestionario->publicado();
    }

    public function iniciar(CuestionarioIntento $intento): void
    {
        $this->asegurarAbierto($intento);
        if ($intento->iniciado_en === null) {
            $intento->update(['iniciado_en' => now()]);
        }
    }

    public function responder(CuestionarioIntento $intento, CuestionarioPregunta $pregunta, int $alternativaId): void
    {
        DB::transaction(function () use ($intento, $pregunta, $alternativaId) {
            $intento = CuestionarioIntento::query()->whereKey($intento->id)->lockForUpdate()->firstOrFail();
            $this->asegurarAbierto($intento);

            if ((int) $pregunta->cuestionario_id !== (int) $intento->cuestionario_id) {
                throw new DomainException('La pregunta no corresponde a este cuestionario.');
            }
            $alternativa = CuestionarioAlternativa::query()->whereKey($alternativaId)->where('pregunta_id', $pregunta->id)->first();
            if ($alternativa === null) {
                throw new DomainException('Elige una de las alternativas.');
            }

            $intento->respuestas()->updateOrCreate(
                ['pregunta_id' => $pregunta->id],
                ['alternativa_id' => $alternativa->id, 'es_correcta' => $alternativa->es_correcta, 'respondido_en' => now()]
            );
            if ($intento->iniciado_en === null) {
                $intento->update(['iniciado_en' => now()]);
            }
        });
    }

    /** Cierra el intento y calcula la nota. */
    public function enviar(CuestionarioIntento $intento): CuestionarioIntento
    {
        $intento = $this->cerrar($intento);
        $this->etiquetarResultado($intento->loadMissing('persona'));

        return $intento;
    }

    private function cerrar(CuestionarioIntento $intento): CuestionarioIntento
    {
        return DB::transaction(function () use ($intento) {
            $intento = CuestionarioIntento::query()->whereKey($intento->id)->lockForUpdate()->firstOrFail();
            $this->asegurarAbierto($intento);

            $preguntas = $intento->cuestionario->preguntas()->get(['id', 'puntaje']);
            $respuestas = $intento->respuestas()->get()->keyBy('pregunta_id');
            $faltan = $preguntas->reject(fn ($p) => $respuestas->has($p->id))->count();
            if ($faltan > 0) {
                throw new DomainException($faltan === 1 ? 'Falta responder 1 pregunta.' : "Faltan responder {$faltan} preguntas.");
            }

            $total = (int) $preguntas->sum('puntaje');
            $puntaje = (int) $preguntas->filter(fn ($p) => $respuestas[$p->id]->es_correcta)->sum('puntaje');
            $nota = EscalaNota::nota($puntaje, $total, (float) $intento->cuestionario->exigencia_pct);

            $intento->update([
                'respondido_en' => now(),
                'puntaje'       => $puntaje,
                'puntaje_total' => $total,
                'nota'          => $nota,
                'aprobado'      => EscalaNota::aprueba($nota),
            ]);

            return $intento;
        });
    }

    public function hayIntentosIniciados(Cuestionario $cuestionario): bool
    {
        return $cuestionario->intentos()->whereNotNull('iniciado_en')->exists();
    }

    public function ultimoIntento(Cuestionario $cuestionario, Persona $persona): ?CuestionarioIntento
    {
        return CuestionarioIntento::query()
            ->where('cuestionario_id', $cuestionario->id)->where('persona_id', $persona->id)
            ->orderByDesc('numero')->first();
    }

    private function asegurarAbierto(CuestionarioIntento $intento): void
    {
        if ($intento->respondido()) {
            throw new DomainException('Esta evaluación ya fue enviada.');
        }
        if ($intento->vencido()) {
            throw new DomainException('El enlace venció. Pide uno nuevo.');
        }
        if (! $intento->cuestionario->publicado()) {
            throw new DomainException('La evaluación no está disponible por ahora.');
        }
    }
}
