<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Resultado de un quiz de módulo de Evolución Consciente, copiado desde la planilla de Google
 * (App\Services\EvaluacionesEc\SincronizacionEc). Solo lectura en App NM.
 */
class EcResultadoQuiz extends Model
{
    protected $table = 'ec_resultado_quiz';

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'id_externo', 'persona_id', 'correo', 'empresa_texto', 'modulo', 'medicion', 'fecha', 'puntaje',
        'nivel', 'validacion', 'entrega', 'dimensiones', 'sincronizado_en', 'retirado_en',
    ];

    protected $casts = [
        'fecha'           => 'datetime',
        'puntaje'         => 'decimal:2',
        'dimensiones'     => 'array',
        'sincronizado_en' => 'datetime',
        'retirado_en'     => 'datetime',
    ];

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    /** Filas que siguen activas en la planilla. */
    public function scopeVigentes(Builder $q): Builder
    {
        return $q->whereNull('retirado_en');
    }

    public function aprobado(): bool
    {
        return $this->validacion === 'aprobado';
    }
}
