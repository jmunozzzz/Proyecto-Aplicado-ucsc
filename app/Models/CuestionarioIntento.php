<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Intento de una persona en un cuestionario, con enlace personal (token guardado como hash).
 * Reglas en App\Services\Cuestionarios\GestionIntentos.
 */
class CuestionarioIntento extends Model
{
    protected $table = 'cuestionario_intento';

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    public const ESTADO_PENDIENTE = 'pendiente';
    public const ESTADO_EN_CURSO = 'en_curso';
    public const ESTADO_RESPONDIDO = 'respondido';
    public const ESTADO_VENCIDO = 'vencido';

    public const ESTADOS = [
        self::ESTADO_PENDIENTE  => 'Sin abrir',
        self::ESTADO_EN_CURSO   => 'En curso',
        self::ESTADO_RESPONDIDO => 'Respondido',
        self::ESTADO_VENCIDO    => 'Enlace vencido',
    ];

    protected $fillable = [
        'cuestionario_id', 'persona_id', 'numero', 'token_hash', 'vence_en', 'correo_enviado_en', 'recordatorio_enviado_en',
        'iniciado_en', 'respondido_en', 'puntaje', 'puntaje_total', 'nota', 'aprobado', 'habilitado_por',
    ];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'numero'            => 'integer',
        'vence_en'          => 'datetime',
        'correo_enviado_en' => 'datetime',
        'recordatorio_enviado_en' => 'datetime',
        'iniciado_en'       => 'datetime',
        'respondido_en'     => 'datetime',
        'puntaje'           => 'integer',
        'puntaje_total'     => 'integer',
        'nota'              => 'decimal:1',
        'aprobado'          => 'boolean',
    ];

    public function cuestionario(): BelongsTo
    {
        return $this->belongsTo(Cuestionario::class, 'cuestionario_id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function respuestas(): HasMany
    {
        return $this->hasMany(CuestionarioRespuesta::class, 'intento_id');
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function respondido(): bool
    {
        return $this->respondido_en !== null;
    }

    public function vencido(): bool
    {
        return ! $this->respondido() && $this->vence_en->isPast();
    }

    public function estado(): string
    {
        return match (true) {
            $this->respondido()        => self::ESTADO_RESPONDIDO,
            $this->vencido()           => self::ESTADO_VENCIDO,
            $this->iniciado_en !== null => self::ESTADO_EN_CURSO,
            default                    => self::ESTADO_PENDIENTE,
        };
    }

    public function estadoLabel(): string
    {
        return self::ESTADOS[$this->estado()];
    }

    /** Porcentaje de logro (0–100) de un intento respondido. */
    public function logroPct(): ?float
    {
        return $this->respondido() && $this->puntaje_total > 0 ? round($this->puntaje / $this->puntaje_total * 100, 1) : null;
    }
}
