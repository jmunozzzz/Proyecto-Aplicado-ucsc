<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Registro de una sincronización de resultados de Evolución Consciente. */
class EcSincronizacion extends Model
{
    protected $table = 'ec_sincronizacion';
    public $timestamps = false;

    public const ESTADO_OK = 'ok';
    public const ESTADO_ERROR = 'error';

    protected $fillable = [
        'iniciada_en', 'terminada_en', 'estado', 'origen', 'quizzes', 'liderazgo', 'nuevos', 'actualizados',
        'retirados', 'sin_vincular', 'excluidos', 'excluidos_ids', 'dimensiones_liderazgo', 'error', 'generado_en_origen',
    ];

    protected $casts = [
        'iniciada_en'           => 'datetime',
        'terminada_en'          => 'datetime',
        'generado_en_origen'    => 'datetime',
        'dimensiones_liderazgo' => 'array',
        'quizzes'               => 'integer',
        'liderazgo'             => 'integer',
        'nuevos'                => 'integer',
        'actualizados'          => 'integer',
        'retirados'             => 'integer',
        'sin_vincular'          => 'integer',
        'excluidos'             => 'integer',
        'excluidos_ids'         => 'array',
    ];

    public static function ultimaExitosa(): ?self
    {
        return static::query()->where('estado', self::ESTADO_OK)->orderByDesc('iniciada_en')->orderByDesc('id')->first();
    }
}
