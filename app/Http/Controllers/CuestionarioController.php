<?php

namespace App\Http\Controllers;

use App\Http\Requests\Cuestionarios\GuardarPreguntaRequest;
use App\Models\Cuestionario;
use App\Models\CuestionarioPregunta;
use App\Models\Modulo;
use App\Models\Programa;
use App\Services\Cuestionarios\EscalaNota;
use App\Services\Cuestionarios\GestionCuestionarios;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Panel interno de cuestionarios por módulo: ficha con reglas de nota, alta, datos generales,
 * preguntas (crear, editar, ordenar, eliminar), vista previa, publicar y despublicar.
 * Leer: 'view-programas'. Cambiar: 'manage-programas' (en las rutas).
 */
class CuestionarioController extends Controller
{
    public function __construct(private GestionCuestionarios $gestion) {}

    public function show(Programa $programa, Modulo $modulo): View
    {
        $this->validarModulo($programa, $modulo);
        $cuestionario = $modulo->cuestionario()->with('preguntas.alternativas')->first();

        $total = $cuestionario?->puntajeTotal() ?? 0;
        $exigencia = (float) ($cuestionario->exigencia_pct ?? Cuestionario::EXIGENCIA_PCT);

        return view('cuestionarios.show', [
            'programa'     => $programa,
            'modulo'       => $modulo,
            'cuestionario' => $cuestionario,
            'total'        => $total,
            'exigencia'    => $exigencia,
            'minimo'       => $total > 0 ? EscalaNota::puntajeMinimoAprobacion($total, $exigencia) : null,
            'tabla'        => $total > 0 ? EscalaNota::tabla($total, $exigencia) : [],
            'problemas'    => $cuestionario && ! $cuestionario->publicado() ? $this->gestion->problemasParaPublicar($cuestionario) : [],
        ]);
    }

    public function store(Request $request, Programa $programa, Modulo $modulo): RedirectResponse
    {
        $this->validarModulo($programa, $modulo);

        return $this->ejecutar(
            fn () => $this->gestion->crear($modulo, $request->user()),
            $programa, $modulo, 'Cuestionario creado en borrador. Agrega las preguntas y publícalo.'
        );
    }

    public function update(Request $request, Programa $programa, Modulo $modulo): RedirectResponse
    {
        $cuestionario = $this->cuestionario($programa, $modulo);
        $datos = $request->validate([
            'titulo'        => ['required', 'string', 'max:255'],
            'instrucciones' => ['nullable', 'string', 'max:2000'],
        ], [
            'titulo.required'   => 'Escribe el título del cuestionario.',
            'titulo.max'        => 'El título no puede superar los 255 caracteres.',
            'instrucciones.max' => 'Las instrucciones no pueden superar los 2.000 caracteres.',
        ]);

        return $this->ejecutar(
            fn () => $this->gestion->actualizarDatos($cuestionario, trim($datos['titulo']), filled($datos['instrucciones'] ?? null) ? trim($datos['instrucciones']) : null),
            $programa, $modulo, 'Datos del cuestionario guardados.'
        );
    }

    public function crearPregunta(Programa $programa, Modulo $modulo): View|RedirectResponse
    {
        $cuestionario = $this->cuestionario($programa, $modulo);
        if ($cuestionario->publicado()) {
            return $this->volver($programa, $modulo)->withErrors(['cuestionario' => 'El cuestionario está publicado. Despublícalo para editarlo.']);
        }

        return view('cuestionarios.pregunta', [
            'programa' => $programa, 'modulo' => $modulo, 'cuestionario' => $cuestionario,
            'pregunta' => new CuestionarioPregunta(['tipo' => CuestionarioPregunta::TIPO_ALTERNATIVA_UNICA, 'puntaje' => 1]),
            'numero'   => $cuestionario->preguntas()->count() + 1,
        ]);
    }

    public function guardarPregunta(GuardarPreguntaRequest $request, Programa $programa, Modulo $modulo): RedirectResponse
    {
        $cuestionario = $this->cuestionario($programa, $modulo);

        return $this->ejecutar(
            fn () => $this->gestion->guardarPregunta($cuestionario, null, $request->datos()),
            $programa, $modulo, 'Pregunta agregada.', conservarDatos: true
        );
    }

    public function editarPregunta(Programa $programa, Modulo $modulo, CuestionarioPregunta $pregunta): View|RedirectResponse
    {
        $cuestionario = $this->cuestionario($programa, $modulo);
        $this->validarPregunta($cuestionario, $pregunta);
        if ($cuestionario->publicado()) {
            return $this->volver($programa, $modulo)->withErrors(['cuestionario' => 'El cuestionario está publicado. Despublícalo para editarlo.']);
        }

        $pregunta->load('alternativas');

        return view('cuestionarios.pregunta', [
            'programa' => $programa, 'modulo' => $modulo, 'cuestionario' => $cuestionario,
            'pregunta' => $pregunta,
            'numero'   => $pregunta->orden,
        ]);
    }

    public function actualizarPregunta(GuardarPreguntaRequest $request, Programa $programa, Modulo $modulo, CuestionarioPregunta $pregunta): RedirectResponse
    {
        $cuestionario = $this->cuestionario($programa, $modulo);
        $this->validarPregunta($cuestionario, $pregunta);

        return $this->ejecutar(
            fn () => $this->gestion->guardarPregunta($cuestionario, $pregunta, $request->datos()),
            $programa, $modulo, 'Pregunta actualizada.', conservarDatos: true
        );
    }

    public function moverPregunta(Request $request, Programa $programa, Modulo $modulo, CuestionarioPregunta $pregunta): RedirectResponse
    {
        $cuestionario = $this->cuestionario($programa, $modulo);
        $this->validarPregunta($cuestionario, $pregunta);
        $direccion = $request->validate(['direccion' => ['required', Rule::in(['subir', 'bajar'])]])['direccion'];

        return $this->ejecutar(
            fn () => $this->gestion->moverPregunta($cuestionario, $pregunta, $direccion),
            $programa, $modulo, 'Orden de las preguntas actualizado.'
        );
    }

    public function eliminarPregunta(Programa $programa, Modulo $modulo, CuestionarioPregunta $pregunta): RedirectResponse
    {
        $cuestionario = $this->cuestionario($programa, $modulo);
        $this->validarPregunta($cuestionario, $pregunta);

        return $this->ejecutar(
            fn () => $this->gestion->eliminarPregunta($cuestionario, $pregunta),
            $programa, $modulo, 'Pregunta eliminada.'
        );
    }

    public function publicar(Programa $programa, Modulo $modulo): RedirectResponse
    {
        $cuestionario = $this->cuestionario($programa, $modulo);

        return $this->ejecutar(
            fn () => $this->gestion->publicar($cuestionario),
            $programa, $modulo, 'Cuestionario publicado. Ya no se puede editar mientras esté publicado.'
        );
    }

    public function despublicar(Programa $programa, Modulo $modulo): RedirectResponse
    {
        $cuestionario = $this->cuestionario($programa, $modulo);

        return $this->ejecutar(
            fn () => $this->gestion->despublicar($cuestionario),
            $programa, $modulo, 'Cuestionario devuelto a borrador.'
        );
    }

    public function vistaPrevia(Request $request, Programa $programa, Modulo $modulo): View
    {
        $cuestionario = $this->cuestionario($programa, $modulo);
        $cuestionario->load('preguntas.alternativas');

        return view('cuestionarios.vista-previa', [
            'programa'     => $programa,
            'modulo'       => $modulo,
            'cuestionario' => $cuestionario,
            'correctas'    => $request->boolean('correctas'),
        ]);
    }

    private function ejecutar(callable $accion, Programa $programa, Modulo $modulo, string $mensaje, bool $conservarDatos = false): RedirectResponse
    {
        try {
            $accion();
        } catch (DomainException $e) {
            $respuesta = $conservarDatos ? back()->withInput() : $this->volver($programa, $modulo);

            return $respuesta->withErrors(['cuestionario' => $e->getMessage()]);
        }

        return $this->volver($programa, $modulo)->with('status', $mensaje);
    }

    private function volver(Programa $programa, Modulo $modulo): RedirectResponse
    {
        return redirect()->route('programas.cuestionario.show', [$programa, $modulo]);
    }

    private function validarModulo(Programa $programa, Modulo $modulo): void
    {
        abort_unless((int) $modulo->programa_id === (int) $programa->id, 404);
    }

    private function cuestionario(Programa $programa, Modulo $modulo): Cuestionario
    {
        $this->validarModulo($programa, $modulo);

        return $modulo->cuestionario()->firstOrFail();
    }

    private function validarPregunta(Cuestionario $cuestionario, CuestionarioPregunta $pregunta): void
    {
        abort_unless((int) $pregunta->cuestionario_id === (int) $cuestionario->id, 404);
    }
}
