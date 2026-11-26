<?php

namespace App\Services\Portal;

use App\Models\ContactoEmpresa;
use App\Models\Empresa;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use Illuminate\Support\Facades\Schema;

/**
 * Contexto del Portal de RRHH para la cuenta autenticada.
 *
 * La empresa se resuelve SOLO desde la cuenta en sesión (su único rol «rrhh» con empresa y el
 * contacto activo vinculado a esa misma empresa). Nunca se lee un empresa_id de la URL, del
 * formulario ni de la sesión HTTP: así no hay forma de pedir datos de otra empresa.
 */
final class ContextoPortal
{
    private function __construct(
        public readonly User $user,
        public readonly Usuario $usuario,
        public readonly Empresa $empresa,
        public readonly ContactoEmpresa $contacto,
    ) {}

    /** null si la cuenta no puede usar el portal (sin rol, varias empresas, contacto inactivo, cuenta interna…). */
    public static function resolver(?User $user): ?self
    {
        if ($user === null || ! $user->estaActivo() || ! Schema::hasTable('usuario_rol')) {
            return null;
        }

        $usuario = $user->usuarioDominio();
        if ($usuario === null || ! $usuario->activo) {
            return null;
        }

        $roles = UsuarioRol::query()->where('usuario_id', $usuario->id)->get();
        // Una cuenta interna (con algún rol global) no usa el portal
        if ($roles->contains(fn ($r) => $r->empresa_id === null)) {
            return null;
        }

        $empresas = $roles->where('rol', UsuarioRol::ROL_RRHH)->pluck('empresa_id')->unique()->values();
        if ($empresas->count() !== 1) {
            return null;
        }

        $empresaId = (int) $empresas->first();
        $contacto = ContactoEmpresa::query()
            ->where('usuario_id', $usuario->id)->where('empresa_id', $empresaId)->where('activo', true)
            ->first();
        $empresa = $contacto ? Empresa::query()->find($empresaId) : null;

        return $empresa ? new self($user, $usuario, $empresa, $contacto) : null;
    }

    /**
     * La cuenta es solo de portal: tiene rol «rrhh» de empresa y ningún rol global (no entra al
     * panel interno). Otras combinaciones de roles por empresa siguen recibiendo 403 en el panel.
     */
    public static function esCuentaPortal(?User $user): bool
    {
        if ($user === null || ! Schema::hasTable('usuario_rol')) {
            return false;
        }
        $usuario = $user->usuarioDominio();
        if ($usuario === null) {
            return false;
        }
        $roles = UsuarioRol::query()->where('usuario_id', $usuario->id)->get(['rol', 'empresa_id']);

        return $roles->contains(fn ($r) => $r->rol === UsuarioRol::ROL_RRHH)
            && $roles->every(fn ($r) => $r->empresa_id !== null);
    }
}
