<?php

namespace App\Services\Licencias;

use App\Models\Cohorte;
use App\Models\Consentimiento;
use App\Models\Contrato;
use App\Models\CupoContrato;
use App\Models\Empresa;
use App\Models\Inscripcion;
use App\Models\Licencia;
use App\Models\LicenciaMovimiento;
use App\Models\OperacionSysteme;
use App\Models\Persona;
use App\Models\User;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Cohortes\OcupacionCohorte;
use App\Services\Privacidad\TextosLegales;
use App\Services\Systeme\AvanceInscripcion;
use App\Services\Systeme\OperacionesSysteme;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Cupos contratados y licencias de colaboradores (Fase 3).
 *
 * Regla central: las licencias «activa» de un cupo nunca superan su `total`. Toda operación que
 * puede ocupar un cupo (habilitar, reactivar) bloquea primero la fila del cupo con
 * SELECT … FOR UPDATE dentro de una transacción; dos administradores que habiliten a la vez
 * quedan en fila y el segundo ve el conteo ya actualizado.
 *
 * Systeme.io: habilitar/reactivar encolan contacto + matrícula (+ etiqueta corporativa);
 * suspender/revocar encolan la baja de la matrícula o cancelan la matrícula aún no enviada.
 * Cada cambio queda en licencia_movimiento y en auditoria_acceso.
 */
class GestionLicencias
{
    public function __construct(
        private OperacionesSysteme $operaciones,
        private RegistroAuditoria $auditoria,
        private TextosLegales $textos,
        private AvanceInscripcion $avance,
        private OcupacionCohorte $ocupacionCohorte,
    ) {}

    // ── Oportunidad ↔ cupo ────────────────────────────────────────────────

    /**
     * Cambios de una oportunidad que dejarían licencias huérfanas o por sobre el total.
     *
     * @param  array{etapa: string, participantes: int, programa_id: int}  $nuevos
     * @return array<string, string> campo => mensaje
     */
    public function erroresCambioContrato(Contrato $contrato, array $nuevos): array
    {
        if (! $contrato->exists) {
            return [];
        }
        $cupo = CupoContrato::query()->where('contrato_id', $contrato->id)->first();
        $activas = $cupo?->activas() ?? 0;
        if ($activas === 0) {
            return [];
        }

        $texto = $activas === 1 ? '1 licencia activa' : "{$activas} licencias activas";
        $errores = [];
        if ($nuevos['etapa'] !== Contrato::ETAPA_GANADA) {
            $errores['etapa'] = "La oportunidad tiene {$texto}: suspéndelas o revócalas antes de cambiar la etapa.";
        }
        if ((int) $nuevos['participantes'] < $activas) {
            $errores['participantes'] = "Hay {$texto}: los participantes no pueden ser menos.";
        }
        if ((int) $nuevos['programa_id'] !== (int) $cupo->programa_id) {
            $errores['programa_id'] = "Tiene {$texto} en este programa: no se puede cambiar el programa.";
        }

        return $errores;
    }

    /**
     * Crea, ajusta, reabre o cierra el cupo según la etapa de la oportunidad (ya guardada).
     *
     * @return string|null mensaje para mostrar
     */
    public function sincronizarConContrato(Contrato $contrato, ?User $actor = null): ?string
    {
        return DB::transaction(function () use ($contrato, $actor) {
            $cupo = CupoContrato::query()->where('contrato_id', $contrato->id)->lockForUpdate()->first();

            if ($contrato->etapa === Contrato::ETAPA_GANADA) {
                if ($cupo === null) {
                    $cupo = CupoContrato::query()->create([
                        'contrato_id'    => $contrato->id,
                        'empresa_id'     => $contrato->empresa_id,
                        'programa_id'    => $contrato->programa_id,
                        'total'          => (int) $contrato->participantes,
                        'vigencia_desde' => $contrato->fecha_cierre ?? now()->local()->toDateString(),
                        'estado'         => CupoContrato::ESTADO_VIGENTE,
                        'creado_por'     => $actor?->usuarioDominio()?->id,
                    ]);
                    $this->auditoria->registrar('creacion', 'cupo_contrato', $cupo->id, $cupo->empresa_id, $actor);

                    return "Se habilitó un cupo de {$cupo->total} " . ($cupo->total === 1 ? 'licencia' : 'licencias') . '.';
                }

                $mensaje = null;
                if ((int) $cupo->programa_id !== (int) $contrato->programa_id) {
                    $cupo->programa_id = $contrato->programa_id;
                    $cupo->cohorte_id = null; // la cohorte era de otro programa
                }
                $cupo->total = (int) $contrato->participantes;
                if ($cupo->estado === CupoContrato::ESTADO_CERRADO) {
                    $cupo->estado = CupoContrato::ESTADO_VIGENTE;
                    $cupo->motivo_estado = null;
                    $mensaje = "Se reabrió el cupo de {$cupo->total} licencias.";
                } elseif ($cupo->isDirty('total')) {
                    $mensaje = "El cupo ahora es de {$cupo->total} licencias.";
                }
                if ($cupo->isDirty()) {
                    $cupo->save();
                    $this->auditoria->registrar('modificacion', 'cupo_contrato', $cupo->id, $cupo->empresa_id, $actor);
                }

                return $mensaje;
            }

            if ($cupo !== null && $cupo->estado !== CupoContrato::ESTADO_CERRADO) {
                $cupo->fill([
                    'estado'        => CupoContrato::ESTADO_CERRADO,
                    'motivo_estado' => 'La oportunidad pasó a «' . $contrato->etapaLabel() . '».',
                ])->save();
                $this->auditoria->registrar('modificacion', 'cupo_contrato', $cupo->id, $cupo->empresa_id, $actor);

                return 'Se cerró el cupo de licencias de esta oportunidad.';
            }

            return null;
        });
    }

    /**
     * Cohorte, vigencia y estado (vigente / suspendido) de un cupo.
     *
     * Al asignar una cohorte, los colaboradores con licencia activa que aún no tienen inscripción
     * quedan inscritos en ella (si la cohorte está abierta y le alcanzan los cupos; si no, nada cambia).
     *
     * @param  array{cohorte_id: int|null, vigencia_hasta: string|null, estado: string, motivo_estado: string|null}  $datos
     * @return int inscripciones creadas o vinculadas en la cohorte
     */
    public function configurarCupo(CupoContrato $cupo, array $datos, User $actor): int
    {
        return DB::transaction(function () use ($cupo, $datos, $actor) {
            $cupo = CupoContrato::query()->with('empresa')->lockForUpdate()->findOrFail($cupo->id);
            if ($cupo->estado === CupoContrato::ESTADO_CERRADO) {
                throw new DomainException('El cupo está cerrado: vuelve a marcar la oportunidad como ganada para reabrirlo.');
            }

            $nuevaCohorte = $datos['cohorte_id'] !== null ? (int) $datos['cohorte_id'] : null;
            $cambiaCohorte = $nuevaCohorte !== ($cupo->cohorte_id !== null ? (int) $cupo->cohorte_id : null);
            if ($cambiaCohorte && $cupo->licencias()->whereNotNull('inscripcion_id')->exists()) {
                throw new DomainException('Ya hay inscripciones creadas en la cohorte actual: no se puede cambiar la cohorte del cupo.');
            }

            // Licencias activas que se inscribirán en la cohorte asignada
            $pendientes = collect();
            if ($cambiaCohorte && $nuevaCohorte !== null) {
                $cohorte = Cohorte::query()->lockForUpdate()->findOrFail($nuevaCohorte);
                $this->verificarCohorteAbierta($cohorte);
                $pendientes = $cupo->licencias()->with('persona')
                    ->where('estado', Licencia::ESTADO_ACTIVA)->whereNull('inscripcion_id')->orderBy('id')->get();
                $this->verificarCapacidadCohorte($cohorte, $pendientes->count());
            }

            $cupo->fill([
                'cohorte_id'     => $nuevaCohorte,
                'vigencia_hasta' => $datos['vigencia_hasta'],
                'estado'         => $datos['estado'],
                'motivo_estado'  => $datos['estado'] === CupoContrato::ESTADO_VIGENTE ? null : $datos['motivo_estado'],
            ]);
            if ($cupo->isDirty()) {
                $cupo->save();
                $this->auditoria->registrar('modificacion', 'cupo_contrato', $cupo->id, $cupo->empresa_id, $actor);
            }

            if ($pendientes->isEmpty()) {
                return 0;
            }

            $vinculos = $this->vinculosVigentes($cupo->empresa_id, $pendientes->pluck('persona_id')->all());
            $inscritas = 0;
            foreach ($pendientes as $licencia) {
                if ($this->inscribirLicencia($cupo, $licencia, $vinculos[$licencia->persona_id] ?? null, $actor)) {
                    $inscritas++;
                }
            }
            Log::info('Licencias inscritas al asignar la cohorte del cupo', ['cupo_id' => $cupo->id, 'cohorte_id' => $nuevaCohorte, 'inscritas' => $inscritas]);

            return $inscritas;
        });
    }

    // ── Licencias ─────────────────────────────────────────────────────────

    /**
     * Habilita licencias para una o varias personas (todo o nada).
     *
     * @param  list<int>  $personaIds
     * @param  array<int, int>  $consentimientos  persona_id => consentimiento ya registrado (p. ej. por la carga de nómina)
     * @return Collection<int, Licencia>
     *
     * @throws DomainException si no hay cupo suficiente o alguna persona no cumple las condiciones
     */
    public function habilitar(CupoContrato $cupo, array $personaIds, ?User $actor, array $consentimientos = []): Collection
    {
        $personaIds = array_values(array_unique(array_map('intval', $personaIds)));
        if ($personaIds === []) {
            throw new DomainException('Elige al menos una persona.');
        }

        $licencias = DB::transaction(function () use ($cupo, $personaIds, $actor, $consentimientos) {
            // Bloqueo de fila: serializa todas las habilitaciones y reactivaciones de este cupo
            $cupo = CupoContrato::query()->with(['programa', 'empresa'])->lockForUpdate()->findOrFail($cupo->id);
            $this->verificarCupo($cupo);

            $personas = Persona::query()->whereIn('id', $personaIds)->get()->keyBy('id');
            if ($personas->count() !== count($personaIds)) {
                throw new DomainException('Alguna de las personas elegidas no existe.');
            }

            $existentes = Licencia::query()->where('cupo_contrato_id', $cupo->id)->whereIn('persona_id', $personaIds)->get();
            if ($existentes->isNotEmpty()) {
                $l = $existentes->first();
                $nombre = $personas[$l->persona_id]->nombre_completo;
                throw new DomainException(match ($l->estado) {
                    Licencia::ESTADO_ACTIVA     => "{$nombre} ya tiene una licencia activa en este cupo.",
                    Licencia::ESTADO_SUSPENDIDA => "{$nombre} tiene una licencia suspendida en este cupo: reactívala en vez de habilitar otra.",
                    default                     => "La licencia de {$nombre} en este cupo fue revocada de forma definitiva.",
                });
            }

            $vinculos = $this->vinculosVigentes($cupo->empresa_id, $personaIds);
            foreach ($personas as $persona) {
                $this->verificarPersona($persona, $vinculos);
            }

            $activas = Licencia::query()->where('cupo_contrato_id', $cupo->id)->where('estado', Licencia::ESTADO_ACTIVA)->count();
            $disponibles = $cupo->total - $activas;
            if (count($personaIds) > $disponibles) {
                throw new DomainException($disponibles <= 0
                    ? "No quedan cupos disponibles ({$activas} de {$cupo->total} en uso)."
                    : "Quedan {$disponibles} " . ($disponibles === 1 ? 'cupo disponible' : 'cupos disponibles') . ' y elegiste ' . count($personaIds) . '.');
            }

            // La cohorte del cupo debe seguir abierta y tener cupos para las inscripciones nuevas
            if ($cupo->cohorte_id !== null) {
                $cohorte = Cohorte::query()->lockForUpdate()->findOrFail($cupo->cohorte_id);
                $this->verificarCohorteAbierta($cohorte);
                $yaInscritas = Inscripcion::query()->where('cohorte_id', $cohorte->id)->whereIn('persona_id', $personaIds)
                    ->whereNotIn('estado', OcupacionCohorte::ESTADOS_QUE_LIBERAN)->count();
                $this->verificarCapacidadCohorte($cohorte, count($personaIds) - $yaInscritas);
            }

            $usuarioId = $actor?->usuarioDominio()?->id;
            $creadas = collect();
            foreach ($personaIds as $id) {
                $persona = $personas[$id];
                $licencia = Licencia::query()->create([
                    'cupo_contrato_id' => $cupo->id,
                    'persona_id'       => $persona->id,
                    'estado'           => Licencia::ESTADO_ACTIVA,
                    'habilitada_en'    => now(),
                    'responsable_id'   => $usuarioId,
                ]);

                $inscripcion = $this->crearInscripcion($cupo, $persona, $vinculos[$persona->id], $licencia, $consentimientos[$persona->id] ?? null);
                if ($inscripcion !== null) {
                    $licencia->update(['inscripcion_id' => $inscripcion->id]);
                }

                $operacion = $this->encolarAcceso($licencia, $cupo, $persona, $usuarioId, 1);
                $this->registrarMovimiento($licencia, 'habilitar', null, Licencia::ESTADO_ACTIVA, null, $usuarioId, $operacion);
                $this->auditoria->registrar('creacion', 'licencia', $licencia->id, $cupo->empresa_id, $actor);
                $creadas->push($licencia);
            }

            return $creadas;
        });

        Log::info('Licencias habilitadas', ['cupo_id' => $cupo->id, 'licencias' => $licencias->pluck('id')->all()]);

        return $licencias;
    }

    public function suspender(Licencia $licencia, string $motivo, ?User $actor): Licencia
    {
        return $this->quitar($licencia, 'suspender', $motivo, $actor);
    }

    public function revocar(Licencia $licencia, string $motivo, ?User $actor): Licencia
    {
        return $this->quitar($licencia, 'revocar', $motivo, $actor);
    }

    /** Vuelve a activar una licencia suspendida si hay cupo (revocada es definitiva). */
    public function reactivar(Licencia $licencia, ?User $actor): Licencia
    {
        return DB::transaction(function () use ($licencia, $actor) {
            $cupo = CupoContrato::query()->with(['programa', 'empresa'])->lockForUpdate()->findOrFail($licencia->cupo_contrato_id);
            $licencia = Licencia::query()->lockForUpdate()->findOrFail($licencia->id);

            if ($licencia->estado !== Licencia::ESTADO_SUSPENDIDA) {
                throw new DomainException($licencia->estado === Licencia::ESTADO_REVOCADA
                    ? 'La licencia fue revocada de forma definitiva: no se puede reactivar.'
                    : 'La licencia ya está activa.');
            }
            $this->verificarCupo($cupo);
            $persona = Persona::query()->findOrFail($licencia->persona_id);
            $this->verificarPersona($persona, $this->vinculosVigentes($cupo->empresa_id, [$persona->id]));

            $activas = Licencia::query()->where('cupo_contrato_id', $cupo->id)->where('estado', Licencia::ESTADO_ACTIVA)->count();
            if ($activas >= $cupo->total) {
                throw new DomainException("No quedan cupos disponibles ({$activas} de {$cupo->total} en uso).");
            }

            $usuarioId = $actor?->usuarioDominio()?->id;
            $licencia->fill([
                'estado'         => Licencia::ESTADO_ACTIVA,
                'suspendida_en'  => null,
                'motivo'         => null,
                'responsable_id' => $usuarioId,
            ])->save();

            // Si la cohorte se asignó al cupo mientras estaba suspendida, ahora se inscribe
            if ($cupo->cohorte_id !== null && $licencia->inscripcion_id === null) {
                $cohorte = Cohorte::query()->lockForUpdate()->findOrFail($cupo->cohorte_id);
                $this->verificarCohorteAbierta($cohorte);
                $this->verificarCapacidadCohorte($cohorte, 1);
                $this->inscribirLicencia($cupo, $licencia, $this->vinculosVigentes($cupo->empresa_id, [$persona->id])[$persona->id] ?? null, $actor);
            }

            $operacion = $this->encolarAcceso($licencia, $cupo, $persona, $usuarioId, $this->siguienteNumero($licencia));
            $this->registrarMovimiento($licencia, 'reactivar', Licencia::ESTADO_SUSPENDIDA, Licencia::ESTADO_ACTIVA, null, $usuarioId, $operacion);
            $this->auditoria->registrar('modificacion', 'licencia', $licencia->id, $cupo->empresa_id, $actor);

            return $licencia;
        });
    }

    // ── Internos ──────────────────────────────────────────────────────────

    private function quitar(Licencia $licencia, string $accion, string $motivo, ?User $actor): Licencia
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new DomainException('Indica el motivo.');
        }

        return DB::transaction(function () use ($licencia, $accion, $motivo, $actor) {
            $licencia = Licencia::query()->with('cupo')->lockForUpdate()->findOrFail($licencia->id);
            $anterior = $licencia->estado;

            $permitido = $accion === 'suspender'
                ? $anterior === Licencia::ESTADO_ACTIVA
                : in_array($anterior, [Licencia::ESTADO_ACTIVA, Licencia::ESTADO_SUSPENDIDA], true);
            if (! $permitido) {
                throw new DomainException(match (true) {
                    $anterior === Licencia::ESTADO_REVOCADA => 'La licencia ya fue revocada.',
                    default                                => 'Solo se puede suspender una licencia activa.',
                });
            }

            $usuarioId = $actor?->usuarioDominio()?->id;
            // Una suspendida ya no está matriculada: revocarla no requiere otra baja
            $operacion = $anterior === Licencia::ESTADO_ACTIVA
                ? $this->encolarBaja($licencia, $usuarioId, $this->siguienteNumero($licencia))
                : null;

            $nuevo = $accion === 'suspender' ? Licencia::ESTADO_SUSPENDIDA : Licencia::ESTADO_REVOCADA;
            $licencia->fill([
                'estado'         => $nuevo,
                'motivo'         => $motivo,
                'responsable_id' => $usuarioId,
            ] + ($accion === 'suspender' ? ['suspendida_en' => now()] : ['revocada_en' => now()]))->save();

            // Revocar retira la inscripción local (si sigue en curso); suspender la conserva
            if ($accion === 'revocar' && $licencia->inscripcion_id !== null) {
                Inscripcion::query()->whereKey($licencia->inscripcion_id)->whereIn('estado', ['inscrito', 'activo'])->update(['estado' => 'retirado']);
            }

            $this->registrarMovimiento($licencia, $accion, $anterior, $nuevo, $motivo, $usuarioId, $operacion);
            $this->auditoria->registrar('modificacion', 'licencia', $licencia->id, $licencia->cupo->empresa_id, $actor);

            return $licencia;
        });
    }

    private function verificarCupo(CupoContrato $cupo): void
    {
        if ($cupo->estado !== CupoContrato::ESTADO_VIGENTE) {
            throw new DomainException('El cupo está ' . mb_strtolower($cupo->estadoLabel()) . ($cupo->motivo_estado ? ": {$cupo->motivo_estado}" : '.'));
        }
        if ($cupo->vencido()) {
            throw new DomainException('La vigencia del cupo terminó el ' . $cupo->vigencia_hasta->format('d/m/Y') . '.');
        }
        if (blank($cupo->programa?->id_systeme_curso)) {
            throw new DomainException('El programa «' . ($cupo->programa?->nombre ?? '') . '» no está vinculado a un curso de Systeme.io: sincronízalo en Programas antes de habilitar licencias.');
        }
    }

    /** @param  array<int, int>  $vinculos  persona_id => historial_laboral_id vigente */
    private function verificarPersona(Persona $persona, array $vinculos): void
    {
        $nombre = $persona->nombre_completo;
        if ($persona->estaAnonimizada()) {
            throw new DomainException("Los datos de la persona #{$persona->id} fueron anonimizados: no puede recibir licencias.");
        }
        if ($persona->estaBloqueada()) {
            throw new DomainException("{$nombre} tiene el tratamiento de datos bloqueado (Ley 21.719): no se puede habilitar.");
        }
        if (! isset($vinculos[$persona->id])) {
            throw new DomainException("{$nombre} no tiene un vínculo laboral vigente con la empresa.");
        }
        if (blank($persona->email)) {
            throw new DomainException("{$nombre} no tiene correo: Systeme.io lo necesita para matricular.");
        }
    }

    private function verificarCohorteAbierta(Cohorte $cohorte): void
    {
        if ($cohorte->estaCerrada()) {
            throw new DomainException("La cohorte «{$cohorte->nombre}» está " . mb_strtolower($cohorte->estadoLabel()) . ': asigna otra cohorte al cupo.');
        }
    }

    /** Las inscripciones nuevas no pueden superar los cupos de la cohorte (si los tiene definidos). */
    private function verificarCapacidadCohorte(Cohorte $cohorte, int $nuevas): void
    {
        if ($nuevas <= 0 || $cohorte->cupos === null) {
            return;
        }
        $o = $this->ocupacionCohorte->para($cohorte);
        if ($nuevas > $o['disponibles']) {
            throw new DomainException("La cohorte «{$cohorte->nombre}» tiene {$o['disponibles']} de {$cohorte->cupos} cupos disponibles y se necesitan {$nuevas}: amplía sus cupos o elige otra cohorte.");
        }
    }

    /**
     * Inscribe en la cohorte del cupo al titular de una licencia que aún no tiene inscripción y
     * le copia la matrícula de Systeme.io si ya la tiene.
     */
    private function inscribirLicencia(CupoContrato $cupo, Licencia $licencia, ?int $vinculoId, ?User $actor): bool
    {
        $persona = $licencia->persona ?? Persona::query()->findOrFail($licencia->persona_id);
        $inscripcion = $this->crearInscripcion($cupo, $persona, $vinculoId, $licencia);
        if ($inscripcion === null) {
            return false;
        }

        $licencia->update(['inscripcion_id' => $inscripcion->id]);
        if (filled($licencia->id_systeme_inscripcion) && $inscripcion->id_systeme_inscripcion === null
            && ! Inscripcion::query()->where('id_systeme_inscripcion', $licencia->id_systeme_inscripcion)->exists()) {
            $inscripcion->update(['id_systeme_inscripcion' => $licencia->id_systeme_inscripcion]);
        }
        $this->auditoria->registrar('modificacion', 'licencia', $licencia->id, $cupo->empresa_id, $actor);

        return true;
    }

    /** @return array<int, int> persona_id => id del vínculo vigente más reciente */
    private function vinculosVigentes(int $empresaId, array $personaIds): array
    {
        return DB::table('historial_laboral')
            ->where('empresa_id', $empresaId)->whereIn('persona_id', $personaIds)->whereNull('fecha_fin')
            ->orderBy('fecha_inicio')->get(['id', 'persona_id'])
            ->mapWithKeys(fn ($v) => [(int) $v->persona_id => (int) $v->id])->all();
    }

    /**
     * Inscripción local en la cohorte del cupo, con la base legal «encargo de la empresa».
     * Sin cohorte no se crea (se vincula después).
     */
    private function crearInscripcion(CupoContrato $cupo, Persona $persona, ?int $vinculoId, Licencia $licencia, ?int $consentimientoId = null): ?Inscripcion
    {
        if ($cupo->cohorte_id === null) {
            return null;
        }

        $existente = Inscripcion::query()->where('persona_id', $persona->id)->where('cohorte_id', $cupo->cohorte_id)->first();
        if ($existente !== null) {
            // Ya inscrita (p. ej. por otra vía): se vincula si no la usa otra licencia
            return Licencia::query()->where('inscripcion_id', $existente->id)->exists() ? null : $existente;
        }

        $consentimiento = $consentimientoId !== null ? Consentimiento::query()->find($consentimientoId) : null;
        $texto = $this->textos->vigente(TextosLegales::ENCARGO_EMPRESA, $cupo->empresa);
        $consentimiento ??= Consentimiento::query()->create([
            'persona_id'           => $persona->id,
            'finalidad'            => $texto['finalidad'],
            'base_legal'           => $texto['base_legal'],
            'empresa_id'           => $cupo->empresa_id,
            'version_texto'        => $texto['version'],
            'texto_aceptado'       => $texto['texto'],
            'otorgado_en'          => now(),
            'medio'                => 'contrato_empresa',
            'evidencia_referencia' => 'contrato:' . $cupo->contrato_id . ';licencia:' . $licencia->id,
        ]);

        $inscripcion = Inscripcion::query()->create([
            'persona_id'           => $persona->id,
            'cohorte_id'           => $cupo->cohorte_id,
            'empresa_id'           => $cupo->empresa_id,
            'historial_laboral_id' => $vinculoId,
            'fecha'                => now(),
            'via'                  => 'nomina_empresa',
            'financiamiento'       => 'empresa',
            'estado'               => 'inscrito',
            'consentimiento_id'    => $consentimiento->id,
        ]);

        // Módulos que la persona ya hubiera completado en Systeme.io
        return $this->avance->alCrearInscripcion($inscripcion);
    }

    /** Contacto (si falta) + matrícula + etiqueta corporativa. Devuelve la operación de matrícula. */
    private function encolarAcceso(Licencia $licencia, CupoContrato $cupo, Persona $persona, ?int $usuarioId, int $numero): OperacionSysteme
    {
        $contexto = ['persona_id' => $persona->id, 'empresa_id' => $cupo->empresa_id, 'solicitada_por' => $usuarioId];

        if (blank($persona->id_systeme_contacto)) {
            $this->encolarOReintentar('buscar_o_crear_contacto', [
                'email'  => $persona->email,
                'campos' => ['first_name' => $persona->nombres, 'surname' => $persona->apellidos, 'phone_number' => $persona->telefono],
            ], 'persona:' . $persona->id, $contexto);
        }

        // La matrícula resuelve el contacto de la persona al ejecutarse (reintenta si aún no existe)
        $matricula = $this->operaciones->encolar('matricular', [
            'course_id'   => (string) $cupo->programa->id_systeme_curso,
            'access_type' => 'full_access',
        ], 'licencia:' . $licencia->id . ':matricula:' . $numero,
            $contexto + ['referencia_tipo' => 'licencia', 'referencia_id' => $licencia->id]);

        $empresa = $cupo->empresa ?? Empresa::query()->find($cupo->empresa_id);
        if ($empresa?->systeme_tag_id) {
            $this->encolarOReintentar('asignar_etiqueta', ['tag_id' => (string) $empresa->systeme_tag_id],
                'etiqueta:' . $empresa->systeme_tag_id . ':persona:' . $persona->id, $contexto);
        }

        return $matricula;
    }

    /** Baja de la matrícula; si la matrícula aún no se envió, se cancela en su lugar. */
    private function encolarBaja(Licencia $licencia, ?int $usuarioId, int $numero): ?OperacionSysteme
    {
        $matricula = OperacionSysteme::query()
            ->where('referencia_tipo', 'licencia')->where('referencia_id', $licencia->id)->where('tipo', 'matricular')
            ->latest('id')->lockForUpdate()->first();

        if ($matricula !== null && in_array($matricula->estado, [OperacionSysteme::ESTADO_PENDIENTE, OperacionSysteme::ESTADO_FALLIDA], true)) {
            $matricula->update(['estado' => OperacionSysteme::ESTADO_CANCELADA, 'ultimo_error' => 'Cancelada: la licencia dejó de estar activa antes de matricular.']);

            return null;
        }

        $enrollmentId = $licencia->id_systeme_inscripcion ?? ($matricula?->respuesta['enrollment_id'] ?? null);

        // Sin ID todavía (matrícula en curso): la operación lo toma de la licencia al ejecutarse
        return $this->operaciones->encolar('dar_de_baja_matricula', array_filter(['enrollment_id' => $enrollmentId]),
            'licencia:' . $licencia->id . ':baja:' . $numero,
            ['persona_id' => $licencia->persona_id, 'empresa_id' => $licencia->cupo?->empresa_id, 'solicitada_por' => $usuarioId,
             'referencia_tipo' => 'licencia', 'referencia_id' => $licencia->id]);
    }

    /** Las claves por persona son únicas para siempre: si la anterior falló, se reintenta. */
    private function encolarOReintentar(string $tipo, array $payload, string $clave, array $contexto): OperacionSysteme
    {
        $op = $this->operaciones->encolar($tipo, $payload, $clave, $contexto);
        if ($op->estado === OperacionSysteme::ESTADO_FALLIDA || $op->estado === OperacionSysteme::ESTADO_CANCELADA) {
            $op->update(['estado' => OperacionSysteme::ESTADO_FALLIDA]);
            $this->operaciones->reintentar($op);
        }

        return $op;
    }

    private function siguienteNumero(Licencia $licencia): int
    {
        return LicenciaMovimiento::query()->where('licencia_id', $licencia->id)->count() + 1;
    }

    private function registrarMovimiento(Licencia $licencia, string $accion, ?string $anterior, string $nuevo, ?string $motivo, ?int $usuarioId, ?OperacionSysteme $operacion): void
    {
        LicenciaMovimiento::query()->create([
            'licencia_id'          => $licencia->id,
            'accion'               => $accion,
            'estado_anterior'      => $anterior,
            'estado_nuevo'         => $nuevo,
            'motivo'               => $motivo,
            'responsable_id'       => $usuarioId,
            'operacion_systeme_id' => $operacion?->id,
            'ocurrido_en'          => now(),
        ]);
    }
}
