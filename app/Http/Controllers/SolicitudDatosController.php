<?php

namespace App\Http\Controllers;

use App\Models\Persona;
use App\Models\SolicitudDatos;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Privacidad\TextosLegales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Bandeja de solicitudes de derechos de los titulares (Ley 21.719): registro, plazo legal,
 * asignación de responsable, verificación de identidad, prórroga única y respuesta.
 * Las acciones sobre los datos (exportar, rectificar, bloquear, anonimizar) están en
 * SolicitudDatosAccionController. Todo queda en `auditoria_acceso`.
 */
class SolicitudDatosController extends Controller
{
    public function __construct(private RegistroAuditoria $auditoria) {}

    public function index(Request $request, TextosLegales $textos): View
    {
        $query = SolicitudDatos::query()->with(['persona', 'responsable.persona']);

        $estado = (string) $request->input('estado', 'abiertas');
        if ($estado === 'abiertas') {
            $query->abiertas();
        } elseif (array_key_exists($estado, SolicitudDatos::ESTADOS)) {
            $query->where('estado', $estado);
        }

        match ((string) $request->input('plazo')) {
            'vencida'    => $query->vencidas(),
            'por_vencer' => $query->porVencer(),
            default      => null,
        };

        if (array_key_exists($tipo = (string) $request->input('tipo'), (array) config('privacidad.tipos_solicitud'))) {
            $query->where('tipo', $tipo);
        }

        if ($busqueda = trim((string) $request->input('q'))) {
            $query->whereHas('persona', fn ($q) => $this->buscarPersona($q, $busqueda));
        }

        // Abiertas: primero las que vencen antes; cerradas: las más recientes
        $query->orderByRaw("CASE WHEN estado IN ('pendiente','en_proceso') THEN 0 ELSE 1 END")
            ->orderBy('vence_en')->orderByDesc('fecha')->orderByDesc('id');

        $solicitudes = $query->paginate(20)->withQueryString();

        $totales = [
            'abiertas'       => SolicitudDatos::query()->abiertas()->count(),
            'vencidas'       => SolicitudDatos::query()->vencidas()->count(),
            'por_vencer'     => SolicitudDatos::query()->porVencer()->count(),
            'sin_responsable' => SolicitudDatos::query()->abiertas()->whereNull('responsable_id')->count(),
        ];

        return view('privacidad.solicitudes.index', [
            'solicitudes'  => $solicitudes,
            'totales'      => $totales,
            'hayBorradores' => $textos->hayBorradores(),
        ]);
    }

    public function create(Request $request): View
    {
        $busqueda = trim((string) $request->input('q'));
        $resultados = collect();
        if (mb_strlen($busqueda) >= 2) {
            $resultados = $this->buscarPersona(Persona::query()->whereNull('anonimizada_en'), $busqueda)
                ->orderBy('apellidos')->orderBy('nombres')->limit(20)->get();
        }

        $persona = $request->filled('persona')
            ? Persona::query()->whereNull('anonimizada_en')->find((int) $request->input('persona'))
            : null;

        return view('privacidad.solicitudes.create', compact('busqueda', 'resultados', 'persona'));
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'persona_id' => ['required', 'integer', Rule::exists('persona', 'id')->whereNull('anonimizada_en')],
            'tipo'       => ['required', Rule::in(array_keys((array) config('privacidad.tipos_solicitud')))],
            'canal'      => ['required', Rule::in(array_keys((array) config('privacidad.canales')))],
            // Hora de Chile: no puede ser futura (se compara ya convertida, abajo)
            'fecha'      => ['required', 'date', function ($atributo, $valor, $fallar) {
                if (Carbon::parse($valor, 'America/Santiago')->isAfter(now()->addMinute())) {
                    $fallar('La fecha de recepción no puede ser futura.');
                }
            }],
            'detalle'    => ['required', 'string', 'max:5000'],
        ], [
            'persona_id.exists'     => 'La persona no existe o ya fue anonimizada.',
            'tipo.in'               => 'Selecciona el derecho que se ejerce.',
            'canal.in'              => 'Selecciona por dónde llegó la solicitud.',
            'fecha.required'        => 'Indica la fecha de recepción: el plazo legal corre desde ese momento.',
            'detalle.required'      => 'Describe lo que pide el titular.',
        ]);

        $recepcion = Carbon::parse($datos['fecha'], 'America/Santiago')->setTimezone(config('app.timezone'));

        $solicitud = SolicitudDatos::query()->create([
            'persona_id' => (int) $datos['persona_id'],
            'tipo'       => $datos['tipo'],
            'canal'      => $datos['canal'],
            'fecha'      => $recepcion,
            'vence_en'   => SolicitudDatos::calcularVencimiento($recepcion),
            'detalle'    => trim($datos['detalle']),
            'estado'     => SolicitudDatos::ESTADO_PENDIENTE,
        ]);

        $this->auditoria->registrar('creacion', 'solicitud_datos', $solicitud->id);
        Log::info('Solicitud de derechos registrada', ['solicitud_id' => $solicitud->id, 'tipo' => $solicitud->tipo]);

        return redirect()->route('privacidad.solicitudes.show', $solicitud)->with('status', 'Solicitud registrada. Vence el ' . $solicitud->vence_en->timezone('America/Santiago')->format('d/m/Y') . '.');
    }

    public function show(SolicitudDatos $solicitud): View
    {
        $solicitud->load(['persona', 'responsable.persona', 'verificador.persona']);
        $this->auditoria->registrar('consulta', 'solicitud_datos', $solicitud->id);

        $persona = $solicitud->persona;
        $operaciones = \App\Models\OperacionSysteme::query()
            ->where('persona_id', $persona->id)->latest('id')->limit(5)->get();

        return view('privacidad.solicitudes.show', [
            'solicitud'     => $solicitud,
            'persona'       => $persona,
            'responsables'  => $this->administradores(),
            'operaciones'   => $operaciones,
            'otras'         => SolicitudDatos::query()->where('persona_id', $persona->id)->whereKeyNot($solicitud->id)->orderByDesc('fecha')->get(),
        ]);
    }

    public function asignar(Request $request, SolicitudDatos $solicitud): RedirectResponse
    {
        $this->exigirAbierta($solicitud);
        $ids = $this->administradores()->pluck('id')->all();
        $datos = $request->validate(['responsable_id' => ['required', 'integer', Rule::in($ids)]],
            ['responsable_id.in' => 'El responsable debe ser un administrador activo.']);

        $solicitud->fill([
            'responsable_id' => (int) $datos['responsable_id'],
            'estado'         => SolicitudDatos::ESTADO_EN_PROCESO,
        ])->save();

        $this->auditoria->registrar('modificacion', 'solicitud_datos.responsable', $solicitud->id);

        return $this->volver($solicitud, 'Responsable asignado.');
    }

    public function identidad(Request $request, SolicitudDatos $solicitud): RedirectResponse
    {
        $this->exigirAbierta($solicitud);
        $datos = $request->validate(['identidad_metodo' => ['required', 'string', 'min:5', 'max:255']],
            ['identidad_metodo.required' => 'Indica cómo verificaste la identidad del titular.']);

        $verificador = $request->user()->usuarioDominio();
        abort_if($verificador === null, 403);

        $solicitud->fill([
            'identidad_verificada_en'  => now(),
            'identidad_verificada_por' => $verificador->id,
            'identidad_metodo'         => trim($datos['identidad_metodo']),
            'estado'                   => SolicitudDatos::ESTADO_EN_PROCESO,
        ])->save();

        $this->auditoria->registrar('modificacion', 'solicitud_datos.identidad', $solicitud->id);

        return $this->volver($solicitud, 'Identidad del titular verificada.');
    }

    public function prorroga(Request $request, SolicitudDatos $solicitud): RedirectResponse
    {
        $this->exigirAbierta($solicitud);
        if ($solicitud->fueProrrogada()) {
            return $this->volver($solicitud)->withErrors(['motivo_prorroga' => 'El plazo ya se prorrogó una vez: la ley permite una sola prórroga.']);
        }
        if ($solicitud->vence_en === null || $solicitud->vence_en->isPast()) {
            return $this->volver($solicitud)->withErrors(['motivo_prorroga' => 'La prórroga debe decidirse antes del vencimiento del plazo.']);
        }

        $datos = $request->validate(['motivo_prorroga' => ['required', 'string', 'min:15', 'max:2000']], [
            'motivo_prorroga.required' => 'Justifica la prórroga: se debe informar al titular.',
            'motivo_prorroga.min'      => 'Describe el motivo con un poco más de detalle.',
        ]);

        $solicitud->fill([
            'prorrogada_en'   => now(),
            'motivo_prorroga' => trim($datos['motivo_prorroga']),
            'vence_en'        => $solicitud->vence_en->copy()->addDays((int) config('privacidad.plazos.prorroga_dias', 30)),
        ])->save();

        $this->auditoria->registrar('modificacion', 'solicitud_datos.prorroga', $solicitud->id);

        return $this->volver($solicitud, 'Plazo prorrogado hasta el ' . $solicitud->vence_en->timezone('America/Santiago')->format('d/m/Y') . '. Informa al titular el motivo.');
    }

    public function responder(Request $request, SolicitudDatos $solicitud): RedirectResponse
    {
        $this->exigirAbierta($solicitud);
        $datos = $request->validate([
            'resultado' => ['required', Rule::in([SolicitudDatos::ESTADO_RESPONDIDA, SolicitudDatos::ESTADO_RECHAZADA])],
            'respuesta' => ['required', 'string', 'min:10', 'max:10000'],
        ], [
            'resultado.in'       => 'Indica si la solicitud se acoge o se rechaza.',
            'respuesta.required' => 'Escribe la respuesta que se envió al titular (o los fundamentos del rechazo).',
        ]);

        if ($datos['resultado'] === SolicitudDatos::ESTADO_RESPONDIDA) {
            if (! $solicitud->identidadVerificada() && $solicitud->tipo !== 'otra') {
                return $this->volver($solicitud)->withErrors(['respuesta' => 'Verifica la identidad del titular antes de acoger la solicitud.']);
            }
            if ($solicitud->tipo === 'eliminacion' && ! $solicitud->persona->estaAnonimizada()) {
                return $this->volver($solicitud)->withErrors(['respuesta' => 'Para acoger una supresión primero anonimiza los datos (o recházala indicando el fundamento legal para conservarlos).']);
            }
        }

        $solicitud->fill([
            'estado'        => $datos['resultado'],
            'respuesta'     => trim($datos['respuesta']),
            'respondida_en' => now(),
        ])->save();

        $this->auditoria->registrar('modificacion', 'solicitud_datos.respuesta', $solicitud->id);
        Log::info('Solicitud de derechos cerrada', ['solicitud_id' => $solicitud->id, 'estado' => $solicitud->estado]);

        return $this->volver($solicitud, $solicitud->estado === SolicitudDatos::ESTADO_RESPONDIDA ? 'Solicitud respondida y cerrada.' : 'Solicitud rechazada y cerrada.');
    }

    // ── Ayudantes ──

    /** Administradores activos con cuenta de dominio (posibles responsables). */
    private function administradores(): Collection
    {
        return Usuario::query()->with('persona')
            ->where('activo', true)
            ->whereHas('roles', fn ($q) => $q->where('rol', UsuarioRol::ROL_ADMINISTRADOR)->whereNull('empresa_id'))
            ->orderBy('id')->get();
    }

    /** Búsqueda por nombre, apellido o correo, palabra por palabra (compatible con MariaDB y SQLite). */
    private function buscarPersona($query, string $busqueda)
    {
        foreach (preg_split('/\s+/', mb_strtolower($busqueda)) as $palabra) {
            $query->where(function ($q) use ($palabra) {
                $q->whereRaw('LOWER(nombres) LIKE ?', ["%{$palabra}%"])
                  ->orWhereRaw('LOWER(apellidos) LIKE ?', ["%{$palabra}%"])
                  ->orWhereRaw('LOWER(email) LIKE ?', ["%{$palabra}%"]);
            });
        }

        return $query;
    }

    private function exigirAbierta(SolicitudDatos $solicitud): void
    {
        abort_unless($solicitud->estaAbierta(), 409, 'La solicitud ya está cerrada.');
    }

    private function volver(SolicitudDatos $solicitud, ?string $mensaje = null): RedirectResponse
    {
        $r = redirect()->route('privacidad.solicitudes.show', $solicitud);

        return $mensaje ? $r->with('status', $mensaje) : $r;
    }
}
