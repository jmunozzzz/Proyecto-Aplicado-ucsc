<?php

namespace App\Http\Controllers;

use App\Models\Reunion;
use App\Models\SolicitudReunion;
use App\Services\Reuniones\VinculadorPersona;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Solicitudes de reunión desde la landing (público).
 */
class SolicitudReunionController extends Controller
{
    /** Clave de sesión con el public_id de la solicitud en curso del visitante. */
    public const SESION = 'solicitud_reunion';

    /** Campo trampa: los navegadores no lo muestran; los bots suelen completarlo. */
    public const CAMPO_TRAMPA = 'sitio_web';

    /** Marca de tiempo cifrada del momento en que se mostró el formulario. */
    public const CAMPO_TIEMPO = 'formulario_ts';

    private const SEGUNDOS_MINIMOS = 3;
    private const HORAS_MAXIMAS = 12;

    public function store(Request $request, VinculadorPersona $vinculador): RedirectResponse
    {
        $validador = Validator::make($request->all(), [
            'nombre'  => ['required', 'string', 'max:255'],
            'email'   => ['required', 'string', 'email', 'max:255'],
            'empresa' => ['required', 'string', 'max:255'],
            'cargo'   => ['required', 'string', 'max:255'],
            'tamano'  => ['required', Rule::in(array_keys(SolicitudReunion::TAMANOS))],
            'mensaje' => ['required', 'string', 'min:20', 'max:2000'],
        ], [
            'nombre.required'  => 'El nombre es obligatorio.',
            'email.required'   => 'El correo electrónico es obligatorio.',
            'email.email'      => 'Ingresa un correo electrónico válido.',
            'empresa.required' => 'El nombre de tu empresa es obligatorio.',
            'cargo.required'   => 'Tu cargo es obligatorio.',
            'tamano.required'  => 'Selecciona el tamaño de tu organización.',
            'tamano.in'        => 'Selecciona una de las opciones de tamaño.',
            'mensaje.required' => 'Cuéntanos tu principal desafío.',
            'mensaje.min'      => 'El desafío debe tener al menos 20 caracteres.',
            'mensaje.max'      => 'El desafío puede tener hasta 2000 caracteres.',
        ]);

        // Con errores se vuelve a la sección del formulario (no al inicio de la landing)
        if ($validador->fails()) {
            return redirect()->to(route('home') . '#contacto')->withErrors($validador)->withInput();
        }
        $datos = $validador->validated();

        if (! $this->pareceHumano($request)) {
            Log::notice('Solicitud de reunión descartada por la protección contra envíos automatizados');

            return back()->withInput()->withErrors([
                'formulario' => 'No pudimos procesar el envío. Recarga la página y vuelve a intentarlo.',
            ])->withFragment('contacto');
        }

        $solicitud = DB::transaction(function () use ($datos, $vinculador) {
            $solicitud = new SolicitudReunion([
                'origen'              => 'landing',
                'estado'              => SolicitudReunion::ESTADO_RECIBIDA,
                'nombre_completo'     => trim($datos['nombre']),
                'email'               => $datos['email'],
                'empresa'             => trim($datos['empresa']),
                'cargo'               => trim($datos['cargo']),
                'tamano_organizacion' => $datos['tamano'],
                'desafio'             => trim($datos['mensaje']),
                'solicitado_en'       => now(),
                'actualizado_en'      => now(),
            ]);
            $vinculador->vincular($solicitud);
            $solicitud->save();

            return $solicitud;
        });

        $request->session()->put(self::SESION, $solicitud->public_id);
        Log::info('Solicitud de reunión recibida', ['solicitud_id' => $solicitud->id, 'vinculacion' => $solicitud->vinculacion_persona]);

        return redirect()->route('home')->withFragment('agendar');
    }

    /**
     * Estado de la solicitud del visitante (solo la de su sesión): lo usa la landing para mostrar
     * la confirmación cuando llega el webhook verificado. No expone datos personales.
     */
    public function estado(Request $request, string $publicId): JsonResponse
    {
        if (! hash_equals((string) $request->session()->get(self::SESION, ''), $publicId)) {
            return response()->json(['error' => 'No encontrada.'], 404);
        }

        $solicitud = SolicitudReunion::query()->with('reuniones')->where('public_id', $publicId)->first();
        if ($solicitud === null) {
            return response()->json(['error' => 'No encontrada.'], 404);
        }

        $reunion = $solicitud->reunionActual();
        $confirmada = $reunion?->estado === Reunion::ESTADO_CONFIRMADA;

        return response()->json([
            'estado'   => $solicitud->estado,
            'etiqueta' => $solicitud->estadoLabel(),
            'reunion'  => $confirmada ? [
                'inicio' => $reunion->enZona('inicio')->locale('es')->isoFormat('dddd D [de] MMMM, HH:mm'),
                'zona'   => config('services.calendly.timezone'),
            ] : null,
        ]);
    }

    /** Campo trampa vacío y tiempo de llenado razonable (marca cifrada al mostrar el formulario). */
    private function pareceHumano(Request $request): bool
    {
        if (trim((string) $request->input(self::CAMPO_TRAMPA, '')) !== '') {
            return false;
        }

        try {
            $mostrado = (int) Crypt::decryptString((string) $request->input(self::CAMPO_TIEMPO, ''));
        } catch (DecryptException) {
            return false;
        }

        $transcurrido = time() - $mostrado;

        return $transcurrido >= self::SEGUNDOS_MINIMOS && $transcurrido <= self::HORAS_MAXIMAS * 3600;
    }
}
