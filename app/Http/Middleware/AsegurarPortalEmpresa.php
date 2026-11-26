<?php

namespace App\Http\Middleware;

use App\Services\Portal\ContextoPortal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * portal.empresa — solo cuentas de RRHH de una empresa, con su contacto activo. Publica el
 * contexto (empresa de la sesión) en el contenedor para los controladores del portal.
 */
class AsegurarPortalEmpresa
{
    public function handle(Request $request, Closure $next): Response
    {
        $contexto = ContextoPortal::resolver($request->user());
        abort_if($contexto === null, 403, 'Tu cuenta no tiene acceso al Portal de RRHH.');

        app()->instance(ContextoPortal::class, $contexto);

        return $next($request);
    }
}
