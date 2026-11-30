<?php

namespace App\Http\Controllers;

use App\Http\Requests\Cuestionarios\GuardarPreguntaRequest;
use App\Models\Cuestionario;
use App\Models\CuestionarioIntento;
use App\Models\CuestionarioPregunta;
use App\Models\Modulo;
use App\Models\Persona;
use App\Models\Programa;
use App\Services\Cuestionarios\EscalaNota;
use App\Services\Cuestionarios\GestionCuestionarios;
use App\Services\Cuestionarios\GestionIntentos;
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
    public function __construct(
        private GestionCuestionarios $gestion,
        private GestionIntentos $intentos,
    ) {}

    public function show(Programa $programa, Modulo $modulo): View
    {
        $this->validarModulo($programa, $modulo);
        $cuestionario = $modulo->cuestionario()->with('preguntas.alternativas')->first();
        $intentos = $cuestionario
            ? $cuestionario->intentos()->with('persona:id,nombres,apellidos,email')->orderByDesc('actualizado_en')->get()
            : collect();
        // Solo el último intento de cada persona admite «Reenviar» o «Habilitar otro intento»
        $ultimos = $intentos->groupBy('persona_id')->map(fn ($g) => $g->sortByDesc('numero')->first()->id)->values()->all();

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
            'intentos'     => $intentos,
            'ultimos'      => $ultimos,
            'iniciados'    => $intentos->contains(fn ($i) => $i->iniciado_en !== null),
            'sinEnlace'    => $cuestionario?->publicado() ? $this->intentos->completaronSinEnlace($cuestionario)->count() : 0,
        ]);
    }

    /** Envía la evaluación a quienes completaron el módulo antes de que se publicara el cuestionario. */
    public function enviarACompletaron(Programa $programa, Modulo $modulo): RedirectResponse
    {
        $cuestionario = $this->cuestionario($programa, $modulo);

        try {
            ['enviados' => $enviados, 'pendientes' => $pendientes] = $this->intentos->enviarAQuienesCompletaron($cuestionario);
        } catch (DomainException $e) {
            return $this->volver($programa, $modulo)->withErrors(['cuestionario' => $e->getMessage()]);
        }

        $mensaje = $enviados === 1 ? 'Se envió la evaluación a 1 persona.' : "Se envió la evaluación a {$enviados} personas.";
        if ($pendientes > 0) {
            $mensaje .= " Quedan {$pendientes} por enviar: vuelve a apretar el botón.";
        }

        return $this->volver($programa, $modulo)->with('status', $mensaje);
    }

    /** Envía (o reenvía) el enlace personal a un participante identificado por su correo. */
    public function enviarEnlace(Request $request, Programa $programa, Modulo $modulo): RedirectResponse
    {
        $cuestionario = $this->cuestionario($programa, $modulo);
        $email = mb_strtolower(trim((string) $request->validate(
            ['email' => ['required', 'email', 'max:255']],
            ['email.required' => 'Escribe el correo del participante.', 'email.email' => 'Escribe un correo válido.']
        )['email']));

        $personas = Persona::query()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->limit(2)->get();
        if ($personas->count() !== 1) {
            return $this->volver($programa, $modulo)->withInput()->withErrors(['email' => $personas->isEmpty()
                ? 'No hay ninguna persona registrada con ese correo.'
                : 'Hay más de una persona con ese correo: revisa el directorio de Personas.']);
        }

        return $this->enviarYVolver(fn () => $this->intentos->enviarEnlace($cuestionario, $personas->first()), $programa, $modulo, $email);
    }

    public function reenviarEnlace(Programa $programa, Modulo $modulo, CuestionarioIntento $intento): RedirectResponse
    {
        $cuestionario = $this->cuestionario($programa, $modulo);
        abort_unless((int) $intento->cuestionario_id === (int) $cuestionario->id, 404);

        return $this->enviarYVolver(fn () => $this->intentos->enviarEnlace($cuestionario, $intento->persona), $programa, $modulo, $intento->persona->email);
    }

    public function habilitarIntento(Request $request, Programa $programa, Modulo $modulo, CuestionarioIntento $intento): RedirectResponse
    {
        $cuestionario = $this->cuestionario($programa, $modulo);
        abort_unless((int) $intento->cuestionario_id === (int) $cuestionario->id, 404);

        return $this->enviarYVolver(
            fn () => $this->intentos->habilitarOtroIntento($cuestionario, $intento->persona, $request->user()),
            $programa, $modulo, $intento->persona->email, 'Se habilitó otro intento y se envió el enlace a '
        );
    }

    /** @param  callable(): array{intento: CuestionarioIntento, enlace: string}  $accion */
    private function enviarYVolver(callable $accion, Programa $programa, Modulo $modulo, ?string $email, string $prefijo = 'Enlace enviado a '): RedirectResponse
    {
        try {
            $resultado = $accion();
        } catch (DomainException $e) {
            return $this->volver($programa, $modulo)->withErrors(['cuestionario' => $e->getMessage()]);
        }

        $respuesta = $this->volver($programa, $modulo)
            ->with('status', $prefijo . $email . '. Vence en ' . GestionIntentos::DIAS_VIGENCIA . ' días.');

        // Sin envío real de correos (MAIL_MAILER=log/array), el administrador puede copiar el enlace
        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            $respuesta->with('enlace_evaluacion', $resultado['enlace']);
        }

        return $respuesta;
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
