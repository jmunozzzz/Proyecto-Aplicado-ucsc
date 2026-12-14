<?php

namespace App\Http\Controllers;

use App\Models\Licencia;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Cuestionarios\EscalaNota;
use App\Services\Cuestionarios\NotasEvaluacion;
use App\Services\EvaluacionesEc\PanelEjecutivoEc;
use App\Services\Portal\ContextoPortal;
use App\Services\Portal\SeguimientoColaboradores;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Portal de RRHH (vista externa B2B). La empresa SIEMPRE es la del contexto de la sesión
 * (middleware portal.empresa): ninguna acción recibe ni lee un empresa_id de la petición.
 */
class PortalController extends Controller
{
    public function __construct(
        private SeguimientoColaboradores $seguimiento,
        private RegistroAuditoria $auditoria,
        private NotasEvaluacion $notas,
    ) {}

    public function inicio(): View
    {
        $empresa = $this->contexto()->empresa;
        $filas = $this->seguimiento->filas($empresa);
        $this->auditoria->registrar('consulta', 'portal.resumen', null, $empresa->id, $this->contexto()->user);

        $activas = $filas->where('licencia', Licencia::ESTADO_ACTIVA);

        return view('portal.inicio', [
            'contexto'  => $this->contexto(),
            'kpis'      => $this->seguimiento->kpis($empresa, $filas),
            'evaluacionesPorModulo' => $this->notas->porModulo($activas),
            'porPrograma' => $filas->where('licencia', Licencia::ESTADO_ACTIVA)->groupBy('programa')
                ->map(fn ($g) => ['colaboradores' => $g->count(), 'avance' => round($g->avg(fn ($f) => $f['avance'] ?? 0), 1), 'completaron' => $g->where('completado', true)->count()])
                ->sortKeys(),
        ]);
    }

    public function colaboradores(Request $request): View
    {
        $empresa = $this->contexto()->empresa;
        $todas = $this->seguimiento->filas($empresa);
        $filtros = $this->filtros($request);
        $filas = $this->seguimiento->filtrar($todas, $filtros);

        $porPagina = 25;
        $pagina = max(1, (int) $request->input('page', 1));
        $paginadas = new LengthAwarePaginator($filas->forPage($pagina, $porPagina)->values(), $filas->count(), $porPagina, $pagina,
            ['path' => $request->url(), 'query' => $request->query()]);

        $this->auditoria->registrar('consulta', 'portal.colaboradores', null, $empresa->id, $this->contexto()->user);

        return view('portal.colaboradores', [
            'contexto'  => $this->contexto(),
            'filas'     => $paginadas,
            'filtros'   => $filtros,
            'programas' => $todas->pluck('programa', 'programa_id')->filter()->sort(),
            'total'     => $todas->count(),
        ]);
    }

    /** Resultados de Evolución Consciente de la empresa: solo agregados, mínimo 3 personas por grupo. */
    public function evaluaciones(PanelEjecutivoEc $panel): View
    {
        $empresa = $this->contexto()->empresa;
        $this->auditoria->registrar('consulta', 'portal.evaluaciones_ec', null, $empresa->id, $this->contexto()->user);

        return view('portal.evaluaciones', $panel->paraEmpresa($empresa) + ['contexto' => $this->contexto()]);
    }

    /** Mismo listado y filtros en CSV para Excel (sin RUT ni teléfono). */
    public function exportar(Request $request): StreamedResponse
    {
        $empresa = $this->contexto()->empresa;
        $filas = $this->seguimiento->filtrar($this->seguimiento->filas($empresa), $this->filtros($request));
        $this->auditoria->registrar('exportacion', 'portal.colaboradores', 'filas:' . $filas->count(), $empresa->id, $this->contexto()->user);

        $numero = fn (?float $v, int $d = 1) => $v === null ? '' : number_format($v, $d, ',', '');
        $celda = fn ($v) => ($t = (string) $v) !== '' && in_array($t[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $t : $t;

        return response()->streamDownload(function () use ($filas, $numero, $celda) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, ['Nombres', 'Apellidos', 'Correo', 'Cargo', 'Área', 'Programa', 'Cohorte', 'Licencia', 'Acceso a la plataforma',
                'Avance (%)', 'Última actividad', 'Asistencia (%)', 'Nota', 'Estado de la nota', 'Evaluaciones por módulo', 'Certificado'], ';');
            foreach ($filas as $f) {
                $ev = $f['evaluacion'];
                fputcsv($salida, array_map($celda, [
                    $f['nombres'], $f['apellidos'], $f['email'], $f['cargo'] ?? '', $f['area'] ?? '', $f['programa'] ?? '', $f['cohorte'] ?? '',
                    $this->licenciaLabel($f['licencia']), $f['acceso'], $numero($f['avance']),
                    $f['ultima']?->timezone('America/Santiago')->format('d-m-Y H:i') ?? '', $numero($f['asistencia']), $numero($f['nota']),
                    $ev['total'] > 0 ? NotasEvaluacion::etiqueta($ev) . ($ev['aprobado'] === null ? '' : ($ev['aprobado'] ? ' · Aprobado' : ' · Reprobado')) : '',
                    collect($ev['modulos'])->map(fn ($m) => "M{$m['orden']}: " . ($m['nota'] === null ? 'pendiente'
                        : EscalaNota::formato($m['nota']) . ($m['aprobado'] ? ' (aprobado)' : ' (reprobado)')))->implode(' | '),
                    $f['certificado'] ?? 'Pendiente',
                ]), ';');
            }
            fclose($salida);
        }, 'colaboradores-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Contexto publicado por el middleware portal.empresa (la empresa de la sesión). */
    private function contexto(): ContextoPortal
    {
        return app(ContextoPortal::class);
    }

    public static function licenciaLabel(string $estado): string
    {
        return Licencia::ESTADOS[$estado] ?? 'Sin licencia';
    }

    /** Solo filtros de contenido: cualquier otro parámetro (p. ej. empresa_id) se ignora. */
    private function filtros(Request $request): array
    {
        return [
            'q'        => mb_substr(trim((string) $request->input('q')), 0, 100),
            'programa' => ctype_digit((string) $request->input('programa')) ? (int) $request->input('programa') : null,
            'licencia' => in_array($request->input('licencia'), ['activa', 'suspendida', 'revocada', 'sin_licencia'], true) ? $request->input('licencia') : null,
            'tramo'    => array_key_exists((string) $request->input('tramo'), SeguimientoColaboradores::TRAMOS) ? $request->input('tramo') : null,
        ];
    }
}
