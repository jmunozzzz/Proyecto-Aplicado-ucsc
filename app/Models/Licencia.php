<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Licencia de un colaborador en un cupo contratado. Activa = ocupa cupo y está matriculado en
 * Systeme.io; suspendida = temporal (se puede reactivar); revocada = definitiva.
 */
class Licencia extends Model
{
    protected $table = 'licencia';

    public const CREATED_AT = 'creada_en';
    public const UPDATED_AT = 'actualizada_en';

    public const ESTADO_ACTIVA = 'activa';
    public const ESTADO_SUSPENDIDA = 'suspendida';
    public const ESTADO_REVOCADA = 'revocada';

    public const ESTADOS = [
        self::ESTADO_ACTIVA     => 'Activa',
        self::ESTADO_SUSPENDIDA => 'Suspendida',
        self::ESTADO_REVOCADA   => 'Revocada',
    ];

    protected $fillable = [
        'cupo_contrato_id', 'persona_id', 'inscripcion_id', 'estado', 'id_systeme_inscripcion',
        'habilitada_en', 'suspendida_en', 'revocada_en', 'motivo', 'responsable_id',
    ];

    protected $casts = [
        'habilitada_en' => 'datetime',
        'suspendida_en' => 'datetime',
        'revocada_en'   => 'datetime',
    ];

    public function cupo(): BelongsTo
    {
        return $this->belongsTo(CupoContrato::class, 'cupo_contrato_id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function inscripcion(): BelongsTo
    {
        return $this->belongsTo(Inscripcion::class, 'inscripcion_id');
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'responsable_id');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(LicenciaMovimiento::class, 'licencia_id')->orderByDesc('ocurrido_en')->orderByDesc('id');
    }

    public function estadoLabel(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }
}
