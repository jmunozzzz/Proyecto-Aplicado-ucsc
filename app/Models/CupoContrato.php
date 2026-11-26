<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cupos contratados por una empresa en una oportunidad ganada. Las licencias «activa» nunca
 * superan `total` (control con bloqueo de fila en App\Services\Licencias\GestionLicencias).
 */
class CupoContrato extends Model
{
    protected $table = 'cupo_contrato';

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    public const ESTADO_VIGENTE = 'vigente';
    public const ESTADO_SUSPENDIDO = 'suspendido';
    public const ESTADO_CERRADO = 'cerrado';

    public const ESTADOS = [
        self::ESTADO_VIGENTE    => 'Vigente',
        self::ESTADO_SUSPENDIDO => 'Suspendido',
        self::ESTADO_CERRADO    => 'Cerrado',
    ];

    protected $fillable = [
        'contrato_id', 'empresa_id', 'programa_id', 'cohorte_id', 'total',
        'vigencia_desde', 'vigencia_hasta', 'estado', 'motivo_estado', 'creado_por',
    ];

    protected $casts = [
        'total'          => 'integer',
        'vigencia_desde' => 'date',
        'vigencia_hasta' => 'date',
    ];

    protected $attributes = [
        'estado' => self::ESTADO_VIGENTE,
    ];

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(Contrato::class, 'contrato_id');
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function programa(): BelongsTo
    {
        return $this->belongsTo(Programa::class, 'programa_id');
    }

    public function cohorte(): BelongsTo
    {
        return $this->belongsTo(Cohorte::class, 'cohorte_id');
    }

    public function licencias(): HasMany
    {
        return $this->hasMany(Licencia::class, 'cupo_contrato_id');
    }

    public function activas(): int
    {
        return $this->relationLoaded('licencias')
            ? $this->licencias->where('estado', Licencia::ESTADO_ACTIVA)->count()
            : $this->licencias()->where('estado', Licencia::ESTADO_ACTIVA)->count();
    }

    public function disponibles(): int
    {
        return max(0, $this->total - $this->activas());
    }

    public function estadoLabel(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    public function vencido(): bool
    {
        return $this->vigencia_hasta !== null && $this->vigencia_hasta->endOfDay()->isPast();
    }

    /** Admite habilitar o reactivar licencias. */
    public function admiteLicencias(): bool
    {
        return $this->estado === self::ESTADO_VIGENTE && ! $this->vencido();
    }
}
