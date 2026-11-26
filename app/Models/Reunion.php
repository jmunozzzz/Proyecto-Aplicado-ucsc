<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Reserva en Calendly, registrada solo a partir de webhooks con firma verificada
 * (o de la respuesta de la API de Calendly al cancelar desde el panel).
 */
class Reunion extends Model
{
    protected $table = 'reunion';
    public $timestamps = false;

    public const ESTADO_CONFIRMADA = 'confirmada';
    public const ESTADO_CANCELADA = 'cancelada';
    public const ESTADO_REPROGRAMADA = 'reprogramada';

    public const ESTADOS = [
        self::ESTADO_CONFIRMADA   => 'Reunión confirmada',
        self::ESTADO_CANCELADA    => 'Cancelada',
        self::ESTADO_REPROGRAMADA => 'Reprogramada',
    ];

    public const CORRELACIONES = [
        'utm_content'        => 'Identificador de la solicitud verificado',
        'conciliacion_email' => 'Conciliación por correo (coincidencia única)',
        'reprogramacion'     => 'Heredada de la reserva reprogramada',
        'manual'             => 'Vinculada manualmente',
        'pendiente_revision' => 'Sin solicitud asociada',
        'ambigua'            => 'Varias solicitudes posibles: revisar',
    ];

    protected $fillable = [
        'solicitud_reunion_id', 'proveedor', 'estado',
        'id_externo_invitado', 'id_externo_evento', 'correlacion',
        'invitado_nombre', 'invitado_email', 'invitado_zona_horaria',
        'responsable_nombre', 'responsable_email', 'responsable_id_externo',
        'inicio', 'fin', 'enlace_videollamada', 'enlace_cancelar', 'enlace_reprogramar',
        'cancelada_en', 'cancelada_por_tipo', 'motivo_cancelacion',
        'reprogramada_desde_id', 'reprogramada_desde_invitado', 'reprogramada_a_invitado',
        'ultimo_evento_en', 'registrada_en', 'actualizado_en',
    ];

    protected $casts = [
        'inicio'           => 'datetime',
        'fin'              => 'datetime',
        'cancelada_en'     => 'datetime',
        'ultimo_evento_en' => 'datetime',
        'registrada_en'    => 'datetime',
        'actualizado_en'   => 'datetime',
    ];

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudReunion::class, 'solicitud_reunion_id');
    }

    public function anterior(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reprogramada_desde_id');
    }

    public function siguiente(): HasOne
    {
        return $this->hasOne(self::class, 'reprogramada_desde_id');
    }

    public function estadoLabel(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    /** UUID del evento programado (último segmento de su URI), requerido por la API de cancelación. */
    public function uuidEvento(): ?string
    {
        $uuid = basename(parse_url((string) $this->id_externo_evento, PHP_URL_PATH) ?? '');

        return preg_match('/^[A-Za-z0-9-]+$/', $uuid) ? $uuid : null;
    }

    /** Fecha en la zona horaria de presentación (las columnas están en UTC). */
    public function enZona(string $campo): ?\Illuminate\Support\Carbon
    {
        return $this->{$campo}?->copy()->setTimezone(config('services.calendly.timezone', 'America/Santiago'));
    }
}
