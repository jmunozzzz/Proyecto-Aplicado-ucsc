<?php

namespace App\Services\Accesos;

use App\Models\AccesoMovimiento;
use App\Models\InscripcionSysteme;
use App\Models\Licencia;
use App\Models\OperacionSysteme;
use App\Models\Persona;
use App\Models\Programa;
use App\Models\User;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Systeme\OperacionesSysteme;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Dar y quitar a mano el acceso directo (sin licencia de empresa) de una persona a un curso
 * (Gestión de accesos, fase 2). Todo pasa por la cola de Systeme.io y queda en acceso_movimiento
 * y en auditoria_acceso.
 *
 * - Dar acceso: contacto en Systeme.io (si falta) + matrícula. No asigna etiquetas, para no
 *   disparar automatizaciones de Systeme.io.
 * - Quitar acceso: baja de la matrícula + quitar las etiquetas de acceso del curso elegidas.
 * Los accesos por licencia se gestionan en la empresa (App\Services\Licencias\GestionLicencias).
 */
class GestionAccesosDirectos
{
    /** Estados de una operación que todavía puede llegar a Systeme.io. */
    public const OPERACION_EN_CURSO = [
        OperacionSysteme::ESTADO_PENDIENTE,
        OperacionSysteme::ESTADO_EN_PROCESO,
        OperacionSysteme::ESTADO_FALLIDA,
    ];

    /** Referencias de las operaciones creadas por este módulo (las únicas que se pueden cancelar aquí). */
    public const REFERENCIAS = ['acceso_movimiento', 'inscripcion_systeme'];

    public function __construct(
        private OperacionesSysteme $operaciones,
        private RegistroAuditoria $auditoria,
    ) {}

    /**
     * @throws DomainException si la persona o el curso no admiten un acceso directo
     */
    public function otorgar(Persona $persona, Programa $programa, string $motivo, User $actor): AccesoMovimiento
    {
        $motivo = trim($motivo);

        return DB::transaction(function () use ($persona, $programa, $motivo, $actor) {
            // Bloquea a la persona: dos administradores no pueden dar el mismo acceso a la vez
            $persona = Persona::query()->lockForUpdate()->findOrFail($persona->id);
            $this->validarOtorgar($persona, $programa, $motivo);

            $usuarioId = $actor->usuarioDominio()?->id;
            $movimiento = AccesoMovimiento::query()->create([
                'persona_id'  => $persona->id,
                'programa_id' => $programa->id,
                'accion'      => AccesoMovimiento::ACCION_OTORGAR,
                'motivo'      => $motivo,
                'usuario_id'  => $usuarioId,
                'ocurrido_en' => now(),
            ]);

            $contexto = ['persona_id' => $persona->id, 'solicitada_por' => $usuarioId];

            if (blank($persona->id_systeme_contacto)) {
                $contacto = $this->operaciones->encolar('buscar_o_crear_contacto', [
                    'email'  => $persona->email,
                    'campos' => array_filter(['first_name' => $persona->nombres, 'surname' => $persona->apellidos, 'phone_number' => $persona->telefono]),
                ], 'persona:' . $persona->id, $contexto);

                // La misma clave de siempre: si ya falló o se canceló, se vuelve a intentar
                if (in_array($contacto->estado, [OperacionSysteme::ESTADO_FALLIDA, OperacionSysteme::ESTADO_CANCELADA], true)) {
                    $contacto->update(['estado' => OperacionSysteme::ESTADO_FALLIDA]);
                    $this->operaciones->reintentar($contacto);
                }
            }

            // La matrícula resuelve el contacto al ejecutarse (reintenta mientras aún no exista)
            $matricula = $this->operaciones->encolar('matricular', [
                'course_id'   => (string) $programa->id_systeme_curso,
                'access_type' => 'full_access',
            ], 'acceso:' . $movimiento->id . ':matricula',
                $contexto + ['referencia_tipo' => 'acceso_movimiento', 'referencia_id' => $movimiento->id]);

            $movimiento->update(['operacion_id' => $matricula->id]);

            $this->auditoria->registrar('creacion', 'acceso.directo', $movimiento->id, null, $actor);
            Log::info('Acceso directo otorgado', ['movimiento_id' => $movimiento->id, 'operacion_id' => $matricula->id]);

            return $movimiento;
        });
    }

    /**
     * @param  list<string>  $etiquetas  etiquetas de acceso del curso que se quitarán
     *
     * @throws DomainException si la matrícula no es un acceso directo activo
     */
    public function retirar(InscripcionSysteme $inscripcion, string $motivo, array $etiquetas, User $actor): AccesoMovimiento
    {
        $motivo = trim($motivo);

        return DB::transaction(function () use ($inscripcion, $motivo, $etiquetas, $actor) {
            $inscripcion = InscripcionSysteme::query()->lockForUpdate()->findOrFail($inscripcion->id);
            $this->validarRetirar($inscripcion, $motivo);

            $programa = Programa::query()->findOrFail($inscripcion->programa_id);
            // Solo etiquetas configuradas en el curso: nunca un nombre libre enviado en el formulario
            $etiquetas = array_values(array_intersect($programa->etiquetasAcceso(), $etiquetas));

            $usuarioId = $actor->usuarioDominio()?->id;
            $movimiento = AccesoMovimiento::query()->create([
                'persona_id'             => $inscripcion->persona_id,
                'programa_id'            => $programa->id,
                'accion'                 => AccesoMovimiento::ACCION_RETIRAR,
                'motivo'                 => $motivo,
                'inscripcion_systeme_id' => $inscripcion->id,
                'id_systeme_inscripcion' => $inscripcion->id_systeme_inscripcion,
                'etiquetas'              => $etiquetas,
                'usuario_id'             => $usuarioId,
                'ocurrido_en'            => now(),
            ]);

            $contexto = ['persona_id' => $inscripcion->persona_id, 'solicitada_por' => $usuarioId];

            $baja = $this->operaciones->encolar('dar_de_baja_matricula', [
                'enrollment_id' => (string) $inscripcion->id_systeme_inscripcion,
            ], 'acceso:' . $movimiento->id . ':baja',
                $contexto + ['referencia_tipo' => 'inscripcion_systeme', 'referencia_id' => $inscripcion->id]);

            foreach ($etiquetas as $nombre) {
                $this->operaciones->encolar('quitar_etiqueta', [
                    'contact_id' => (string) $inscripcion->id_systeme_contacto,
                    'tag_nombre' => $nombre,
                ], 'acceso:' . $movimiento->id . ':etiqueta:' . mb_strtolower($nombre),
                    $contexto + ['referencia_tipo' => 'acceso_movimiento', 'referencia_id' => $movimiento->id]);
            }

            $movimiento->update(['operacion_id' => $baja->id]);

            $this->auditoria->registrar('modificacion', 'acceso.directo', $movimiento->id, null, $actor);
            Log::info('Acceso directo retirado', ['movimiento_id' => $movimiento->id, 'operacion_id' => $baja->id, 'etiquetas' => count($etiquetas)]);

            return $movimiento;
        });
    }

    /** Por qué no se puede quitar este acceso desde aquí, o null si se puede. */
    public function motivoNoRetirable(InscripcionSysteme $inscripcion): ?string
    {
        try {
            $this->validarRetirar($inscripcion, '-');
        } catch (DomainException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /** Solo las operaciones de este módulo, aún no enviadas: las de licencias se gestionan en la empresa. */
    public function puedeCancelar(OperacionSysteme $operacion): bool
    {
        return in_array($operacion->referencia_tipo, self::REFERENCIAS, true)
            && in_array($operacion->estado, [OperacionSysteme::ESTADO_PENDIENTE, OperacionSysteme::ESTADO_FALLIDA], true);
    }

    public function cancelar(OperacionSysteme $operacion, User $actor): void
    {
        if (! $this->puedeCancelar($operacion)) {
            throw new DomainException('Esta operación no se puede cancelar desde aquí.');
        }

        $this->operaciones->cancelar($operacion);
        $this->auditoria->registrar('modificacion', 'operacion_systeme.cancelacion', $operacion->id, $operacion->empresa_id, $actor);
        Log::info('Operación de acceso cancelada', ['operacion_id' => $operacion->id, 'tipo' => $operacion->tipo]);
    }

    /** Hay una matrícula manual aún sin confirmar para esta persona y curso. */
    public function tieneOtorgamientoEnCurso(int $personaId, int $programaId): bool
    {
        return AccesoMovimiento::query()
            ->where('persona_id', $personaId)->where('programa_id', $programaId)
            ->where('accion', AccesoMovimiento::ACCION_OTORGAR)
            ->whereHas('operacion', fn ($q) => $q->whereIn('estado', self::OPERACION_EN_CURSO))
            ->exists();
    }

    /** Hay una baja aún sin confirmar para esta matrícula. */
    public function tieneBajaEnCurso(InscripcionSysteme $inscripcion): bool
    {
        return OperacionSysteme::query()
            ->where('tipo', 'dar_de_baja_matricula')
            ->where('referencia_tipo', 'inscripcion_systeme')->where('referencia_id', $inscripcion->id)
            ->whereIn('estado', self::OPERACION_EN_CURSO)
            ->exists();
    }

    private function validarOtorgar(Persona $persona, Programa $programa, string $motivo): void
    {
        if ($motivo === '') {
            throw new DomainException('Indica el motivo.');
        }
        if ($persona->estaAnonimizada() || $persona->estaBloqueada()) {
            throw new DomainException('La persona está anonimizada o tiene el tratamiento de datos bloqueado: no se le puede dar acceso.');
        }
        if (blank($persona->email)) {
            throw new DomainException('La persona no tiene correo: Systeme.io lo necesita para crear el contacto.');
        }
        if (blank($programa->id_systeme_curso)) {
            throw new DomainException('El curso no está sincronizado con Systeme.io.');
        }
        if ($this->tieneLicencia($persona->id, $programa->id)) {
            throw new DomainException('La persona tiene una licencia de empresa para este curso: gestiona su acceso desde la ficha de la empresa.');
        }
        $activa = InscripcionSysteme::query()
            ->where('persona_id', $persona->id)->where('programa_id', $programa->id)
            ->where('systeme_activo', true)->exists();
        if ($activa) {
            throw new DomainException('La persona ya tiene acceso activo a este curso.');
        }
        if ($this->tieneOtorgamientoEnCurso($persona->id, $programa->id)) {
            throw new DomainException('Ya hay una matrícula en curso para esta persona y curso. Revísala en «Requiere atención».');
        }
    }

    private function validarRetirar(InscripcionSysteme $inscripcion, string $motivo): void
    {
        if ($motivo === '') {
            throw new DomainException('Indica el motivo.');
        }
        if (! $inscripcion->systeme_activo) {
            throw new DomainException('Esta matrícula ya no está activa en Systeme.io.');
        }
        if ($inscripcion->persona_id === null || $inscripcion->programa_id === null) {
            throw new DomainException('La matrícula no está vinculada a una persona y un curso del panel: vincúlala primero en Inscripciones.');
        }
        if ($this->tieneLicencia($inscripcion->persona_id, $inscripcion->programa_id)) {
            throw new DomainException('El acceso viene de una licencia de empresa: gestiónalo desde la ficha de la empresa.');
        }
        if ($this->tieneBajaEnCurso($inscripcion)) {
            throw new DomainException('La baja de esta matrícula ya está en curso.');
        }
    }

    private function tieneLicencia(int $personaId, int $programaId): bool
    {
        return Licencia::query()
            ->where('persona_id', $personaId)
            ->whereHas('cupo', fn ($q) => $q->where('programa_id', $programaId))
            ->exists();
    }
}
