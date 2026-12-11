<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Acceso directo dado o quitado a mano desde Gestión de accesos (con su operación en Systeme.io). */
class AccesoMovimiento extends Model
{
    protected $table = 'acceso_movimiento';
    public $timestamps = false;

    public const ACCION_OTORGAR = 'otorgar';
    public const ACCION_RETIRAR = 'retirar';

    public const ACCIONES = [
        self::ACCION_OTORGAR => 'Dio acceso',
        self::ACCION_RETIRAR => 'Quitó acceso',
    ];

    protected $fillable = [
        'persona_id', 'programa_id', 'accion', 'motivo', 'inscripcion_systeme_id',
        'id_systeme_inscripcion', 'etiquetas', 'operacion_id', 'usuario_id', 'ocurrido_en',
    ];

    protected $casts = [
        'etiquetas'   => 'array',
        'ocurrido_en' => 'datetime',
    ];

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function programa(): BelongsTo
    {
        return $this->belongsTo(Programa::class, 'programa_id');
    }

    public function operacion(): BelongsTo
    {
        return $this->belongsTo(OperacionSysteme::class, 'operacion_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function accionLabel(): string
    {
        return self::ACCIONES[$this->accion] ?? $this->accion;
    }
}
