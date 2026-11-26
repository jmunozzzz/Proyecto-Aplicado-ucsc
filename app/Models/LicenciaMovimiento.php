<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Historial de una licencia: solo se insertan filas. */
class LicenciaMovimiento extends Model
{
    protected $table = 'licencia_movimiento';
    public $timestamps = false;

    public const ACCIONES = [
        'habilitar' => 'Habilitada',
        'suspender' => 'Suspendida',
        'revocar'   => 'Revocada',
        'reactivar' => 'Reactivada',
    ];

    protected $fillable = [
        'licencia_id', 'accion', 'estado_anterior', 'estado_nuevo', 'motivo',
        'responsable_id', 'operacion_systeme_id', 'ocurrido_en',
    ];

    protected $casts = [
        'ocurrido_en' => 'datetime',
    ];

    public function licencia(): BelongsTo
    {
        return $this->belongsTo(Licencia::class, 'licencia_id');
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'responsable_id');
    }

    public function operacion(): BelongsTo
    {
        return $this->belongsTo(OperacionSysteme::class, 'operacion_systeme_id');
    }

    public function accionLabel(): string
    {
        return self::ACCIONES[$this->accion] ?? $this->accion;
    }
}
