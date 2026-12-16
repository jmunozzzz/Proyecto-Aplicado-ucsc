<?php

namespace App\Services\Nominas;

use App\Jobs\ProcesarCargaNomina;
use App\Models\CargaNomina;
use App\Models\CargaNominaFila;
use App\Models\Consentimiento;
use App\Models\CupoContrato;
use App\Models\Empresa;
use App\Models\HistorialLaboral;
use App\Models\Licencia;
use App\Models\Persona;
use App\Models\User;
use App\Models\Usuario;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Licencias\GestionLicencias;
use App\Services\Privacidad\TextosLegales;
use App\Services\Systeme\AvanceInscripcion;
use App\Services\Systeme\OperacionesSysteme;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Carga masiva de nóminas en 3 pasos: subir (vista previa) → confirmar (cola) → procesar.
 *
 * Procesar ocurre en un trabajo en cola y en UNA transacción que bloquea la fila del cupo: si las
 * licencias que se necesitan no caben, la carga falla completa (todo o nada). Cada fila va en su
 * propio punto de guardado: un error en una fila no deshace las demás.
 */
class GestionCargasNomina
{
    public const DISCO = 'local';
    public const CARPETA = 'nominas';

    public function __construct(
        private LectorCsvNomina $lector,
        private ValidadorNomina $validador,
        private TextosLegales $textos,
        private GestionLicencias $licencias,
        private OperacionesSysteme $operaciones,
        private AvanceInscripcion $avance,
        private RegistroAuditoria $auditoria,
    ) {}

    // ── Paso 1: subir y previsualizar ─────────────────────────────────────

    /**
     * @return array{carga: CargaNomina, avisos: list<string>}
     *
     * @throws DomainException archivo repetido, ilegible o sin las columnas obligatorias
     */
    public function previsualizar(Empresa $empresa, UploadedFile $archivo, ?CupoContrato $cupo, User $actor): array
    {
        $contenido = (string) file_get_contents($archivo->getRealPath());
        $hash = hash('sha256', $contenido);

        $repetida = CargaNomina::query()->where('empresa_id', $empresa->id)->where('archivo_hash', $hash)
            ->whereNotIn('estado', [CargaNomina::ESTADO_DESCARTADA, CargaNomina::ESTADO_FALLIDA])->first();
        if ($repetida !== null) {
            throw new DomainException('Esta planilla ya se cargó el ' . $repetida->creada_en->timezone('America/Santiago')->format('d/m/Y H:i')
                . " (carga #{$repetida->id}). Si necesitas volver a cargarla, primero descarta esa carga.");
        }

        if ($cupo !== null && (! $cupo->admiteLicencias() || (int) $cupo->empresa_id !== (int) $empresa->id)) {
            throw new DomainException('El cupo elegido no está vigente para esta empresa.');
        }

        $lectura = $this->lector->leer($contenido);
        $filas = $this->validador->validar($lectura['filas'], $cupo);
        $declaracion = $this->textos->vigente(TextosLegales::ENCARGO_EMPRESA, $empresa);
        $ruta = $archivo->storeAs(self::CARPETA . '/' . $empresa->id, $hash . '.csv', self::DISCO);

        try {
            $carga = DB::transaction(function () use ($empresa, $cupo, $archivo, $hash, $lectura, $filas, $declaracion, $ruta, $actor) {
                $validas = count(array_filter($filas, fn ($f) => $f['estado_validacion'] === CargaNominaFila::VALIDA));
                $carga = CargaNomina::query()->create([
                    'empresa_id'              => $empresa->id,
                    'cupo_contrato_id'        => $cupo?->id,
                    'archivo_ruta'            => $ruta,
                    'nombre_original'         => mb_substr($archivo->getClientOriginalName(), 0, 255),
                    'archivo_hash'            => $hash,
                    'tamano_bytes'            => (int) $archivo->getSize(),
                    'separador'               => $lectura['separador'],
                    'declaracion_version'     => $declaracion['version'],
                    'declaracion_texto'       => $declaracion['texto'],
                    'declaracion_aceptada_en' => now(),
                    'estado'                  => CargaNomina::ESTADO_PREVISUALIZADA,
                    'total_filas'             => count($filas),
                    'filas_validas'           => $validas,
                    'filas_con_error'         => count($filas) - $validas,
                    'subida_por'              => $actor->usuarioDominio()?->id,
                ]);

                foreach (array_chunk($filas, 200) as $lote) {
                    foreach ($lote as $f) {
                        unset($f['necesita_licencia']);
                        $carga->filas()->create($f);
                    }
                }

                $this->auditoria->registrar('creacion', 'carga_nomina', $carga->id, $empresa->id, $actor);

                return $carga;
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISCO)->delete($ruta);
            throw $e;
        }

        Log::info('Nómina previsualizada', ['carga_id' => $carga->id, 'empresa_id' => $empresa->id, 'filas' => $carga->total_filas]);

        return ['carga' => $carga, 'avisos' => $lectura['avisos']];
    }

    /**
     * Licencias que necesitaría la carga hoy y las disponibles en el cupo.
     *
     * @return array{necesarias: int, disponibles: int|null, alcanza: bool}
     */
    public function balanceCupo(CargaNomina $carga): array
    {
        if ($carga->cupo_contrato_id === null) {
            return ['necesarias' => 0, 'disponibles' => null, 'alcanza' => true];
        }

        $cupo = CupoContrato::query()->findOrFail($carga->cupo_contrato_id);
        $necesarias = $this->licenciasNecesarias($carga, $cupo);
        $disponibles = $cupo->disponibles();

        return ['necesarias' => $necesarias, 'disponibles' => $disponibles, 'alcanza' => $necesarias <= $disponibles];
    }

    // ── Paso 2: confirmar o descartar ─────────────────────────────────────

    /** @throws DomainException si la carga no está en vista previa, no hay filas válidas o no alcanzan los cupos */
    public function confirmar(CargaNomina $carga, User $actor): CargaNomina
    {
        $carga = DB::transaction(function () use ($carga, $actor) {
            $carga = CargaNomina::query()->lockForUpdate()->findOrFail($carga->id);
            if (! $carga->enVistaPrevia()) {
                throw new DomainException('La carga ya fue ' . mb_strtolower($carga->estadoLabel()) . '.');
            }
            if ($carga->filas_validas === 0) {
                throw new DomainException('No hay filas válidas para procesar: corrige el archivo y vuelve a subirlo.');
            }
            if ($carga->cupo_contrato_id !== null) {
                $cupo = CupoContrato::query()->findOrFail($carga->cupo_contrato_id);
                if (! $cupo->admiteLicencias()) {
                    throw new DomainException('El cupo ya no admite licencias (' . mb_strtolower($cupo->estadoLabel()) . ').');
                }
                $this->exigirCupos($carga, $cupo);
            }

            $carga->fill([
                'estado'         => CargaNomina::ESTADO_EN_COLA,
                'confirmada_por' => $actor->usuarioDominio()?->id,
                'confirmada_en'  => now(),
            ])->save();

            $this->auditoria->registrar('modificacion', 'carga_nomina.confirmacion', $carga->id, $carga->empresa_id, $actor);
            ProcesarCargaNomina::dispatch($carga->id);

            return $carga;
        });

        return $carga->refresh();
    }

    public function descartar(CargaNomina $carga, User $actor): void
    {
        if (! $carga->enVistaPrevia()) {
            throw new DomainException('Solo se puede descartar una carga en vista previa.');
        }

        $carga->update(['estado' => CargaNomina::ESTADO_DESCARTADA]);
        Storage::disk(self::DISCO)->delete($carga->archivo_ruta);
        $this->auditoria->registrar('modificacion', 'carga_nomina.descarte', $carga->id, $carga->empresa_id, $actor);
    }

    // ── Paso 3: procesar (trabajo en cola) ────────────────────────────────

    public function procesar(int $cargaId): void
    {
        $carga = DB::transaction(function () use ($cargaId) {
            $carga = CargaNomina::query()->lockForUpdate()->find($cargaId);
            if ($carga === null || $carga->estado !== CargaNomina::ESTADO_EN_COLA) {
                return null; // ya procesada o descartada: el trabajo no repite
            }
            $carga->update(['estado' => CargaNomina::ESTADO_PROCESANDO]);

            return $carga;
        });
        if ($carga === null) {
            return;
        }

        $actor = $carga->confirmada_por ? Usuario::query()->find($carga->confirmada_por)?->cuentaAcceso() : null;

        try {
            if ($actor === null) {
                throw new DomainException('No se encontró la cuenta de quien confirmó la carga.');
            }

            DB::transaction(function () use ($carga, $actor) {
                $cupo = null;
                if ($carga->cupo_contrato_id !== null) {
                    // Bloqueo de fila: nadie más ocupa cupos mientras se procesa la nómina
                    $cupo = CupoContrato::query()->with(['programa', 'empresa'])->lockForUpdate()->findOrFail($carga->cupo_contrato_id);
                    if (! $cupo->admiteLicencias()) {
                        throw new DomainException('El cupo dejó de admitir licencias (' . mb_strtolower($cupo->estadoLabel()) . ').');
                    }
                    $this->exigirCupos($carga, $cupo);
                }

                $empresa = Empresa::query()->findOrFail($carga->empresa_id);
                $filas = CargaNominaFila::query()->where('carga_nomina_id', $carga->id)
                    ->where('estado_validacion', CargaNominaFila::VALIDA)->where('estado_proceso', 'pendiente')
                    ->orderBy('numero_fila')->get();

                foreach ($filas as $fila) {
                    try {
                        DB::transaction(fn () => $this->procesarFila($fila, $carga, $empresa, $cupo, $actor)); // punto de guardado
                    } catch (Throwable $e) {
                        $fila->refresh()->forceFill([
                            'estado_proceso' => 'fallida',
                            'error_proceso'  => mb_substr($e instanceof DomainException ? $e->getMessage() : class_basename($e) . ': ' . $e->getMessage(), 0, 1000),
                            'procesada_en'   => now(),
                        ])->save();
                    }
                }
            });

            $procesadas = CargaNominaFila::query()->where('carga_nomina_id', $carga->id)->where('estado_proceso', 'procesada')->count();
            $fallidas = CargaNominaFila::query()->where('carga_nomina_id', $carga->id)->where('estado_proceso', 'fallida')->count();
            $carga->fill([
                'estado'           => ($fallidas > 0 || $carga->filas_con_error > 0) ? CargaNomina::ESTADO_COMPLETADA_CON_ERRORES : CargaNomina::ESTADO_COMPLETADA,
                'filas_procesadas' => $procesadas,
                'filas_fallidas'   => $fallidas,
                'procesada_en'     => now(),
            ])->save();
        } catch (Throwable $e) {
            $carga->fill([
                'estado'        => CargaNomina::ESTADO_FALLIDA,
                'error_general' => mb_substr($e instanceof DomainException ? $e->getMessage() : 'Error inesperado: ' . class_basename($e), 0, 2000),
                'procesada_en'  => now(),
            ])->save();
            Log::warning('Carga de nómina fallida', ['carga_id' => $carga->id, 'error' => class_basename($e)]);
        } finally {
            // Retención: el archivo se borra al terminar; quedan el hash y las filas como evidencia
            Storage::disk(self::DISCO)->delete($carga->archivo_ruta);
        }

        $this->auditoria->registrar('modificacion', 'carga_nomina.proceso', $carga->id, $carga->empresa_id, $actor);
        Log::info('Carga de nómina procesada', ['carga_id' => $carga->id, 'estado' => $carga->estado, 'procesadas' => $carga->filas_procesadas]);
    }

    /** Persona → vínculo laboral → consentimiento (encargo) → licencia + inscripción + Systeme.io. */
    private function procesarFila(CargaNominaFila $fila, CargaNomina $carga, Empresa $empresa, ?CupoContrato $cupo, User $actor): void
    {
        // Se resuelve de nuevo: pudo cambiar algo entre la vista previa y el proceso
        $deRut = $fila->rut ? Persona::query()->where('tipo_documento', 'rut')->where('numero_documento', $fila->rut)->lockForUpdate()->first() : null;
        $deCorreo = Persona::query()->where('email', $fila->email)->lockForUpdate()->get();
        if ($deRut === null && $deCorreo->count() > 1) {
            throw new DomainException('El correo pertenece a varias personas registradas.');
        }
        $deCorreo = $deCorreo->first();
        if ($deRut !== null && $deCorreo !== null && $deRut->id !== $deCorreo->id) {
            throw new DomainException('El RUT y el correo corresponden a dos personas distintas.');
        }
        $persona = $deRut ?? $deCorreo;

        if ($persona?->estaAnonimizada() || $persona?->estaBloqueada()) {
            throw new DomainException('La persona está anonimizada o con el tratamiento bloqueado (Ley 21.719).');
        }

        // 1. Persona: crear o actualizar con los datos de la empresa
        $persona ??= new Persona(['origen_lead' => 'nomina_empresa', 'estado' => 'lead']);
        $persona->fill(array_filter([
            'nombres'   => $fila->nombres,
            'apellidos' => $fila->apellidos,
            'email'     => $fila->email,
            'telefono'  => $fila->telefono,
        ], fn ($v) => $v !== null));
        if ($fila->rut !== null && blank($persona->numero_documento)) {
            $persona->fill(['tipo_documento' => 'rut', 'numero_documento' => $fila->rut, 'pais_documento' => 'CL']);
        }
        $cambiosContacto = array_intersect(array_keys($persona->getDirty()), ['nombres', 'apellidos', 'email', 'telefono']);
        $persona->save();

        // Si ya está en Systeme.io y cambiaron sus datos, se actualiza el contacto
        if ($persona->wasRecentlyCreated === false && $cambiosContacto !== [] && filled($persona->id_systeme_contacto)) {
            $slugs = ['nombres' => 'first_name', 'apellidos' => 'surname', 'telefono' => 'phone_number'];
            $patch = in_array('email', $cambiosContacto, true) ? ['email' => $persona->email] : [];
            $fields = array_values(array_map(fn ($c) => ['slug' => $slugs[$c], 'value' => (string) $persona->{$c}], array_intersect($cambiosContacto, array_keys($slugs))));
            if ($fields !== []) {
                $patch['fields'] = $fields;
            }
            $this->operaciones->encolar('actualizar_contacto', ['contact_id' => (string) $persona->id_systeme_contacto, 'datos' => $patch],
                'nomina:' . $carga->id . ':fila:' . $fila->numero_fila, ['persona_id' => $persona->id, 'empresa_id' => $empresa->id,
                    'solicitada_por' => $carga->confirmada_por, 'referencia_tipo' => 'carga_nomina_fila', 'referencia_id' => $fila->id]);
        }

        // 2. Vínculo laboral vigente con la empresa (se actualiza o se crea)
        $vinculo = HistorialLaboral::query()->where('persona_id', $persona->id)->where('empresa_id', $empresa->id)
            ->whereNull('fecha_fin')->orderByDesc('fecha_inicio')->lockForUpdate()->first();
        $datosVinculo = [
            'cargo'            => $fila->cargo,
            'area'             => $fila->area,
            'nivel_jerarquico' => $fila->nivel_jerarquico,
            'centro_costo'     => $fila->centro_costo,
        ];
        if ($vinculo === null) {
            $vinculo = HistorialLaboral::query()->create($datosVinculo + [
                'persona_id'       => $persona->id,
                'empresa_id'       => $empresa->id,
                'personas_a_cargo' => 0,
                'fecha_inicio'     => $fila->fecha_inicio ?? now()->local()->toDateString(),
            ]);
        } else {
            $vinculo->fill(array_filter($datosVinculo, fn ($v) => $v !== null))->save();
        }

        // 3. Base legal: encargo de la empresa, con la declaración aceptada en esta carga
        $consentimiento = Consentimiento::query()->create([
            'persona_id'           => $persona->id,
            'finalidad'            => (string) config('privacidad.textos.encargo_empresa.finalidad', 'capacitacion_encargada_por_empresa'),
            'base_legal'           => 'encargo_empresa',
            'empresa_id'           => $empresa->id,
            'version_texto'        => $carga->declaracion_version,
            'texto_aceptado'       => $carga->declaracion_texto,
            'otorgado_en'          => $carga->declaracion_aceptada_en,
            'medio'                => 'carga_nomina',
            'evidencia_referencia' => 'carga_nomina:' . $carga->id . ';fila:' . $fila->numero_fila . ';sha256:' . $carga->archivo_hash,
        ]);

        // 4. Licencia (si la carga imputa a un cupo y la persona no tiene una en ese cupo)
        $licencia = null;
        $operacionId = null;
        if ($cupo !== null && ! Licencia::query()->where('cupo_contrato_id', $cupo->id)->where('persona_id', $persona->id)->exists()) {
            $licencia = $this->licencias->habilitar($cupo, [$persona->id], $actor, [$persona->id => $consentimiento->id])->first();
            $operacionId = $licencia->movimientos()->value('operacion_systeme_id');
            if ($persona->estado === 'lead') {
                $persona->update(['estado' => 'alumno_activo']);
            }
        }

        // Módulos completados que hubieran llegado antes desde Systeme.io
        $this->avance->vincularPendientesDePersona($persona);

        $fila->forceFill([
            'estado_proceso'       => 'procesada',
            'error_proceso'        => null,
            'persona_id'           => $persona->id,
            'historial_laboral_id' => $vinculo->id,
            'licencia_id'          => $licencia?->id,
            'operacion_systeme_id' => $operacionId,
            'procesada_en'         => now(),
        ])->save();
    }

    /** @throws DomainException con el detalle exacto si las licencias necesarias no caben en el cupo */
    private function exigirCupos(CargaNomina $carga, CupoContrato $cupo): void
    {
        $necesarias = $this->licenciasNecesarias($carga, $cupo);
        $disponibles = $cupo->disponibles();
        if ($necesarias > $disponibles) {
            $faltan = $necesarias - $disponibles;
            throw new DomainException("No alcanzan los cupos: la nómina necesita {$necesarias} " . ($necesarias === 1 ? 'licencia' : 'licencias')
                . " y quedan {$disponibles} disponibles (faltan {$faltan}). Amplía los participantes de la oportunidad o quita filas.");
        }
    }

    /** Filas válidas pendientes cuya persona aún no tiene licencia en el cupo (calculado hoy, no en la vista previa). */
    private function licenciasNecesarias(CargaNomina $carga, CupoContrato $cupo): int
    {
        $filas = CargaNominaFila::query()->where('carga_nomina_id', $carga->id)
            ->where('estado_validacion', CargaNominaFila::VALIDA)->where('estado_proceso', 'pendiente')
            ->get(['rut', 'email']);

        $conLicencia = Licencia::query()->where('cupo_contrato_id', $cupo->id)
            ->join('persona', 'persona.id', '=', 'licencia.persona_id')
            ->get(['persona.email', 'persona.numero_documento']);
        $correos = $conLicencia->pluck('email')->filter()->all();
        $ruts = $conLicencia->pluck('numero_documento')->filter()->all();

        return $filas->reject(fn ($f) => in_array($f->email, $correos, true) || ($f->rut !== null && in_array($f->rut, $ruts, true)))->count();
    }
}
