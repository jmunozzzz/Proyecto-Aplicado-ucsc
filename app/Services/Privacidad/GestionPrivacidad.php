<?php

namespace App\Services\Privacidad;

use App\Models\EcCorreoExcluido;
use App\Models\OperacionSysteme;
use App\Models\Persona;
use App\Models\SolicitudDatos;
use App\Models\User;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Systeme\OperacionesSysteme;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Operaciones sensibles sobre los datos de una persona (Ley 21.719): rectificación, bloqueo del
 * tratamiento y anonimización (supresión). Cada una queda en `auditoria_acceso` y, cuando
 * corresponde, se refleja en Systeme.io a través de la cola `operacion_systeme`.
 */
class GestionPrivacidad
{
    /** Datos que se pueden rectificar y su slug en Systeme.io (null = solo local). */
    public const CAMPOS_RECTIFICABLES = [
        'nombres'           => 'first_name',
        'apellidos'         => 'surname',
        'email'             => null, // se envía como «email», no como campo
        'telefono'          => 'phone_number',
        'tipo_documento'    => null,
        'numero_documento'  => null,
        'pais_documento'    => null,
        'pais'              => 'country',
        'region'            => null,
        'ciudad'            => null,
        'fecha_nacimiento'  => null,
        'nivel_educacional' => null,
        'linkedin'          => null,
    ];

    /** Operaciones que reducen el tratamiento: se ejecutan aunque la persona esté bloqueada o anonimizada. */
    public const OPERACIONES_REDUCTIVAS = ['eliminar_contacto', 'dar_de_baja_matricula', 'quitar_etiqueta'];

    public function __construct(
        private OperacionesSysteme $operaciones,
        private RegistroAuditoria $auditoria,
    ) {}

    /**
     * Aplica la rectificación y, si la persona está en Systeme.io, encola la actualización del contacto.
     *
     * @param  array<string, mixed>  $datos  solo claves de CAMPOS_RECTIFICABLES
     * @return list<string> campos que cambiaron
     */
    public function rectificar(Persona $persona, array $datos, SolicitudDatos $solicitud, User $actor): array
    {
        $this->exigirNoAnonimizada($persona);

        return DB::transaction(function () use ($persona, $datos, $solicitud, $actor) {
            $datos = array_intersect_key($datos, self::CAMPOS_RECTIFICABLES);
            $persona->fill($datos);
            $cambios = array_keys($persona->getDirty());
            if ($cambios === []) {
                return [];
            }
            $persona->save();

            if ($persona->id_systeme_contacto) {
                $patch = [];
                $fields = [];
                foreach ($cambios as $campo) {
                    if ($campo === 'email') {
                        $patch['email'] = $persona->email;
                    } elseif (self::CAMPOS_RECTIFICABLES[$campo] !== null) {
                        $fields[] = ['slug' => self::CAMPOS_RECTIFICABLES[$campo], 'value' => (string) ($persona->{$campo} ?? '')];
                    }
                }
                if ($fields !== []) {
                    $patch['fields'] = $fields;
                }
                if ($patch !== []) {
                    $this->operaciones->encolar('actualizar_contacto', ['contact_id' => (string) $persona->id_systeme_contacto, 'datos' => $patch],
                        'rectificacion:' . $solicitud->id . ':' . md5(json_encode($patch)),
                        ['persona_id' => $persona->id, 'solicitada_por' => $actor->usuarioDominio()?->id, 'referencia_tipo' => 'solicitud_datos', 'referencia_id' => $solicitud->id]);
                }
            }

            $this->auditoria->registrar('modificacion', 'persona.rectificacion', $persona->id, null, $actor);
            Log::info('Datos personales rectificados', ['persona_id' => $persona->id, 'solicitud_id' => $solicitud->id, 'campos' => $cambios]);

            return $cambios;
        });
    }

    public function bloquear(Persona $persona, SolicitudDatos $solicitud, User $actor): void
    {
        $this->exigirNoAnonimizada($persona);
        if ($persona->estaBloqueada()) {
            return;
        }

        $persona->forceFill(['bloqueada_en' => now()])->save();
        $this->auditoria->registrar('modificacion', 'persona.bloqueo', $persona->id, null, $actor);
        Log::info('Tratamiento bloqueado', ['persona_id' => $persona->id, 'solicitud_id' => $solicitud->id]);
    }

    /** Levanta el bloqueo y libera las operaciones hacia Systeme.io que quedaron retenidas. */
    public function desbloquear(Persona $persona, SolicitudDatos $solicitud, User $actor): int
    {
        if (! $persona->estaBloqueada()) {
            return 0;
        }

        $persona->forceFill(['bloqueada_en' => null])->save();
        $liberadas = $this->operaciones->liberarDePersona($persona->id);

        $this->auditoria->registrar('modificacion', 'persona.desbloqueo', $persona->id, null, $actor);
        Log::info('Tratamiento desbloqueado', ['persona_id' => $persona->id, 'solicitud_id' => $solicitud->id, 'operaciones_liberadas' => $liberadas]);

        return $liberadas;
    }

    /**
     * Supresión por anonimización. La fila de la persona se conserva (las referencias son RESTRICT)
     * para no perder inscripciones, ventas ni métricas; se reemplazan sus datos identificatorios y
     * las copias en reuniones y matrículas, se revocan sus consentimientos, se cancelan las
     * operaciones pendientes y se encola la eliminación del contacto en Systeme.io.
     *
     * También suprime sus evaluaciones (ver suprimirEvaluaciones): resultados de Evolución Consciente
     * copiados de la planilla y respuestas de los cuestionarios de App NM.
     *
     * @return array{operacion_id: int|null, evaluaciones_ec: int}
     *
     * @throws DomainException si ya estaba anonimizada o tiene una cuenta de acceso activa
     */
    public function anonimizar(Persona $persona, SolicitudDatos $solicitud, User $actor): array
    {
        $resultado = DB::transaction(function () use ($persona, $solicitud, $actor) {
            $persona = Persona::query()->lockForUpdate()->findOrFail($persona->id);
            $this->exigirNoAnonimizada($persona);

            if (Schema::hasTable('usuario') && DB::table('usuario')->where('persona_id', $persona->id)->where('activo', true)->exists()) {
                throw new DomainException('La persona tiene una cuenta de acceso activa al panel. Desactívala antes de anonimizar.');
            }

            $texto = (string) config('privacidad.anonimizacion.texto', 'Anonimizado');
            $correo = 'anonimizado+' . $persona->id . '@' . config('privacidad.anonimizacion.dominio_correo', 'anonimizado.invalid');
            $contactoId = $persona->id_systeme_contacto ? (string) $persona->id_systeme_contacto : null;
            $correoOriginal = (string) $persona->email;

            // Operaciones pendientes que todavía enviarían sus datos: se cancelan
            OperacionSysteme::query()
                ->where('persona_id', $persona->id)
                ->whereIn('estado', [OperacionSysteme::ESTADO_PENDIENTE, OperacionSysteme::ESTADO_FALLIDA])
                ->whereNotIn('tipo', self::OPERACIONES_REDUCTIVAS)
                ->update(['estado' => OperacionSysteme::ESTADO_CANCELADA, 'ultimo_error' => 'Cancelada: persona anonimizada.']);

            $persona->forceFill([
                'nombres'           => $texto,
                'apellidos'         => $texto,
                'email'             => $correo,
                'telefono'          => null,
                'tipo_documento'    => null,
                'numero_documento'  => null,
                'pais_documento'    => null,
                'region'            => null,
                'ciudad'            => null,
                'fecha_nacimiento'  => null,
                'genero'            => null,
                'nivel_educacional' => null,
                'linkedin'          => null,
                'id_systeme_contacto' => null,
                'estado'            => 'inactivo',
                'bloqueada_en'      => null,
                'anonimizada_en'    => now(),
            ])->save();

            if (Schema::hasTable('consentimiento')) {
                DB::table('consentimiento')->where('persona_id', $persona->id)->whereNull('revocado_en')->update(['revocado_en' => now()]);
            }

            // Copias de sus datos en otras tablas
            $solicitudesReunion = Schema::hasTable('solicitud_reunion')
                ? DB::table('solicitud_reunion')->where('persona_id', $persona->id)->pluck('id')
                : collect();
            if ($solicitudesReunion->isNotEmpty()) {
                DB::table('solicitud_reunion')->whereIn('id', $solicitudesReunion)->update([
                    'nombre_completo' => $texto, 'email' => $correo, 'empresa' => $texto, 'cargo' => $texto, 'desafio' => $texto,
                    'notas_reunion' => null, 'proxima_accion' => null,
                ]);
                DB::table('reunion')->whereIn('solicitud_reunion_id', $solicitudesReunion)->update([
                    'invitado_nombre' => null, 'invitado_email' => null, 'invitado_zona_horaria' => null,
                    'enlace_videollamada' => null, 'enlace_cancelar' => null, 'enlace_reprogramar' => null,
                ]);
            }
            if (Schema::hasTable('inscripcion_systeme')) {
                DB::table('inscripcion_systeme')->where('persona_id', $persona->id)->update(['email_contacto' => $correo]);
            }

            // Filas de cargas de nómina (fase 4): datos crudos y normalizados de la persona
            if (Schema::hasTable('carga_nomina_fila')) {
                DB::table('carga_nomina_fila')
                    ->where(fn ($q) => $q->where('persona_id', $persona->id)->orWhere('persona_existente_id', $persona->id))
                    ->update([
                        'datos_crudos' => json_encode(['anonimizado' => true]),
                        'rut' => null, 'nombres' => null, 'apellidos' => null, 'email' => null, 'telefono' => null,
                        'errores' => null, 'avisos' => null,
                    ]);
            }

            $evaluacionesEc = $this->suprimirEvaluaciones($persona->id, $correoOriginal);

            $operacion = null;
            if ($contactoId !== null) {
                $operacion = $this->operaciones->encolar('eliminar_contacto', ['contact_id' => $contactoId],
                    'persona:' . $persona->id . ':' . $contactoId,
                    ['persona_id' => $persona->id, 'solicitada_por' => $actor->usuarioDominio()?->id, 'referencia_tipo' => 'solicitud_datos', 'referencia_id' => $solicitud->id]);
            }

            $this->auditoria->registrar('eliminacion', 'persona.anonimizacion', $persona->id, null, $actor);

            return ['operacion_id' => $operacion?->id, 'evaluaciones_ec' => $evaluacionesEc];
        });

        Log::info('Persona anonimizada', ['persona_id' => $persona->id, 'solicitud_id' => $solicitud->id, 'operacion_id' => $resultado['operacion_id']]);
        $persona->refresh();

        return $resultado;
    }

    /**
     * Supresión de las evaluaciones de la persona (dentro de la transacción de anonimizar):
     *
     * - Evolución Consciente: borra sus filas copiadas (por persona o por correo) y excluye sus correos,
     *   para que la sincronización no las vuelva a traer desde la planilla. La planilla, los informes
     *   en Drive y Gemini quedan fuera de App NM: hay que borrarlos allá (se avisa en el panel).
     * - Cuestionarios de App NM: borra los intentos sin responder y, en los respondidos, las respuestas
     *   una por una e invalida el enlace. Se conserva solo la nota, ligada a la persona anónima.
     *
     * @return int filas de Evolución Consciente borradas
     */
    private function suprimirEvaluaciones(int $personaId, string $correoOriginal): int
    {
        $borradas = 0;

        if (Schema::hasTable('ec_resultado_quiz') && Schema::hasTable('ec_resultado_liderazgo')) {
            $correos = collect([$correoOriginal])
                ->concat(DB::table('ec_resultado_quiz')->where('persona_id', $personaId)->pluck('correo'))
                ->concat(DB::table('ec_resultado_liderazgo')->where('persona_id', $personaId)->pluck('correo'))
                ->map(fn ($c) => mb_strtolower(trim((string) $c)))->filter()->unique()->values();

            foreach (['ec_resultado_quiz', 'ec_resultado_liderazgo'] as $tabla) {
                $borradas += DB::table($tabla)
                    ->where(fn ($q) => $q->where('persona_id', $personaId)->orWhereIn('correo', $correos->all()))
                    ->delete();
            }
            if (Schema::hasTable('ec_correo_excluido')) {
                $correos->each(fn ($c) => EcCorreoExcluido::excluir($c, $personaId));
            }
        }

        if (Schema::hasTable('cuestionario_intento')) {
            $intentos = DB::table('cuestionario_intento')->where('persona_id', $personaId)->get(['id', 'respondido_en']);
            if ($intentos->isNotEmpty()) {
                if (Schema::hasTable('cuestionario_respuesta')) {
                    DB::table('cuestionario_respuesta')->whereIn('intento_id', $intentos->pluck('id'))->delete();
                }
                DB::table('cuestionario_intento')->whereIn('id', $intentos->whereNull('respondido_en')->pluck('id'))->delete();
                foreach ($intentos->whereNotNull('respondido_en') as $intento) {
                    DB::table('cuestionario_intento')->where('id', $intento->id)
                        ->update(['token_hash' => hash('sha256', Str::random(64)), 'vence_en' => now()]);
                }
            }
        }

        return $borradas;
    }

    private function exigirNoAnonimizada(Persona $persona): void
    {
        if ($persona->estaAnonimizada()) {
            throw new DomainException('La persona ya fue anonimizada: sus datos no se pueden modificar.');
        }
    }
}
