<?php

namespace App\Http\Controllers;

use App\Models\Cuestionario;
use App\Models\CuestionarioIntento;
use App\Services\Cuestionarios\GestionIntentos;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

/**
 * Página pública donde el trabajador responde el cuestionario de un módulo con su enlace personal
 * (/evaluacion/{token}), y recuadro para la lección de Systeme.io donde pide que se le reenvíe.
 * Sin cuenta: el token identifica el intento. Las páginas con token no se indexan, no se guardan en
 * caché, no envían Referer y no se pueden incrustar; el recuadro de la lección sí se puede incrustar.
 */
class EvaluacionController extends Controller
{
    public function __construct(private GestionIntentos $intentos) {}

    public function show(string $token): Response
    {
        $intento = $this->intento($token);
        if ($intento === null) {
            return $this->aviso('Enlace no válido', 'Este enlace no existe o fue reemplazado por uno más reciente. Revisa el último correo que te enviamos.', status: 404);
        }

        $cuestionario = $intento->cuestionario;
        if ($intento->respondido()) {
            return $this->pagina('evaluacion.resultado', $intento);
        }
        if ($intento->vencido()) {
            return $this->aviso('Tu enlace venció', 'El plazo para responder terminó. Puedes pedir un enlace nuevo: te llegará a tu correo.', $intento, renovar: true);
        }
        if (! $cuestionario->publicado()) {
            return $this->aviso('Evaluación no disponible', 'Esta evaluación no está disponible por ahora. Vuelve a intentarlo más tarde.', $intento);
        }

        $preguntas = $cuestionario->preguntas()->get(['id']);

        return $this->pagina('evaluacion.inicio', $intento, [
            'totalPreguntas' => $preguntas->count(),
            'respondidas'    => $intento->respuestas()->count(),
            'siguiente'      => $this->primeraSinResponder($intento, $preguntas),
        ]);
    }

    public function comenzar(string $token): RedirectResponse
    {
        $intento = $this->intentoAbierto($token);
        $this->intentos->iniciar($intento);

        return redirect()->route('evaluacion.pregunta', ['token' => $token, 'numero' => $this->primeraSinResponder($intento, $intento->cuestionario->preguntas()->get(['id']))]);
    }

    public function pregunta(string $token, int $numero): Response
    {
        $intento = $this->intentoAbierto($token);
        $preguntas = $intento->cuestionario->preguntas()->with('alternativas')->get();
        $pregunta = $preguntas->get($numero - 1) ?? abort(404);

        return $this->pagina('evaluacion.pregunta', $intento, [
            'pregunta'       => $pregunta,
            'numero'         => $numero,
            'totalPreguntas' => $preguntas->count(),
            'elegida'        => $intento->respuestas()->where('pregunta_id', $pregunta->id)->value('alternativa_id'),
            'respondidas'    => $intento->respuestas()->count(),
        ]);
    }

    public function responder(Request $request, string $token, int $numero): RedirectResponse
    {
        $intento = $this->intentoAbierto($token);
        $preguntas = $intento->cuestionario->preguntas()->get(['id', 'cuestionario_id']);
        $pregunta = $preguntas->get($numero - 1) ?? abort(404);
        $anterior = $request->input('accion') === 'anterior';

        if ($request->filled('alternativa')) {
            try {
                $this->intentos->responder($intento, $pregunta, (int) $request->input('alternativa'));
            } catch (DomainException $e) {
                return back()->withErrors(['alternativa' => $e->getMessage()]);
            }
        } elseif (! $anterior) {
            return back()->withErrors(['alternativa' => 'Elige una alternativa para continuar.']);
        }

        if ($anterior) {
            return redirect()->route('evaluacion.pregunta', ['token' => $token, 'numero' => max(1, $numero - 1)]);
        }

        return $numero < $preguntas->count()
            ? redirect()->route('evaluacion.pregunta', ['token' => $token, 'numero' => $numero + 1])
            : redirect()->route('evaluacion.confirmar', ['token' => $token]);
    }

    public function confirmar(string $token): Response
    {
        $intento = $this->intentoAbierto($token);
        $preguntas = $intento->cuestionario->preguntas()->get(['id', 'enunciado']);
        $respondidas = $intento->respuestas()->pluck('pregunta_id')->map(fn ($id) => (int) $id)->all();

        return $this->pagina('evaluacion.confirmar', $intento, [
            'preguntas'   => $preguntas,
            'respondidas' => $respondidas,
            'faltan'      => $preguntas->reject(fn ($p) => in_array((int) $p->id, $respondidas, true))->count(),
        ]);
    }

    public function enviar(string $token): RedirectResponse
    {
        $intento = $this->intentoAbierto($token);

        try {
            $this->intentos->enviar($intento);
        } catch (DomainException $e) {
            return redirect()->route('evaluacion.confirmar', ['token' => $token])->withErrors(['enviar' => $e->getMessage()]);
        }

        return redirect()->route('evaluacion.show', ['token' => $token]);
    }

    /** Enlace vencido: se envía uno nuevo al correo registrado de la persona. */
    public function renovar(string $token): Response|RedirectResponse
    {
        $intento = $this->intento($token);
        if ($intento === null || ! $intento->vencido()) {
            return redirect()->route('evaluacion.show', ['token' => $token]);
        }

        try {
            $this->intentos->enviarEnlace($intento->cuestionario, $intento->persona, respetarEspera: true);
        } catch (DomainException $e) {
            return $this->aviso('No pudimos enviar un enlace nuevo', $e->getMessage(), $intento);
        }

        return $this->aviso('Te enviamos un enlace nuevo', 'Revisa tu correo: el enlace anterior ya no sirve.', $intento);
    }

    // ── Recuadro para la lección de Systeme.io (se puede incrustar con un bloque HTML) ──

    public function acceso(Cuestionario $cuestionario): Response
    {
        return $this->vistaAcceso($cuestionario);
    }

    public function solicitarAcceso(Request $request, Cuestionario $cuestionario): Response
    {
        $validador = Validator::make($request->only('email'), ['email' => ['required', 'email', 'max:255']], [
            'email.required' => 'Escribe tu correo.',
            'email.email'    => 'Escribe un correo válido (por ejemplo, nombre@empresa.cl).',
        ]);
        if ($validador->fails()) {
            return $this->vistaAcceso($cuestionario, ['error' => $validador->errors()->first('email'), 'email' => (string) $request->input('email')], 422);
        }

        $this->intentos->solicitarDesdeLeccion($cuestionario, (string) $request->input('email'));

        return $this->vistaAcceso($cuestionario, ['enviado' => true]);
    }

    // ── Apoyo ──

    private function intento(string $token): ?CuestionarioIntento
    {
        return $this->intentos->porToken($token)?->load(['cuestionario.modulo.programa', 'persona']);
    }

    /** Intento disponible para responder; si no, vuelve a la página principal del enlace. */
    private function intentoAbierto(string $token): CuestionarioIntento
    {
        $intento = $this->intento($token);
        if ($intento === null || ! $this->intentos->abierto($intento)) {
            abort(redirect()->route('evaluacion.show', ['token' => $token]));
        }

        return $intento;
    }

    private function primeraSinResponder(CuestionarioIntento $intento, Collection $preguntas): int
    {
        $respondidas = $intento->respuestas()->pluck('pregunta_id')->map(fn ($id) => (int) $id)->all();
        foreach ($preguntas->values() as $i => $p) {
            if (! in_array((int) $p->id, $respondidas, true)) {
                return $i + 1;
            }
        }

        return max(1, $preguntas->count());
    }

    private function pagina(string $vista, CuestionarioIntento $intento, array $datos = [], int $status = 200): Response
    {
        return $this->protegida(response()->view($vista, ['intento' => $intento, 'cuestionario' => $intento->cuestionario] + $datos, $status));
    }

    private function aviso(string $titulo, string $mensaje, ?CuestionarioIntento $intento = null, bool $renovar = false, int $status = 200): Response
    {
        return $this->protegida(response()->view('evaluacion.aviso', [
            'titulo'       => $titulo,
            'mensaje'      => $mensaje,
            'intento'      => $intento,
            'cuestionario' => $intento?->cuestionario,
            'renovar'      => $renovar,
        ], $status));
    }

    private function protegida(Response $respuesta): Response
    {
        return $respuesta->withHeaders([
            'Cache-Control'   => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag'    => 'noindex, nofollow',
            'X-Frame-Options' => 'DENY',
        ]);
    }

    private function vistaAcceso(Cuestionario $cuestionario, array $datos = [], int $status = 200): Response
    {
        $cuestionario->load('modulo.programa');

        return response()->view('evaluacion.acceso', ['cuestionario' => $cuestionario] + $datos, $status)->withHeaders([
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag'  => 'noindex, nofollow',
        ]);
    }
}
