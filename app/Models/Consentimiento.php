<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de la base legal de un tratamiento: consentimiento del titular o encargo de la
 * empresa cliente (nóminas B2B), con la versión y el texto exacto aceptado, la fecha, el medio
 * y la evidencia. Revocarlo no borra el registro: se marca `revocado_en`.
 */
class Consentimiento extends Model
{
    protected $table = 'consentimiento';
    public $timestamps = false;

    public const BASES_LEGALES = [
        'consentimiento'     => 'Consentimiento del titular',
        'encargo_empresa'    => 'Encargo de la empresa cliente',
        'ejecucion_contrato' => 'Ejecución de un contrato',
        'obligacion_legal'   => 'Obligación legal',
    ];

    protected $fillable = [
        'persona_id',
        'finalidad',
        'base_legal',
        'empresa_id',
        'version_texto',
        'texto_aceptado',
        'otorgado_en',
        'revocado_en',
        'medio',
        'evidencia_referencia',
    ];

    protected $casts = [
        'otorgado_en' => 'datetime',
        'revocado_en' => 'datetime',
    ];

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function vigente(): bool
    {
        return $this->revocado_en === null;
    }

    public function baseLegalLabel(): string
    {
        return self::BASES_LEGALES[$this->base_legal] ?? (string) $this->base_legal;
    }
}
