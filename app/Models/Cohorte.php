<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Edición o grupo cerrado de ejecución de un programa (p. ej. una edición de «Evolución
 * Consciente» para una empresa o una fecha). Las reglas de negocio (bloqueos, cupos, estados,
 * SENCE y auditoría) están en App\Services\Cohortes\GestionCohortes.
 */
class Cohorte extends Model
{
    protected $table = 'cohorte';
    public $timestamps = false;

    public const ESTADO_PLANIFICADA = 'planificada';
    public const ESTADO_ACTIVA = 'activa';
    public const ESTADO_FINALIZADA = 'finalizada';
    public const ESTADO_CANCELADA = 'cancelada';

    public const ESTADOS = [
        self::ESTADO_PLANIFICADA => 'Planificada',
        self::ESTADO_ACTIVA      => 'Activa',
        self::ESTADO_FINALIZADA  => 'Finalizada',
        self::ESTADO_CANCELADA   => 'Cancelada',
    ];

    /** Estados en que la cohorte ya no recibe participantes ni se asigna a cupos. */
    public const ESTADOS_CERRADOS = [self::ESTADO_FINALIZADA, self::ESTADO_CANCELADA];

    /** Cambios de estado permitidos (origen => destinos). */
    public const TRANSICIONES = [
        self::ESTADO_PLANIFICADA => [self::ESTADO_ACTIVA, self::ESTADO_CANCELADA],
        self::ESTADO_ACTIVA      => [self::ESTADO_FINALIZADA, self::ESTADO_CANCELADA],
        self::ESTADO_FINALIZADA  => [self::ESTADO_ACTIVA],       // reabrir (p. ej. por un error de cierre)
        self::ESTADO_CANCELADA   => [self::ESTADO_PLANIFICADA],  // reprogramar
    ];

    /** Etiqueta del botón que lleva a cada estado. */
    public const ACCIONES_ESTADO = [
        self::ESTADO_PLANIFICADA => 'Volver a planificar',
        self::ESTADO_ACTIVA      => 'Iniciar cohorte',
        self::ESTADO_FINALIZADA  => 'Finalizar',
        self::ESTADO_CANCELADA   => 'Cancelar cohorte',
    ];

    public const MODALIDADES = [
        'online'     => 'Online',
        'presencial' => 'Presencial',
        'mixto'      => 'Mixta',
    ];

    protected $fillable = [
        'programa_id',
        'empresa_id',
        'nombre',
        'codigo',
        'fecha_inicio',
        'fecha_fin',
        'modalidad',
        'sede_o_enlace',
        'cupos',
        'estado',
        'contenidos_a_medida',
        'codigo_sence',
        'folio_accion_sence',
        'asistencia_minima_pct',
        'criterio_asistencia',
    ];

    protected $casts = [
        'fecha_inicio'          => 'date',
        'fecha_fin'             => 'date',
        'cupos'                 => 'integer',
        'contenidos_a_medida'   => 'boolean',
        'asistencia_minima_pct' => 'decimal:2',
    ];

    protected $attributes = [
        'estado'              => self::ESTADO_PLANIFICADA,
        'contenidos_a_medida' => false,
    ];

    // ── Presentación y reglas simples ──

    public function estadoLabel(): string
    {
        return self::ESTADOS[$this->estado] ?? (string) $this->estado;
    }

    public function modalidadLabel(): string
    {
        return self::MODALIDADES[$this->modalidad] ?? (string) $this->modalidad;
    }

    public function estaCerrada(): bool
    {
        return in_array($this->estado, self::ESTADOS_CERRADOS, true);
    }

    /** @return list<string> */
    public function transicionesPermitidas(): array
    {
        return self::TRANSICIONES[$this->estado] ?? [];
    }

    public function puedePasarA(string $estado): bool
    {
        return in_array($estado, $this->transicionesPermitidas(), true);
    }

    /** La cohorte es de una empresa que descuenta la capacitación con la franquicia SENCE. */
    public function requiereSence(): bool
    {
        return (bool) $this->empresa?->usa_franquicia_sence;
    }

    /**
     * Datos SENCE que faltan («código SENCE», «folio de acción»). Vacío si la empresa no usa
     * la franquicia o la cohorte es abierta.
     *
     * @return list<string>
     */
    public function faltantesSence(): array
    {
        if (! $this->requiereSence()) {
            return [];
        }

        return array_values(array_filter([
            blank($this->codigo_sence) ? 'código SENCE' : null,
            blank($this->folio_accion_sence) ? 'folio de acción' : null,
        ]));
    }

    /** Con alerta SENCE: empresa con franquicia, aún no cerrada y sin código o folio. */
    public function tieneAlertaSence(): bool
    {
        return ! $this->estaCerrada() && $this->faltantesSence() !== [];
    }

    /** Nombre con el código, para listas y selectores. */
    public function nombreVisible(): string
    {
        return filled($this->codigo) ? "{$this->codigo} · {$this->nombre}" : $this->nombre;
    }

    /**
     * Tablas que referencian a la cohorte (todas ON DELETE RESTRICT) y la etiqueta
     * (singular y plural) con que se informan cuando impiden eliminarla.
     */
    public const DEPENDENCIAS = [
        'inscripcion'         => ['inscripción', 'inscripciones'],
        'cupo_contrato'       => ['cupo de contrato', 'cupos de contrato'],
        'sesion'              => ['sesión', 'sesiones'],
        'instrumento'         => ['instrumento de evaluación', 'instrumentos de evaluación'],
        'kpi_empresa'         => ['indicador de impacto', 'indicadores de impacto'],
        'facilitador_cohorte' => ['facilitador asignado', 'facilitadores asignados'],
    ];

    /** Tablas cuyos registros fijan la empresa y el programa de la cohorte. */
    public const VINCULOS_QUE_BLOQUEAN = ['inscripcion', 'cupo_contrato'];

    /**
     * Registros que impiden eliminar la cohorte, como «3 inscripciones», «1 cupo de contrato»
     * (solo tablas con filas; omite las que no existen en el entorno).
     *
     * @return list<string>
     */
    public function dependencias(): array
    {
        $resultado = [];
        foreach (self::DEPENDENCIAS as $tabla => [$singular, $plural]) {
            if (! \Illuminate\Support\Facades\Schema::hasTable($tabla)) {
                continue;
            }
            $cantidad = \Illuminate\Support\Facades\DB::table($tabla)->where('cohorte_id', $this->getKey())->count();
            if ($cantidad > 0) {
                $resultado[] = $cantidad . ' ' . ($cantidad === 1 ? $singular : $plural);
            }
        }

        return $resultado;
    }

    /** Tiene inscripciones o cupos de contrato: la empresa y el programa ya no se pueden cambiar. */
    public function tieneVinculos(): bool
    {
        if (! $this->exists) {
            return false;
        }

        return $this->inscripciones()->exists() || $this->cupos()->exists();
    }

    // ── Ámbitos ──

    public function scopeConAlertaSence(Builder $query): Builder
    {
        return $query
            ->whereNotIn('cohorte.estado', self::ESTADOS_CERRADOS)
            ->whereHas('empresa', fn ($q) => $q->where('usa_franquicia_sence', true))
            ->where(fn ($q) => $q->whereNull('cohorte.codigo_sence')->orWhere('cohorte.codigo_sence', '')
                ->orWhereNull('cohorte.folio_accion_sence')->orWhere('cohorte.folio_accion_sence', ''));
    }

    // ── Relaciones ──

    public function programa(): BelongsTo
    {
        return $this->belongsTo(Programa::class, 'programa_id');
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function inscripciones(): HasMany
    {
        return $this->hasMany(Inscripcion::class, 'cohorte_id');
    }

    /** Cupos de contrato (oportunidades ganadas) cuyos colaboradores se inscriben en esta cohorte. */
    public function cupos(): HasMany
    {
        return $this->hasMany(CupoContrato::class, 'cohorte_id');
    }

    public function licencias(): HasManyThrough
    {
        return $this->hasManyThrough(Licencia::class, CupoContrato::class, 'cohorte_id', 'cupo_contrato_id');
    }

    public function modulos(): HasMany
    {
        return $this->hasMany(Modulo::class, 'programa_id', 'programa_id');
    }

    public function sesiones(): HasMany
    {
        return $this->hasMany(Sesion::class, 'cohorte_id');
    }

    public function resultadosEvaluacion(): HasMany
    {
        return $this->hasMany(ResultadoEvaluacion::class, 'cohorte_id');
    }

    public function satisfacciones(): HasMany
    {
        return $this->hasMany(Satisfaccion::class, 'cohorte_id');
    }

    public function kpis(): HasMany
    {
        return $this->hasMany(KpiEmpresa::class, 'cohorte_id');
    }

    // Vista: indicadores de cohorte
    public function indicadores()
    {
        return $this->hasOne(VIndicadoresCohorte::class, 'cohorte_id');
    }
}
