<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Correo de una persona que pidió la supresión de sus datos: la sincronización de Evolución
 * Consciente omite sus filas. Solo se guarda un HMAC del correo, nunca el correo.
 */
class EcCorreoExcluido extends Model
{
    protected $table = 'ec_correo_excluido';

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = null;

    protected $fillable = ['correo_hash', 'motivo', 'persona_id'];

    /** HMAC del correo normalizado (minúsculas, sin espacios), con la clave de la aplicación. */
    public static function hash(string $correo): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($correo)), (string) config('app.key') ?: 'app-nm');
    }

    /** Excluye un correo (idempotente). */
    public static function excluir(string $correo, ?int $personaId = null, string $motivo = 'anonimizacion'): void
    {
        if (trim($correo) === '') {
            return;
        }
        static::query()->firstOrCreate(['correo_hash' => static::hash($correo)], ['persona_id' => $personaId, 'motivo' => $motivo]);
    }

    /** @return array<string, true> hash => true */
    public static function hashes(): array
    {
        return array_fill_keys(static::query()->pluck('correo_hash')->all(), true);
    }
}
