<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Envío (o intento) de un reporte programado en un turno. Sin datos personales: solo cifras. */
class ReporteEnvio extends Model
{
    protected $table = 'reporte_envio';
    public $timestamps = false;

    public const ESTADOS = [
        'enviado'           => 'Enviado',
        'sin_destinatarios' => 'Sin destinatarios',
        'fallido'           => 'Fallido',
    ];

    protected $fillable = ['reporte_id', 'empresa_id', 'programado_para', 'estado', 'destinatarios', 'resumen', 'error', 'procesado_en'];

    protected $casts = [
        'programado_para' => 'datetime',
        'procesado_en'    => 'datetime',
        'resumen'         => 'array',
        'destinatarios'   => 'integer',
    ];

    public function reporte(): BelongsTo
    {
        return $this->belongsTo(ReporteProgramado::class, 'reporte_id');
    }

    public function estadoLabel(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }
}
