<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Persona extends Model
{
    protected $table = 'persona';
    public $timestamps = false;

    protected $fillable = [
        'nombres',
        'apellidos',
        'tipo_documento',
        'numero_documento',
        'pais_documento',
        'email',
        'telefono',
        'pais',
        'region',
        'ciudad',
        'fecha_nacimiento',
        'genero',
        'nivel_educacional',
        'linkedin',
        'origen_lead',
        'estado',
        'id_systeme_contacto',
        'creado_en',
        'anonimizada_en',
        'bloqueada_en',
    ];

    protected $casts = [
        'fecha_nacimiento' => 'date',
        'creado_en'        => 'datetime',
        'anonimizada_en'   => 'datetime',
        'bloqueada_en'     => 'datetime',
    ];

    /** Datos identificatorios reemplazados por supresión (Ley 21.719). */
    public function estaAnonimizada(): bool
    {
        return $this->anonimizada_en !== null;
    }

    /** Tratamiento bloqueado temporalmente: no se envían sus datos a terceros. */
    public function estaBloqueada(): bool
    {
        return $this->bloqueada_en !== null;
    }

    // Nombre completo como atributo calculado
    /**
     * Documento para listados: solo los últimos 4 caracteres (p. ej. «•••.•••.678-K»).
     * El número completo se ve únicamente en la ficha de la persona.
     */
    public function documentoEnmascarado(): ?string
    {
        $numero = trim((string) $this->numero_documento);
        if ($numero === '') {
            return null;
        }
        $limpio = preg_replace('/[^0-9A-Za-z]/', '', $numero);
        $final = mb_substr($limpio, -4);
        if ($this->tipo_documento === 'rut' && strlen($limpio) >= 2) {
            $final = substr($limpio, -4, 3) . '-' . strtoupper(substr($limpio, -1));
        }

        return '•••.•••.' . $final;
    }

    public function getNombreCompletoAttribute(): string
    {
        return "{$this->nombres} {$this->apellidos}";
    }

    // Relaciones
    public function usuario(): HasOne
    {
        return $this->hasOne(Usuario::class, 'persona_id');
    }

    public function historialLaboral(): HasMany
    {
        return $this->hasMany(HistorialLaboral::class, 'persona_id');
    }

    public function inscripciones(): HasMany
    {
        return $this->hasMany(Inscripcion::class, 'persona_id');
    }

    public function solicitudesReunion(): HasMany
    {
        return $this->hasMany(SolicitudReunion::class, 'persona_id')->orderByDesc('solicitado_en');
    }

    public function inscripcionesSysteme(): HasMany
    {
        return $this->hasMany(InscripcionSysteme::class, 'persona_id');
    }

    public function interaccionesMarketing(): HasMany
    {
        return $this->hasMany(InteraccionMarketing::class, 'persona_id');
    }

    public function solicitudesDatos(): HasMany
    {
        return $this->hasMany(SolicitudDatos::class, 'persona_id');
    }

    public function consentimientos(): HasMany
    {
        return $this->hasMany(Consentimiento::class, 'persona_id');
    }
}
