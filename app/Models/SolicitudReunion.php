<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Solicitud de reunión enviada desde la landing. Su estado resume el de sus reservas en Calendly.
 */
class SolicitudReunion extends Model
{
    protected $table = 'solicitud_reunion';
    public $timestamps = false;

    public const ESTADO_RECIBIDA = 'solicitud_recibida';
    public const ESTADO_CONFIRMADA = 'reunion_confirmada';
    public const ESTADO_CANCELADA = 'cancelada';
    public const ESTADO_REPROGRAMADA = 'reprogramada';

    public const ESTADOS = [
        self::ESTADO_RECIBIDA     => 'Solicitud recibida',
        self::ESTADO_CONFIRMADA   => 'Reunión confirmada',
        self::ESTADO_CANCELADA    => 'Cancelada',
        self::ESTADO_REPROGRAMADA => 'Reprogramada',
    ];

    public const VINCULADA = 'vinculada';
    public const SIN_COINCIDENCIA = 'sin_coincidencia';
    public const CONFLICTO = 'conflicto';

    public const TAMANOS = [
        '1-10'    => '1–10 colaboradores',
        '11-50'   => '11–50 colaboradores',
        '51-200'  => '51–200 colaboradores',
        '201-500' => '201–500 colaboradores',
        '500+'    => 'Más de 500 colaboradores',
    ];

    public const RESULTADOS = [
        'pendiente'         => 'Pendiente de evaluar',
        'interesado'        => 'Interesado',
        'propuesta_enviada' => 'Propuesta enviada',
        'ganado'            => 'Ganado',
        'perdido'           => 'Perdido',
        'no_asistio'        => 'No asistió',
        'sin_interes'       => 'Sin interés',
    ];

    protected $fillable = [
        'public_id', 'origen', 'estado',
        'nombre_completo', 'email', 'empresa', 'cargo', 'tamano_organizacion', 'desafio',
        'persona_id', 'vinculacion_persona',
        'notas_reunion', 'resultado_comercial', 'proxima_accion', 'proxima_accion_fecha',
        'seguimiento_actualizado_por', 'seguimiento_actualizado_en',
        'solicitado_en', 'actualizado_en',
    ];

    protected $casts = [
        'solicitado_en'              => 'datetime',
        'actualizado_en'             => 'datetime',
        'seguimiento_actualizado_en' => 'datetime',
        'proxima_accion_fecha'       => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $solicitud) {
            $solicitud->public_id ??= (string) Str::uuid();
            $solicitud->email = strtolower(trim((string) $solicitud->email));
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function reuniones(): HasMany
    {
        return $this->hasMany(Reunion::class, 'solicitud_reunion_id');
    }

    public function estadoLabel(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    /** Reserva vigente (confirmada) o, si no hay, la más reciente. */
    public function reunionActual(): ?Reunion
    {
        $reuniones = $this->relationLoaded('reuniones') ? $this->reuniones : $this->reuniones()->get();

        return $reuniones->where('estado', Reunion::ESTADO_CONFIRMADA)->sortByDesc('inicio')->first()
            ?? $reuniones->sortByDesc('registrada_en')->sortByDesc('id')->first();
    }

    /**
     * Recalcula el estado a partir de las reservas confirmadas por el proveedor:
     * sin reservas → recibida; reserva vigente → confirmada (o reprogramada si viene de una reprogramación);
     * solo reservas canceladas → cancelada.
     */
    public function recalcularEstado(): void
    {
        $reuniones = $this->reuniones()->get();
        $vigente = $reuniones->where('estado', Reunion::ESTADO_CONFIRMADA)->sortByDesc('inicio')->first();

        $estado = match (true) {
            $reuniones->isEmpty() => self::ESTADO_RECIBIDA,
            $vigente !== null => ($vigente->reprogramada_desde_id !== null || $vigente->reprogramada_desde_invitado !== null)
                ? self::ESTADO_REPROGRAMADA
                : self::ESTADO_CONFIRMADA,
            // Sin reserva vigente: si la última se reprogramó y la nueva aún no llega, sigue «Reprogramada»
            $reuniones->contains('estado', Reunion::ESTADO_REPROGRAMADA)
                && $reuniones->where('estado', Reunion::ESTADO_CANCELADA)->isEmpty() => self::ESTADO_REPROGRAMADA,
            default => self::ESTADO_CANCELADA,
        };

        if ($estado !== $this->estado) {
            $this->estado = $estado;
            $this->actualizado_en = now();
            $this->save();
        }
    }
}
