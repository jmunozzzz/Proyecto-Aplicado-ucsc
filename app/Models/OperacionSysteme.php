<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Escritura pendiente o realizada en Systeme.io (cola saliente con trazabilidad y reintentos).
 */
class OperacionSysteme extends Model
{
    protected $table = 'operacion_systeme';

    public const CREATED_AT = 'creada_en';
    public const UPDATED_AT = 'actualizada_en';

    public const TIPOS = [
        'buscar_o_crear_contacto' => 'Buscar o crear contacto',
        'actualizar_contacto'     => 'Actualizar contacto',
        'asignar_etiqueta'        => 'Asignar etiqueta',
        'quitar_etiqueta'         => 'Quitar etiqueta',
        'crear_etiqueta'          => 'Crear etiqueta',
        'matricular'              => 'Matricular en curso',
        'dar_de_baja_matricula'   => 'Dar de baja matrícula',
        'eliminar_contacto'       => 'Eliminar contacto',
    ];

    public const ESTADO_PENDIENTE  = 'pendiente';
    public const ESTADO_EN_PROCESO = 'en_proceso';
    public const ESTADO_COMPLETADA = 'completada';
    public const ESTADO_FALLIDA    = 'fallida';
    public const ESTADO_CANCELADA  = 'cancelada';

    public const ESTADOS = [
        self::ESTADO_PENDIENTE  => 'Pendiente',
        self::ESTADO_EN_PROCESO => 'En proceso',
        self::ESTADO_COMPLETADA => 'Completada',
        self::ESTADO_FALLIDA    => 'Fallida',
        self::ESTADO_CANCELADA  => 'Cancelada',
    ];

    protected $fillable = [
        'tipo', 'estado', 'clave_idempotencia', 'payload', 'respuesta', 'codigo_http',
        'intentos', 'max_intentos', 'disponible_en', 'ultimo_error',
        'empresa_id', 'persona_id', 'solicitada_por', 'referencia_tipo', 'referencia_id', 'completada_en',
    ];

    protected $casts = [
        'payload'       => 'array',
        'respuesta'     => 'array',
        'codigo_http'   => 'integer',
        'intentos'      => 'integer',
        'max_intentos'  => 'integer',
        'disponible_en' => 'datetime',
        'completada_en' => 'datetime',
    ];

    protected $attributes = [
        'estado'       => self::ESTADO_PENDIENTE,
        'intentos'     => 0,
        'max_intentos' => 8,
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'solicitada_por');
    }

    public function tipoLabel(): string
    {
        return self::TIPOS[$this->tipo] ?? $this->tipo;
    }

    public function estadoLabel(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    public function terminada(): bool
    {
        return in_array($this->estado, [self::ESTADO_COMPLETADA, self::ESTADO_FALLIDA, self::ESTADO_CANCELADA], true);
    }
}
