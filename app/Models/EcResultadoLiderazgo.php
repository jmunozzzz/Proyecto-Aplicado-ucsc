<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Resultado del Test de Liderazgo de Evolución Consciente (D01–D12, 0–100), copiado desde la
 * planilla de Google. En las vistas de gerencia solo se usa agregado (mínimo 3 personas).
 */
class EcResultadoLiderazgo extends Model
{
    protected $table = 'ec_resultado_liderazgo';

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'id_externo', 'persona_id', 'correo', 'cargo', 'empresa_texto', 'fecha', 'validacion', 'entrega',
        'dimensiones', 'sincronizado_en', 'retirado_en',
    ];

    protected $casts = [
        'fecha'           => 'datetime',
        'dimensiones'     => 'array',
        'sincronizado_en' => 'datetime',
        'retirado_en'     => 'datetime',
    ];

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function scopeVigentes(Builder $q): Builder
    {
        return $q->whereNull('retirado_en');
    }

    public function aprobado(): bool
    {
        return $this->validacion === 'aprobado';
    }
}
