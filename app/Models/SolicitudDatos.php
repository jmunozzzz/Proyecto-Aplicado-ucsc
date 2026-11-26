<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Solicitud de un titular para ejercer sus derechos (Ley 21.719): acceso, rectificación,
 * supresión, oposición, portabilidad, bloqueo u otra. Plazo legal en `vence_en`
 * (config/privacidad.php), prórroga única con motivo y constancia de verificación de identidad.
 */
class SolicitudDatos extends Model
{
    protected $table = 'solicitud_datos';
    public $timestamps = false;

    public const ESTADO_PENDIENTE  = 'pendiente';
    public const ESTADO_EN_PROCESO = 'en_proceso';
    public const ESTADO_RESPONDIDA = 'respondida';
    public const ESTADO_RECHAZADA  = 'rechazada';

    public const ESTADOS = [
        self::ESTADO_PENDIENTE  => 'Pendiente',
        self::ESTADO_EN_PROCESO => 'En proceso',
        self::ESTADO_RESPONDIDA => 'Respondida',
        self::ESTADO_RECHAZADA  => 'Rechazada',
    ];

    public const ESTADOS_ABIERTOS = [self::ESTADO_PENDIENTE, self::ESTADO_EN_PROCESO];

    protected $fillable = [
        'persona_id',
        'tipo',
        'canal',
        'fecha',
        'vence_en',
        'prorrogada_en',
        'motivo_prorroga',
        'identidad_verificada_en',
        'identidad_verificada_por',
        'identidad_metodo',
        'detalle',
        'estado',
        'respuesta',
        'respondida_en',
        'responsable_id',
    ];

    protected $casts = [
        'fecha'                   => 'datetime',
        'vence_en'                => 'datetime',
        'prorrogada_en'           => 'datetime',
        'identidad_verificada_en' => 'datetime',
        'respondida_en'           => 'datetime',
    ];

    // Relaciones
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    /** Responsable de gestionarla: cuenta de dominio (`usuario`), no una persona. */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'responsable_id');
    }

    public function verificador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'identidad_verificada_por');
    }

    // Consultas
    public function scopeAbiertas(Builder $q): Builder
    {
        return $q->whereIn('estado', self::ESTADOS_ABIERTOS);
    }

    public function scopeVencidas(Builder $q): Builder
    {
        return $q->abiertas()->where('vence_en', '<', now());
    }

    public function scopePorVencer(Builder $q): Builder
    {
        return $q->abiertas()->whereBetween('vence_en', [now(), now()->addDays((int) config('privacidad.plazos.aviso_por_vencer_dias', 5))]);
    }

    // Presentación y reglas
    public function tipoLabel(): string
    {
        return config("privacidad.tipos_solicitud.{$this->tipo}.label") ?? $this->tipo;
    }

    public function canalLabel(): string
    {
        return config("privacidad.canales.{$this->canal}") ?? (string) $this->canal;
    }

    public function estadoLabel(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    public function estaAbierta(): bool
    {
        return in_array($this->estado, self::ESTADOS_ABIERTOS, true);
    }

    public function identidadVerificada(): bool
    {
        return $this->identidad_verificada_en !== null;
    }

    public function fueProrrogada(): bool
    {
        return $this->prorrogada_en !== null;
    }

    /** Días corridos que faltan para el vencimiento (negativo si venció). Null si está cerrada. */
    public function diasRestantes(): ?int
    {
        if (! $this->estaAbierta() || $this->vence_en === null) {
            return null;
        }

        return (int) floor(now()->diffInDays($this->vence_en, false));
    }

    /** vencida | por_vencer | al_dia | cerrada */
    public function situacionPlazo(): string
    {
        $dias = $this->diasRestantes();
        if ($dias === null) {
            return 'cerrada';
        }
        if ($this->vence_en->isPast()) {
            return 'vencida';
        }

        return $dias <= (int) config('privacidad.plazos.aviso_por_vencer_dias', 5) ? 'por_vencer' : 'al_dia';
    }

    /** Vencimiento legal a partir de la fecha de recepción. */
    public static function calcularVencimiento(Carbon $recepcion): Carbon
    {
        return $recepcion->copy()->addDays((int) config('privacidad.plazos.respuesta_dias', 30));
    }
}
