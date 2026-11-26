<?php

namespace App\Policies;

use App\Models\Cohorte;
use App\Models\User;

/**
 * Cohortes: el detalle muestra datos personales de los participantes (nombre, correo, avance),
 * por eso la consulta y la gestión quedan, como Personas y Empresas, para administradores activos.
 * Las reglas de negocio (bloqueos por vínculos, cupos, SENCE) no son de autorización: están en
 * App\Services\Cohortes\GestionCohortes.
 */
class CohortePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->esAdministradorActivo();
    }

    public function view(User $user, Cohorte $cohorte): bool
    {
        return $user->esAdministradorActivo();
    }

    public function create(User $user): bool
    {
        return $user->esAdministradorActivo();
    }

    public function update(User $user, Cohorte $cohorte): bool
    {
        return $user->esAdministradorActivo();
    }

    public function cambiarEstado(User $user, Cohorte $cohorte): bool
    {
        return $user->esAdministradorActivo();
    }

    public function delete(User $user, Cohorte $cohorte): bool
    {
        return $user->esAdministradorActivo();
    }
}
