<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Usuario extends Model
{
    protected $table = 'usuario';
    public $timestamps = false;

    public const PROVEEDOR_LOCAL = 'local';

    protected $fillable = [
        'persona_id',
        'proveedor_auth',
        'sujeto_auth',
        'activo',
    ];

    protected $casts = [
        'activo' => 'boolean',
    ];

    // Relaciones
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function roles(): HasMany
    {
        return $this->hasMany(UsuarioRol::class, 'usuario_id');
    }

    /** Cuenta de acceso (users) de un usuario local; la usan los trabajos en cola para auditar. */
    public function cuentaAcceso(): ?User
    {
        return $this->proveedor_auth === self::PROVEEDOR_LOCAL && ctype_digit((string) $this->sujeto_auth)
            ? User::query()->find((int) $this->sujeto_auth)
            : null;
    }

    /** Nombre para mostrar: el de su persona o, si no tiene, el de su cuenta de acceso local. */
    public function nombreVisible(): string
    {
        if ($this->persona) {
            return $this->persona->nombre_completo;
        }

        if ($this->proveedor_auth === self::PROVEEDOR_LOCAL && ctype_digit((string) $this->sujeto_auth)) {
            $nombre = User::query()->whereKey((int) $this->sujeto_auth)->value('name');
            if ($nombre) {
                return $nombre;
            }
        }

        return 'Usuario #' . $this->id;
    }

    public function tieneRol(string $rol): bool
    {
        if (! $this->activo) {
            return false;
        }

        if ($this->relationLoaded('roles')) {
            return $this->roles->contains(
                fn (UsuarioRol $r) => $r->rol === $rol && $r->empresa_id === null
            );
        }

        return $this->roles()
            ->where('rol', $rol)
            ->whereNull('empresa_id')
            ->exists();
    }
}
