<?php

namespace App\Http\Middleware;

use App\Services\Auditoria\CambiosDePeticion;
use App\Services\Auditoria\RegistroAuditoria;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Historial de actividad: registra en `auditoria_acceso` las acciones del panel listadas en
 * config/actividad.php (quién, qué, sobre qué registro y qué campos cambiaron) cuando terminan bien.
 * Una petición rechazada por validación, permisos o error no se registra. Nunca interrumpe la petición.
 */
class RegistrarActividad
{
    public function __construct(
        private CambiosDePeticion $cambios,
        private RegistroAuditoria $auditoria,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $definicion = $request->isMethod('GET') || $request->isMethod('HEAD')
            ? null
            : (config('actividad.rutas')[$request->route()?->getName() ?? ''] ?? null);

        if ($definicion === null) {
            return $next($request);
        }

        $this->cambios->iniciar();
        try {
            $respuesta = $next($request);
            $this->registrar($request, $respuesta, $definicion);
        } finally {
            $this->cambios->detener();
        }

        return $respuesta;
    }

    private function registrar(Request $request, Response $respuesta, array $definicion): void
    {
        if ($request->user() === null || ! $this->exitosa($request, $respuesta)) {
            return;
        }

        [$accion, $recurso] = $definicion;
        $parametro = $definicion[2] ?? null;

        try {
            $registro = $parametro !== null ? $this->clave($request->route($parametro)) : $this->clave($this->cambios->primerCreado());
            $empresa = $this->clave($request->route('empresa'));
            $cambios = $this->cambios->cambios();

            $this->auditoria->registrar(
                $accion,
                $recurso,
                $registro,
                is_numeric($empresa) ? (int) $empresa : null,
                $request->user(),
                $cambios !== [] ? ['cambios' => $cambios] : [],
            );
        } catch (Throwable $e) {
            Log::warning('No se pudo registrar la actividad', ['ruta' => $request->route()?->getName(), 'error' => class_basename($e)]);
        }
    }

    /** Terminó bien: sin error HTTP y sin errores de validación devueltos en esta misma petición. */
    private function exitosa(Request $request, Response $respuesta): bool
    {
        if ($respuesta->getStatusCode() >= 400) {
            return false;
        }

        return ! $request->hasSession() || ! in_array('errors', (array) $request->session()->get('_flash.new', []), true);
    }

    private function clave(mixed $valor): int|string|null
    {
        return match (true) {
            $valor instanceof Model            => $valor->getKey(),
            is_int($valor), is_string($valor)  => $valor,
            default                            => null,
        };
    }
}
