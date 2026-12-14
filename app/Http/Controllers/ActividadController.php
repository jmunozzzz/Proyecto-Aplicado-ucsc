<?php

namespace App\Http\Controllers;

use App\Services\Auditoria\CatalogoActividad;
use App\Services\Auditoria\ConsultaActividad;
use App\Services\Auditoria\RegistroAuditoria;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Historial de actividad: quién hizo qué en el panel y en los procesos automáticos, leído de
 * `auditoria_acceso`. Solo administradores activos (gate view-actividad).
 */
class ActividadController extends Controller
{
    private const FILTROS = ['usuario', 'modulo', 'tipo', 'empresa', 'desde', 'hasta'];

    public function index(Request $request, ConsultaActividad $actividad): View
    {
        abort_unless($actividad->disponible(), 503, 'Falta la tabla de auditoría.');

        $filtros = $request->only(self::FILTROS);

        return view('actividad.index', [
            'registros'  => $actividad->listar($filtros),
            'filtros'    => $filtros,
            'hayFiltros' => collect($filtros)->filter(fn ($v) => filled($v))->isNotEmpty(),
            'usuarios'   => $actividad->usuarios(),
            'empresas'   => $actividad->empresas(),
            'modulos'    => collect(CatalogoActividad::MODULOS)->map(fn ($m) => $m[0]),
            'tipos'      => CatalogoActividad::TIPOS,
        ]);
    }

    /** CSV para Excel (UTF-8 con BOM y «;»), con los mismos filtros. Queda en la auditoría como «exportacion». */
    public function exportar(Request $request, ConsultaActividad $actividad, RegistroAuditoria $auditoria): StreamedResponse
    {
        abort_unless($actividad->disponible(), 503, 'Falta la tabla de auditoría.');

        // El archivo no incluye el propio registro de esta exportación
        $filtros = $request->only(self::FILTROS) + ['hasta_id' => $actividad->ultimoId()];
        $total = $actividad->contar($filtros);

        $auditoria->registrar('exportacion', 'actividad.historial', 'filas:' . $total);
        Log::info('Historial de actividad exportado', ['filas' => $total, 'user_id' => $request->user()?->id]);

        return response()->streamDownload(function () use ($actividad, $filtros) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, ['Fecha', 'Quién', 'Qué hizo', 'Módulo', 'Tipo', 'Recurso', 'Registro', 'Empresa', 'Campos cambiados'], ';');

            $actividad->recorrer($filtros, function (object $r) use ($salida) {
                fputcsv($salida, array_map(fn ($v) => self::celdaSegura($v), [
                    $r->ocurrido_en->format('d-m-Y H:i:s'),
                    $r->quien,
                    $r->texto,
                    $r->modulo ?? '',
                    CatalogoActividad::TIPOS[$r->tipo] ?? $r->tipo,
                    $r->recurso,
                    $r->registro ?? '',
                    $r->empresa?->razon_social ?? '',
                    implode(' | ', $r->cambios),
                ]), ';');
            });

            fclose($salida);
        }, 'historial-actividad-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Evita que Excel interprete como fórmula un texto que empieza con =, +, - o @. */
    private static function celdaSegura(mixed $valor): string
    {
        $texto = (string) $valor;

        return $texto !== '' && in_array($texto[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $texto : $texto;
    }
}
