<?php

namespace App\Http\Controllers;

use App\Models\SolicitudDatos;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Privacidad\GestionPrivacidad;
use App\Services\Privacidad\PaqueteDatosPersonales;
use App\Support\Rut;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\View\View;

/**
 * Acciones sobre los datos del titular de una solicitud abierta (Ley 21.719):
 * exportar el paquete de datos (acceso / portabilidad), rectificar, bloquear o desbloquear el
 * tratamiento y anonimizar (supresión). Exportar, rectificar y anonimizar exigen la identidad
 * verificada. Todo queda en `auditoria_acceso`.
 */
class SolicitudDatosAccionController extends Controller
{
    public function __construct(private GestionPrivacidad $gestion) {}

    public function exportar(SolicitudDatos $solicitud, PaqueteDatosPersonales $paquete, RegistroAuditoria $auditoria): Response|RedirectResponse
    {
        if ($error = $this->exigir($solicitud, ['acceso', 'portabilidad'], identidad: true)) {
            return $error;
        }

        $persona = $solicitud->persona;
        $auditoria->registrar('exportacion', 'persona.paquete_datos', $persona->id);
        Log::info('Paquete de datos personales exportado', ['persona_id' => $persona->id, 'solicitud_id' => $solicitud->id]);

        $json = json_encode($paquete->armar($persona), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $archivo = 'datos-personales-' . $persona->id . '-' . now()->format('Y-m-d') . '.json';

        return response($json, 200, [
            'Content-Type'        => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $archivo . '"',
            'Cache-Control'       => 'no-store',
        ]);
    }

    public function rectificarForm(SolicitudDatos $solicitud): View|RedirectResponse
    {
        if ($error = $this->exigir($solicitud, ['rectificacion'], identidad: true)) {
            return $error;
        }

        return view('privacidad.solicitudes.rectificar', ['solicitud' => $solicitud, 'persona' => $solicitud->persona]);
    }

    public function rectificar(Request $request, SolicitudDatos $solicitud): RedirectResponse
    {
        if ($error = $this->exigir($solicitud, ['rectificacion'], identidad: true)) {
            return $error;
        }
        $persona = $solicitud->persona;

        $request->merge([
            'email'            => mb_strtolower(trim((string) $request->input('email'))),
            'numero_documento' => $request->input('tipo_documento') === 'rut' ? Rut::normalizar($request->input('numero_documento')) : trim((string) $request->input('numero_documento')),
            'pais_documento'   => strtoupper(trim((string) $request->input('pais_documento'))),
            'pais'             => strtoupper(trim((string) $request->input('pais'))),
        ]);

        $validador = validator($request->all(), [
            'nombres'           => ['required', 'string', 'max:255'],
            'apellidos'         => ['required', 'string', 'max:255'],
            'email'             => ['required', 'email', 'max:255', Rule::unique('persona', 'email')->ignore($persona->id)],
            'telefono'          => ['nullable', 'string', 'max:50', 'regex:/^[0-9+()\s.-]{6,}$/'],
            'tipo_documento'    => ['nullable', Rule::in(['rut', 'pasaporte', 'otro'])],
            'numero_documento'  => ['nullable', 'required_with:tipo_documento', 'string', 'max:50'],
            'pais_documento'    => ['nullable', 'required_with:tipo_documento', 'regex:/^[A-Z]{2}$/'],
            'pais'              => ['nullable', 'regex:/^[A-Z]{2}$/'],
            'region'            => ['nullable', 'string', 'max:255'],
            'ciudad'            => ['nullable', 'string', 'max:255'],
            'fecha_nacimiento'  => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'nivel_educacional' => ['nullable', 'string', 'max:255'],
            'linkedin'          => ['nullable', 'url', 'max:2048'],
        ], [
            'email.unique'                   => 'Otra persona ya tiene ese correo.',
            'telefono.regex'                 => 'Ingresa un teléfono válido, por ejemplo +56 9 1234 5678.',
            'pais_documento.regex'           => 'Usa el código de país de 2 letras (CL, PE…).',
            'pais.regex'                     => 'Usa el código de país de 2 letras (CL, PE…).',
            'numero_documento.required_with' => 'Indica el número del documento.',
            'pais_documento.required_with'   => 'Indica el país del documento.',
            'linkedin.url'                   => 'Ingresa la dirección completa del perfil (https://…).',
        ]);

        $validador->after(function (Validator $v) use ($request) {
            if ($request->input('tipo_documento') === 'rut' && ! $v->errors()->has('numero_documento')) {
                if ($request->input('pais_documento') !== 'CL') {
                    $v->errors()->add('pais_documento', 'Un RUT corresponde a Chile (CL).');
                }
                if (! Rut::esValido((string) $request->input('numero_documento'))) {
                    $v->errors()->add('numero_documento', 'El RUT no es válido (revisa el dígito verificador).');
                }
            }
        });

        $datos = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $validador->validate());

        try {
            $cambios = $this->gestion->rectificar($persona, $datos, $solicitud, $request->user());
        } catch (DomainException $e) {
            return $this->volver($solicitud)->withErrors(['accion' => $e->getMessage()]);
        }

        if ($cambios === []) {
            return $this->volver($solicitud, 'No hubo cambios en los datos.');
        }
        $this->enProceso($solicitud);

        $sincroniza = $persona->id_systeme_contacto ? ' Los cambios se enviarán a Systeme.io por la cola.' : '';

        return $this->volver($solicitud, 'Datos rectificados: ' . implode(', ', $cambios) . '.' . $sincroniza);
    }

    public function bloquear(Request $request, SolicitudDatos $solicitud): RedirectResponse
    {
        if ($error = $this->exigir($solicitud)) {
            return $error;
        }

        try {
            $this->gestion->bloquear($solicitud->persona, $solicitud, $request->user());
        } catch (DomainException $e) {
            return $this->volver($solicitud)->withErrors(['accion' => $e->getMessage()]);
        }
        $this->enProceso($solicitud);

        return $this->volver($solicitud, 'Tratamiento bloqueado: sus datos no se enviarán a Systeme.io mientras dure el bloqueo.');
    }

    public function desbloquear(Request $request, SolicitudDatos $solicitud): RedirectResponse
    {
        if ($error = $this->exigir($solicitud)) {
            return $error;
        }

        $liberadas = $this->gestion->desbloquear($solicitud->persona, $solicitud, $request->user());

        return $this->volver($solicitud, 'Bloqueo levantado.' . ($liberadas > 0 ? " Se liberaron {$liberadas} operaciones pendientes hacia Systeme.io." : ''));
    }

    public function anonimizar(Request $request, SolicitudDatos $solicitud): RedirectResponse
    {
        if ($error = $this->exigir($solicitud, ['eliminacion'], identidad: true)) {
            return $error;
        }

        $palabra = (string) config('privacidad.anonimizacion.palabra_confirmacion', 'ANONIMIZAR');
        $request->validateWithBag('anonimizar', [
            'confirmo_irreversible' => ['accepted'],
            'confirmacion'          => ['required', 'string', Rule::in([$palabra])],
        ], [
            'confirmo_irreversible.accepted' => 'Marca la casilla para confirmar que entiendes que no se puede deshacer.',
            'confirmacion.required'          => "Escribe {$palabra} para confirmar.",
            'confirmacion.in'                => "Escribe exactamente {$palabra} (en mayúsculas).",
        ]);

        try {
            $resultado = $this->gestion->anonimizar($solicitud->persona, $solicitud, $request->user());
        } catch (DomainException $e) {
            return $this->volver($solicitud)->withErrors(['accion' => $e->getMessage()]);
        }
        $this->enProceso($solicitud);

        return $this->volver($solicitud, 'Datos anonimizados.' . ($resultado['operacion_id']
            ? ' La eliminación del contacto en Systeme.io quedó en la cola.'
            : ' La persona no tenía contacto en Systeme.io.')
            . (($resultado['evaluaciones_ec'] ?? 0) > 0
                ? " Se borraron {$resultado['evaluaciones_ec']} resultados de Evolución Consciente; pídele a Jorge que también los borre de la planilla de Google y de Drive (App NM no escribe allá)."
                : '')
            . ' Ahora registra la respuesta al titular.');
    }

    // ── Ayudantes ──

    /** Solicitud abierta, del tipo indicado y, si se pide, con la identidad verificada. */
    private function exigir(SolicitudDatos $solicitud, array $tipos = [], bool $identidad = false): ?RedirectResponse
    {
        if (! $solicitud->estaAbierta()) {
            return $this->volver($solicitud)->withErrors(['accion' => 'La solicitud ya está cerrada.']);
        }
        if ($tipos !== [] && ! in_array($solicitud->tipo, $tipos, true)) {
            return $this->volver($solicitud)->withErrors(['accion' => 'Esta acción no corresponde a una solicitud de ' . mb_strtolower($solicitud->tipoLabel()) . '.']);
        }
        if ($identidad && ! $solicitud->identidadVerificada()) {
            return $this->volver($solicitud)->withErrors(['accion' => 'Primero verifica la identidad del titular.']);
        }
        if ($solicitud->persona->estaAnonimizada()) {
            return $this->volver($solicitud)->withErrors(['accion' => 'La persona ya fue anonimizada.']);
        }

        return null;
    }

    private function enProceso(SolicitudDatos $solicitud): void
    {
        if ($solicitud->estado === SolicitudDatos::ESTADO_PENDIENTE) {
            $solicitud->update(['estado' => SolicitudDatos::ESTADO_EN_PROCESO]);
        }
    }

    private function volver(SolicitudDatos $solicitud, ?string $mensaje = null): RedirectResponse
    {
        $r = redirect()->route('privacidad.solicitudes.show', $solicitud);

        return $mensaje ? $r->with('status', $mensaje) : $r;
    }
}
