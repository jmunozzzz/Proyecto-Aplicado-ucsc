<?php

namespace App\Http\Controllers;

use App\Models\Cohorte;
use App\Models\Empresa;
use App\Models\OperacionSysteme;
use App\Models\Programa;
use App\Services\Accesos\ConsultaAccesos;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Systeme\OperacionesSysteme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Gestión de accesos (fase 1): quién tiene acceso a qué curso y por qué vía, y los problemas que
 * requieren atención. Solo lectura, salvo reintentar operaciones de acceso fallidas en Systeme.io.
 */
class AccesoController extends Controller
{
    public function index(Request $request, ConsultaAccesos $accesos): View
    {
        if (! $accesos->disponible()) {
            return view('accesos.index', [
                'migracionPendiente' => true,
                'filas'    => new LengthAwarePaginator([], 0, 20, 1, ['path' => $request->url()]),
                'totales'  => ['total' => 0, 'problemas' => 0] + array_fill_keys(array_keys(ConsultaAccesos::ESTADOS), 0),
                'programas' => collect(), 'empresas' => collect(), 'cohortes' => collect(),
            ]);
        }

        $filtros = $request->only(['q', 'programa', 'cohorte', 'empresa', 'origen', 'estado', 'sort', 'dir']);

        return view('accesos.index', [
            'migracionPendiente' => false,
            'filas'     => $accesos->listar($filtros),
            'totales'   => $accesos->totales(),
            'programas' => Programa::query()->orderBy('nombre')->get(['id', 'nombre']),
            'empresas'  => Empresa::query()->whereIn('id', fn ($q) => $q->select('empresa_id')->from('cupo_contrato'))
                ->orderBy('razon_social')->get(['id', 'razon_social']),
            'cohortes'  => Cohorte::query()->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function problemas(ConsultaAccesos $accesos): View
    {
        abort_unless($accesos->disponible(), 503, 'Faltan migraciones del módulo de accesos.');

        return view('accesos.problemas', [
            'totales'      => $accesos->totales(),
            'operaciones'  => $accesos->operacionesConProblemas(),
            'inconsistentes' => $accesos->inconsistentes(),
            'sinVincular'  => $accesos->activosSinVincular(),
        ]);
    }

    /** Vuelve a encolar una operación de acceso fallida (la misma que ya se había decidido enviar). */
    public function reintentar(
        Request $request,
        OperacionSysteme $operacion,
        ConsultaAccesos $accesos,
        OperacionesSysteme $operaciones,
        RegistroAuditoria $auditoria,
    ): RedirectResponse {
        abort_unless($accesos->esOperacionDeAcceso($operacion), 404);

        $volver = redirect()->route('accesos.problemas');

        if ($operacion->estado !== OperacionSysteme::ESTADO_FALLIDA) {
            return $volver->withErrors(['operacion' => 'Solo se pueden reintentar operaciones fallidas.']);
        }

        $operaciones->reintentar($operacion);

        $auditoria->registrar('modificacion', 'operacion_systeme.reintento', $operacion->id, $operacion->empresa_id);
        Log::info('Operación de acceso reintentada', ['operacion_id' => $operacion->id, 'tipo' => $operacion->tipo]);

        $mensaje = match ($operacion->refresh()->estado) {
            OperacionSysteme::ESTADO_COMPLETADA => 'La operación se completó en Systeme.io.',
            OperacionSysteme::ESTADO_FALLIDA    => 'La operación volvió a fallar. Revisa el detalle del error.',
            default                             => 'Operación reenviada a la cola: se completará cuando el proceso de la cola la envíe a Systeme.io.',
        };

        return $volver->with('status', $mensaje);
    }
}
