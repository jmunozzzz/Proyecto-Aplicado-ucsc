<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Alta o baja de matrícula hecha directamente en Systeme.io y detectada en la sincronización. */
class AccesoEventoSync extends Model
{
    protected $table = 'acceso_evento_sync';
    public $timestamps = false;

    public const ACCION_ALTA = 'alta';
    public const ACCION_BAJA = 'baja';

    protected $fillable = [
        'inscripcion_systeme_id', 'persona_id', 'programa_id', 'accion', 'fecha_aproximada', 'ocurrido_en', 'detectado_en',
    ];

    protected $casts = [
        'fecha_aproximada' => 'boolean',
        'ocurrido_en'      => 'datetime',
        'detectado_en'     => 'datetime',
    ];

    public function inscripcionSysteme(): BelongsTo
    {
        return $this->belongsTo(InscripcionSysteme::class, 'inscripcion_systeme_id');
    }
}
