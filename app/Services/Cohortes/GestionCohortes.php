<?php

namespace App\Services\Cohortes;

use App\Models\Cohorte;
use App\Models\User;
use App\Services\Auditoria\RegistroAuditoria;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Alta, edición, cambios de estado y eliminación de cohortes.
 *
 * Reglas:
 * - Con inscripciones o cupos de contrato vinculados no se cambian la empresa ni el programa
 *   (la base de datos además lo impide para la empresa con el trigger cohorte_bloquear_empresa)
 *   y no se elimina la cohorte.
 * - Los cupos nunca quedan por debajo de los ocupados (inscripciones vigentes + licencias
 *   activas aún sin inscripción; ver OcupacionCohorte).
 * - SENCE: si la empresa usa la franquicia y falta el código SENCE o el folio de acción, la
 *   cohorte se puede crear y editar (borrador), pero iniciarla exige confirmarlo expresamente.
 *
 * Cada operación corre en una transacción que bloquea la fila de la cohorte (SELECT … FOR UPDATE)
 * y queda en auditoria_acceso (recurso «cohorte» o «cohorte.estado»).
 */
class GestionCohortes
{
    public function __construct(
        private RegistroAuditoria $auditoria,
        private OcupacionCohorte $ocupacion,
    ) {}

    /**
     * Cambios de una cohorte existente que romperían sus vínculos o sus cupos.
     *
     * @param  array{programa_id: int|string, empresa_id: int|string|null, cupos: int|string}  $nuevos
     * @return array<string, string> campo => mensaje
     */
    public function erroresActualizacion(Cohorte $cohorte, array $nuevos): array
    {
        if (! $cohorte->exists) {
            return [];
        }

        $errores = [];
        if ($cohorte->tieneVinculos()) {
            $motivo = $this->motivoBloqueo($cohorte);
            if ((int) $nuevos['programa_id'] !== (int) $cohorte->programa_id) {
                $errores['programa_id'] = "La cohorte tiene {$motivo}: no se puede cambiar el programa.";
            }
            $empresaNueva = filled($nuevos['empresa_id'] ?? null) ? (int) $nuevos['empresa_id'] : null;
            $empresaActual = $cohorte->empresa_id !== null ? (int) $cohorte->empresa_id : null;
            if ($empresaNueva !== $empresaActual) {
                $errores['empresa_id'] = "La cohorte tiene {$motivo}: no se puede cambiar la empresa.";
            }
        }

        $ocupados = $this->ocupacion->para($cohorte)['ocupados'];
        if ((int) $nuevos['cupos'] < $ocupados) {
            $errores['cupos'] = 'Hay ' . ($ocupados === 1 ? '1 cupo ocupado' : "{$ocupados} cupos ocupados")
                . ' (inscripciones vigentes y licencias activas): los cupos no pueden ser menos.';
        }

        return $errores;
    }

    public function crear(array $datos, ?User $actor = null): Cohorte
    {
        $cohorte = DB::transaction(function () use ($datos, $actor) {
            $cohorte = new Cohorte($datos);
            $cohorte->estado = Cohorte::ESTADO_PLANIFICADA; // toda cohorte nace como borrador
            $cohorte->save();

            $this->auditoria->registrar('creacion', 'cohorte', $cohorte->id, $cohorte->empresa_id, $actor);

            return $cohorte;
        });

        Log::info('Cohorte creada', ['cohorte_id' => $cohorte->id, 'user_id' => $actor?->id]);

        return $cohorte;
    }

    /**
     * @throws ValidationException si el cambio bloqueado o la reducción de cupos se detectan ya con la fila bloqueada
     */
    public function actualizar(Cohorte $cohorte, array $datos, ?User $actor = null): Cohorte
    {
        return DB::transaction(function () use ($cohorte, $datos, $actor) {
            $cohorte = Cohorte::query()->lockForUpdate()->findOrFail($cohorte->id);

            // Se vuelve a comprobar con la fila bloqueada: entre el formulario y el guardado pudo
            // llegar una inscripción o una licencia.
            $errores = $this->erroresActualizacion($cohorte, [
                'programa_id' => $datos['programa_id'] ?? $cohorte->programa_id,
                'empresa_id'  => array_key_exists('empresa_id', $datos) ? $datos['empresa_id'] : $cohorte->empresa_id,
                'cupos'       => $datos['cupos'] ?? $cohorte->cupos,
            ]);
            if ($errores !== []) {
                throw ValidationException::withMessages($errores);
            }

            unset($datos['estado']); // el estado cambia solo con cambiarEstado()
            $cohorte->fill($datos);
            if ($cohorte->isDirty()) {
                $cambios = array_keys($cohorte->getDirty());
                $cohorte->save();
                $this->auditoria->registrar('modificacion', 'cohorte', $cohorte->id, $cohorte->empresa_id, $actor);
                Log::info('Cohorte actualizada', ['cohorte_id' => $cohorte->id, 'campos' => $cambios, 'user_id' => $actor?->id]);
            }

            return $cohorte;
        });
    }

    /**
     * @return string mensaje para mostrar
     *
     * @throws ValidationException si el cambio no está permitido o falta confirmar la alerta SENCE
     */
    public function cambiarEstado(Cohorte $cohorte, string $estado, bool $confirmaSinSence, ?User $actor = null): string
    {
        return DB::transaction(function () use ($cohorte, $estado, $confirmaSinSence, $actor) {
            $cohorte = Cohorte::query()->with('empresa')->lockForUpdate()->findOrFail($cohorte->id);
            $anterior = $cohorte->estado;

            if (! $cohorte->puedePasarA($estado)) {
                throw ValidationException::withMessages(['estado' => 'Una cohorte ' . mb_strtolower($cohorte->estadoLabel())
                    . ' no puede pasar a «' . (Cohorte::ESTADOS[$estado] ?? $estado) . '».']);
            }

            if ($estado === Cohorte::ESTADO_ACTIVA && ($faltan = $cohorte->faltantesSence()) !== [] && ! $confirmaSinSence) {
                throw ValidationException::withMessages(['confirmar_sin_sence' => 'La empresa usa la franquicia SENCE y la cohorte no tiene '
                    . implode(' ni ', $faltan) . '. Complétalo o confirma que quieres iniciarla igualmente.']);
            }

            $cohorte->estado = $estado;
            $cohorte->save();

            $this->auditoria->registrar('modificacion', 'cohorte.estado', $cohorte->id, $cohorte->empresa_id, $actor);
            Log::info('Cambio de estado de cohorte', ['cohorte_id' => $cohorte->id, 'de' => $anterior, 'a' => $estado, 'user_id' => $actor?->id]);

            return 'La cohorte quedó ' . mb_strtolower($cohorte->estadoLabel()) . '.';
        });
    }

    /** @throws DomainException si tiene registros asociados */
    public function eliminar(Cohorte $cohorte, ?User $actor = null): void
    {
        DB::transaction(function () use ($cohorte, $actor) {
            $cohorte = Cohorte::query()->lockForUpdate()->findOrFail($cohorte->id);

            $dependencias = $cohorte->dependencias();
            if ($dependencias !== []) {
                throw new DomainException('No se puede eliminar: la cohorte tiene ' . implode(', ', $dependencias) . '.');
            }

            $id = $cohorte->id;
            $empresaId = $cohorte->empresa_id;
            $cohorte->delete();

            $this->auditoria->registrar('eliminacion', 'cohorte', $id, $empresaId, $actor);
            Log::info('Cohorte eliminada', ['cohorte_id' => $id, 'user_id' => $actor?->id]);
        });
    }

    /** Texto como «3 inscripciones y 1 cupo de contrato» para explicar un bloqueo. */
    public function motivoBloqueo(Cohorte $cohorte): string
    {
        $partes = [];
        $inscripciones = $cohorte->inscripciones()->count();
        if ($inscripciones > 0) {
            $partes[] = $inscripciones === 1 ? '1 inscripción' : "{$inscripciones} inscripciones";
        }
        $cupos = $cohorte->cupos()->count();
        if ($cupos > 0) {
            $partes[] = $cupos === 1 ? '1 cupo de contrato' : "{$cupos} cupos de contrato";
        }

        return implode(' y ', $partes);
    }
}
