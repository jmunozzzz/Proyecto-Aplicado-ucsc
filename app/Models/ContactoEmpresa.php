<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Contacto comercial de una empresa (tabla `contacto_empresa`).
 * El correo es único por empresa. No se elimina (lo referencian contacto_rol y
 * reporte_destinatario): se desactiva. Roles (decisor, RR. HH., pagador, usuario del portal) en contacto_rol.
 */
class ContactoEmpresa extends Model
{
    protected $table = 'contacto_empresa';
    public $timestamps = false;

    /** Roles del contacto en la relación comercial (CHECK de contacto_rol.rol). */
    public const ROLES = [
        'decisor'        => 'Decisor',
        'rrhh'           => 'RR. HH.',
        'pagador'        => 'Pagador',
        'usuario_portal' => 'Usuario del portal',
    ];

    protected $fillable = [
        'empresa_id',
        'nombre',
        'cargo',
        'email',
        'telefono',
        'activo',
        'usuario_id',
        'portal_invitado_en',
        'portal_activado_en',
    ];

    protected $casts = [
        'activo'             => 'boolean',
        'portal_invitado_en' => 'datetime',
        'portal_activado_en' => 'datetime',
    ];

    /** Roles que pueden recibir acceso al Portal de RRHH. */
    public const ROLES_PORTAL = ['rrhh', 'usuario_portal'];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /** Cuenta de dominio con la que el contacto entra al Portal de RRHH. */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /** sin_acceso | invitado | activo | desactivado */
    public function estadoPortal(): string
    {
        if ($this->usuario_id === null) {
            return 'sin_acceso';
        }
        $usuario = $this->usuario;
        if ($usuario === null || ! $usuario->activo) {
            return 'desactivado';
        }

        return $this->portal_activado_en !== null ? 'activo' : 'invitado';
    }

    /** @return list<string> claves de ROLES asignadas, en el orden de ROLES */
    public function roles(): array
    {
        $asignados = DB::table('contacto_rol')->where('contacto_id', $this->id)->pluck('rol')->all();

        return array_values(array_intersect(array_keys(self::ROLES), $asignados));
    }

    /** Reemplaza los roles del contacto (la clave primaria (contacto_id, rol) evita repetidos). */
    public function sincronizarRoles(array $roles): void
    {
        $roles = array_values(array_intersect(array_keys(self::ROLES), $roles));

        DB::transaction(function () use ($roles) {
            DB::table('contacto_rol')->where('contacto_id', $this->id)->whereNotIn('rol', $roles)->delete();
            $existentes = DB::table('contacto_rol')->where('contacto_id', $this->id)->pluck('rol')->all();
            foreach (array_diff($roles, $existentes) as $rol) {
                DB::table('contacto_rol')->insert(['contacto_id' => $this->id, 'rol' => $rol]);
            }
        });
    }

    /**
     * Roles de varios contactos en una sola consulta.
     *
     * @param  iterable<int>  $ids
     * @return array<int, list<string>>
     */
    public static function rolesDe(iterable $ids): array
    {
        $porContacto = [];
        $ids = collect($ids)->all();
        if ($ids === []) {
            return [];
        }
        foreach (DB::table('contacto_rol')->whereIn('contacto_id', $ids)->get() as $fila) {
            $porContacto[(int) $fila->contacto_id][] = $fila->rol;
        }

        return array_map(fn ($r) => array_values(array_intersect(array_keys(self::ROLES), $r)), $porContacto);
    }
}
