<?php

namespace App\Http\Controllers;

use App\Models\EcResultadoLiderazgo;
use App\Models\EcResultadoQuiz;
use App\Models\EcSincronizacion;
use App\Services\EvaluacionesEc\PanelEjecutivoEc;
use App\Services\EvaluacionesEc\SincronizacionEc;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Panel interno de los resultados de Evolución Consciente copiados desde la planilla de Google:
 * estado de la sincronización, conteos y correos que no calzan con ninguna persona.
 * El panel ejecutivo (panel()) muestra solo agregados, con un mínimo de 3 personas por grupo.
 */
class EvaluacionesEcController extends Controller
{
    public function panel(Request $request, PanelEjecutivoEc $panel): View
    {
        $empresa = $request->query('empresa');

        return view('evaluaciones-ec.panel', $panel->datos(is_string($empresa) && $empresa !== '' ? $empresa : null) + [
            'ultimaOk' => EcSincronizacion::ultimaExitosa(),
        ]);
    }

    public function index(): View
    {
        $quizzes = EcResultadoQuiz::query()->vigentes()->get(['id', 'id_externo', 'persona_id', 'correo', 'empresa_texto', 'modulo', 'medicion', 'fecha', 'validacion']);
        $liderazgo = EcResultadoLiderazgo::query()->vigentes()->get(['id', 'id_externo', 'persona_id', 'correo', 'empresa_texto', 'fecha', 'validacion']);

        $sinVincular = $quizzes->whereNull('persona_id')->map(fn ($r) => ['instrumento' => 'Quiz · ' . $r->modulo] + $this->fila($r))
            ->concat($liderazgo->whereNull('persona_id')->map(fn ($r) => ['instrumento' => 'Test de Liderazgo'] + $this->fila($r)))
            ->sortBy('correo')->values();

        return view('evaluaciones-ec.index', [
            'ultima'       => EcSincronizacion::query()->orderByDesc('iniciada_en')->orderByDesc('id')->first(),
            'ultimaOk'     => EcSincronizacion::ultimaExitosa(),
            'historial'    => EcSincronizacion::query()->orderByDesc('iniciada_en')->orderByDesc('id')->limit(8)->get(),
            'configurado'  => filled(config('services.evaluaciones_ec.url')) && filled(config('services.evaluaciones_ec.token')),
            'quizzes'      => $quizzes,
            'liderazgo'    => $liderazgo,
            'porModulo'    => $this->conteo($quizzes, fn ($r) => $r->modulo . ($r->medicion ? ' · ' . ucfirst($r->medicion) : '')),
            'validacionQ'  => $this->conteo($quizzes, fn ($r) => $r->validacion ?: 'sin validar'),
            'validacionL'  => $this->conteo($liderazgo, fn ($r) => $r->validacion ?: 'sin validar'),
            'sinVincular'  => $sinVincular,
        ]);
    }

    public function sincronizar(SincronizacionEc $sincronizacion): RedirectResponse
    {
        $registro = $sincronizacion->sincronizar('manual');

        return $registro->estado === EcSincronizacion::ESTADO_OK
            ? redirect()->route('evaluaciones-ec.index')->with('status',
                "Sincronizado: {$registro->quizzes} quizzes y {$registro->liderazgo} tests de liderazgo vigentes ({$registro->nuevos} nuevos, {$registro->actualizados} actualizados, {$registro->retirados} retirados).")
            : redirect()->route('evaluaciones-ec.index')->withErrors(['sincronizacion' => 'No se pudo sincronizar: ' . $registro->error]);
    }

    /** @return array{correo: string, empresa: ?string, id: string, fecha: mixed} */
    private function fila($r): array
    {
        return ['correo' => $r->correo, 'empresa' => $r->empresa_texto, 'id' => $r->id_externo, 'fecha' => $r->fecha];
    }

    /** @return Collection<string, int> */
    private function conteo(Collection $filas, callable $clave): Collection
    {
        return $filas->countBy($clave)->sortKeys();
    }
}
