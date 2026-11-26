<?php

namespace App\Http\Controllers;

use App\Models\Persona;
use App\Models\Reunion;
use App\Models\SolicitudReunion;
use App\Services\Calendly\CalendlyClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Panel «Reuniones»: solicitudes de la landing, reservas de Calendly y seguimiento comercial.
 * Solo administradores activos (gate manage-reuniones).
 */
class ReunionController extends Controller
{
    public function index(Request $request): View
    {
        $rules = [
            'desde'  => ['nullable', 'date_format:Y-m-d'],
            'hasta'  => ['nullable', 'date_format:Y-m-d'],
            'estado' => ['nullable', Rule::in(array_keys(SolicitudReunion::ESTADOS))],
        ];
        if ($request->filled('desde') && $request->filled('hasta')) {
            $rules['hasta'][] = 'after_or_equal:desde';
        }
        $filtros = $request->validate($rules, [
            'desde.date_format'    => 'La fecha «Desde» no es válida.',
            'hasta.date_format'    => 'La fecha «Hasta» no es válida.',
            'hasta.after_or_equal' => 'La fecha «Hasta» debe ser igual o posterior a «Desde».',
        ]);

        $zona = config('services.calendly.timezone', 'America/Santiago');
        // Fecha de referencia: la reunión vigente (o la última) y, si no hay, la fecha de la solicitud.
        $fechaRef = 'COALESCE((SELECT MAX(r.inicio) FROM reunion r WHERE r.solicitud_reunion_id = solicitud_reunion.id), solicitud_reunion.solicitado_en)';
        // Los filtros se expresan en la zona de presentación y se convierten a UTC.
        $desde = ! empty($filtros['desde']) ? Carbon::createFromFormat('Y-m-d', $filtros['desde'], $zona)->startOfDay()->utc() : null;
        $hasta = ! empty($filtros['hasta']) ? Carbon::createFromFormat('Y-m-d', $filtros['hasta'], $zona)->addDay()->startOfDay()->utc() : null;

        $solicitudes = SolicitudReunion::query()
            ->with(['reuniones', 'persona'])
            ->when($filtros['estado'] ?? null, fn (Builder $q, $estado) => $q->where('estado', $estado))
            ->when($desde, fn (Builder $q) => $q->whereRaw("$fechaRef >= ?", [$desde->format('Y-m-d H:i:s')]))
            ->when($hasta, fn (Builder $q) => $q->whereRaw("$fechaRef < ?", [$hasta->format('Y-m-d H:i:s')]))
            ->orderByRaw("$fechaRef DESC")
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $porConciliar = Reunion::query()->whereNull('solicitud_reunion_id')->orderByDesc('inicio')->limit(50)->get();

        $totales = SolicitudReunion::query()->selectRaw('estado, COUNT(*) as total')->groupBy('estado')->pluck('total', 'estado');

        return view('reuniones.index', [
            'solicitudes'  => $solicitudes,
            'porConciliar' => $porConciliar,
            'totales'      => $totales,
            'calendly'     => $this->estadoConfiguracion(),
        ]);
    }

    public function show(SolicitudReunion $solicitud): View
    {
        $solicitud->load(['reuniones' => fn ($q) => $q->orderByDesc('inicio'), 'persona']);

        $personasConMismoCorreo = $solicitud->persona_id === null
            ? Persona::query()->whereRaw('LOWER(TRIM(email)) = ?', [$solicitud->email])->orderBy('id')->limit(10)->get()
            : collect();

        $reservasSinSolicitud = Reunion::query()
            ->whereNull('solicitud_reunion_id')
            ->where('invitado_email', $solicitud->email)
            ->orderByDesc('inicio')
            ->get();

        return view('reuniones.show', [
            'solicitud'              => $solicitud,
            'personasConMismoCorreo' => $personasConMismoCorreo,
            'reservasSinSolicitud'   => $reservasSinSolicitud,
            'calendly'               => $this->estadoConfiguracion(),
        ]);
    }

    public function actualizarSeguimiento(Request $request, SolicitudReunion $solicitud): RedirectResponse
    {
        $datos = $request->validate([
            'notas_reunion'        => ['nullable', 'string', 'max:5000'],
            'resultado_comercial'  => ['nullable', Rule::in(array_keys(SolicitudReunion::RESULTADOS))],
            'proxima_accion'       => ['nullable', 'string', 'max:1000'],
            'proxima_accion_fecha' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'proxima_accion_fecha.date_format' => 'La fecha de la próxima acción no es válida.',
        ]);

        $solicitud->fill($datos);
        $solicitud->seguimiento_actualizado_por = $request->user()->getKey();
        $solicitud->seguimiento_actualizado_en = now();
        $solicitud->actualizado_en = now();
        $solicitud->save();

        return redirect()->route('reuniones.show', $solicitud)->with('success', 'Seguimiento guardado.');
    }

    /** Vincula con una de las personas que comparten el correo (caso en conflicto o sin vincular). */
    public function vincularPersona(Request $request, SolicitudReunion $solicitud): RedirectResponse
    {
        $datos = $request->validate(['persona_id' => ['required', 'integer']]);
        $persona = Persona::query()
            ->whereKey($datos['persona_id'])
            ->whereRaw('LOWER(TRIM(email)) = ?', [$solicitud->email])
            ->first();

        if ($persona === null) {
            return back()->withErrors(['persona_id' => 'Solo se puede vincular una persona con el mismo correo de la solicitud.']);
        }

        $solicitud->persona_id = $persona->id;
        $solicitud->vinculacion_persona = SolicitudReunion::VINCULADA;
        $solicitud->actualizado_en = now();
        $solicitud->save();

        return redirect()->route('reuniones.show', $solicitud)->with('success', 'Solicitud vinculada con la persona.');
    }

    /**
     * Crea la Persona de una solicitud sin coincidencias. El esquema exige nombres y apellidos por
     * separado, así que se piden explícitamente (el nombre completo del formulario no se divide).
     */
    public function crearPersona(Request $request, SolicitudReunion $solicitud): RedirectResponse
    {
        $datos = $request->validate([
            'nombres'   => ['required', 'string', 'max:255'],
            'apellidos' => ['required', 'string', 'max:255'],
        ], [
            'nombres.required'   => 'Indica los nombres de la persona.',
            'apellidos.required' => 'Indica los apellidos de la persona.',
        ]);

        if ($solicitud->persona_id !== null) {
            return back()->withErrors(['nombres' => 'La solicitud ya está vinculada con una persona.']);
        }

        $resultado = DB::transaction(function () use ($solicitud, $datos) {
            $existentes = Persona::query()->whereRaw('LOWER(TRIM(email)) = ?', [$solicitud->email])->lockForUpdate()->count();
            if ($existentes > 0) {
                return false;
            }

            $persona = Persona::query()->create([
                'nombres'     => trim($datos['nombres']),
                'apellidos'   => trim($datos['apellidos']),
                'email'       => $solicitud->email,
                'origen_lead' => 'landing',
                'estado'      => 'lead',
            ]);
            $solicitud->persona_id = $persona->id;
            $solicitud->vinculacion_persona = SolicitudReunion::VINCULADA;
            $solicitud->actualizado_en = now();
            $solicitud->save();

            return true;
        });

        if (! $resultado) {
            return back()->withErrors(['nombres' => 'Ya existe una persona con este correo: vincúlala en lugar de crear otra.']);
        }

        return redirect()->route('reuniones.show', $solicitud)->with('success', 'Persona creada y vinculada.');
    }

    /** Conciliación manual de una reserva sin solicitud (mismo correo del invitado). */
    public function vincularReserva(Request $request, SolicitudReunion $solicitud): RedirectResponse
    {
        $datos = $request->validate(['reunion_id' => ['required', 'integer']]);
        $reunion = Reunion::query()
            ->whereKey($datos['reunion_id'])
            ->whereNull('solicitud_reunion_id')
            ->where('invitado_email', $solicitud->email)
            ->first();

        if ($reunion === null) {
            return back()->withErrors(['reunion_id' => 'La reserva no está disponible o el correo del invitado no coincide.']);
        }

        DB::transaction(function () use ($reunion, $solicitud) {
            $reunion->solicitud_reunion_id = $solicitud->id;
            $reunion->correlacion = 'manual';
            $reunion->actualizado_en = now();
            $reunion->save();
            $solicitud->recalcularEstado();
        });

        return redirect()->route('reuniones.show', $solicitud)->with('success', 'Reserva vinculada con la solicitud.');
    }

    /**
     * Cancela el evento en Calendly (API oficial). El estado local cambia solo si Calendly confirma
     * la cancelación; Calendly notifica al invitado y luego envía el webhook invitee.canceled.
     */
    public function cancelar(Request $request, Reunion $reunion): RedirectResponse
    {
        $datos = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'motivo.required' => 'Indica el motivo: Calendly lo incluye en el aviso al invitado.',
            'motivo.min'      => 'El motivo debe tener al menos 5 caracteres.',
        ]);

        $volver = $reunion->solicitud
            ? redirect()->route('reuniones.show', $reunion->solicitud)
            : redirect()->route('reuniones.index');

        if ($reunion->estado !== Reunion::ESTADO_CONFIRMADA || $reunion->inicio?->isPast()) {
            return $volver->withErrors(['motivo' => 'Solo se pueden cancelar reuniones confirmadas que aún no comienzan.']);
        }

        $cliente = CalendlyClient::desdeConfig();
        $uuid = $reunion->uuidEvento();
        if (! $cliente->configurado() || $uuid === null) {
            return $volver->withErrors(['motivo' => 'Falta configurar CALENDLY_PERSONAL_ACCESS_TOKEN para cancelar desde el panel. Puedes cancelar desde Calendly.']);
        }

        try {
            $respuesta = $cliente->cancelarEvento($uuid, $datos['motivo']);
        } catch (\Throwable $e) {
            Log::warning('No se pudo contactar a Calendly para cancelar', ['reunion_id' => $reunion->id, 'error' => class_basename($e)]);

            return $volver->withErrors(['motivo' => 'No se pudo contactar a Calendly. La reunión sigue confirmada; inténtalo nuevamente.']);
        }

        if (! $respuesta->successful()) {
            $detalle = (string) ($respuesta->json('message') ?? $respuesta->json('title') ?? 'error ' . $respuesta->status());
            Log::notice('Calendly rechazó la cancelación', ['reunion_id' => $reunion->id, 'status' => $respuesta->status()]);

            return $volver->withErrors(['motivo' => 'Calendly no canceló la reunión (' . mb_substr($detalle, 0, 200) . '). Sigue confirmada.']);
        }

        DB::transaction(function () use ($reunion, $respuesta, $datos) {
            $recurso = (array) $respuesta->json('resource', []);
            $reunion->estado = Reunion::ESTADO_CANCELADA;
            $reunion->cancelada_en = isset($recurso['created_at']) ? Carbon::parse($recurso['created_at'])->utc() : now();
            $reunion->cancelada_por_tipo = $recurso['canceler_type'] ?? 'host';
            $reunion->motivo_cancelacion = $recurso['reason'] ?? $datos['motivo'];
            $reunion->actualizado_en = now();
            $reunion->save();
            $reunion->solicitud?->recalcularEstado();
        });

        return $volver->with('success', 'Calendly confirmó la cancelación y avisará al invitado.');
    }

    /** Qué falta configurar (sin exponer valores). */
    private function estadoConfiguracion(): array
    {
        return [
            'evento'  => filled(config('services.calendly.event_url')),
            'webhook' => filled(config('services.calendly.webhook_signing_key')),
            'token'   => filled(config('services.calendly.token')),
        ];
    }
}
