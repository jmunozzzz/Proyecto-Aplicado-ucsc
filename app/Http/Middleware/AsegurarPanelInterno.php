<?php

namespace App\Http\Middleware;

use App\Services\Portal\ContextoPortal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * panel.interno — una cuenta solo de portal (RRHH de una empresa) no usa el panel interno:
 * las consultas GET se redirigen a su portal y cualquier otra acción se rechaza.
 */
class AsegurarPanelInterno
{
    public function handle(Request $request, Closure $next): Response
    {
        if (ContextoPortal::esCuentaPortal($request->user())) {
            if ($request->isMethod('GET') && ! $request->expectsJson()) {
                return redirect()->route('portal.inicio');
            }
            abort(403, 'Esta cuenta solo tiene acceso al Portal de RRHH.');
        }

        return $next($request);
    }
}
