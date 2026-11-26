<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Traza de una regla automática: ejecutada, omitida, con error o simulada (prueba). Solo se insertan filas. */
class ReglaEjecucion extends Model
{
    protected $table = 'regla_ejecucion';
    public $timestamps = false;

    public const RESULTADOS = [
        'ejecutada' => 'Ejecutada',
        'omitida'   => 'Omitida',
        'error'     => 'Error',
        'simulada'  => 'Prueba (simulada)',
    ];

    protected $fillable = [
        'regla_id', 'regla_version', 'evento_integracion_id', 'persona_id', 'resultado', 'detalle', 'probada_por', 'ejecutada_en',
    ];

    protected $casts = [
        'detalle'      => 'array',
        'ejecutada_en' => 'datetime',
    ];

    public function regla(): BelongsTo
    {
        return $this->belongsTo(ReglaAutomatica::class, 'regla_id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function resultadoLabel(): string
    {
        return self::RESULTADOS[$this->resultado] ?? $this->resultado;
    }
}
