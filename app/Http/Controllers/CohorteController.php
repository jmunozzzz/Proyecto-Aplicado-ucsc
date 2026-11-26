<?php

namespace App\Http\Controllers;

use App\Http\Requests\Cohortes\CambiarEstadoCohorteRequest;
use App\Http\Requests\Cohortes\GuardarCohorteRequest;
use App\Models\Cohorte;
use App\Models\Empresa;
use App\Models\Licencia;
use App\Models\Programa;
use App\Services\Cohortes\GestionCohortes;
use App\Services\Cohortes\OcupacionCohorte;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Módulo Cohortes: listado con filtros, alta, edición, cambios de estado, eliminación y ficha con
 * participantes, avance, ocupación de cupos, cupos de contrato vinculados y estado SENCE.
 * Las reglas de negocio están en App\Services\Cohortes\GestionCohortes.
 */
class CohorteController extends Controller
{
    private const ORDENES = ['nombre', 'fecha_inicio', 'estado'];

    public function __construct(
        private GestionCohortes $gestion,
        private OcupacionCohorte $ocupacion,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Cohorte::class);

        $cohortes = $this->filtrar($request)->with(['programa:id,nombre', 'empresa:id,razon_social,nombre_fantasia,usa_franquicia_sence'])
            ->paginate(20)->withQueryString();
        $ocupacion = $this->ocupacion->de($cohortes->pluck('id'));

        $porEstado = Cohorte::query()->select('estado', DB::raw('count(*) as total'))->groupBy('estado')->pluck('total', 'estado');
        $totales = [
            'total'        => (int) $porEstado->sum(),
            'planificada'  => (int) ($porEstado[Cohorte::ESTADO_PLANIFICADA] ?? 0),
            'activa'       => (int) ($porEstado[Cohorte::ESTADO_ACTIVA] ?? 0),
            'alerta_sence' => Cohorte::query()->conAlertaSence()->count(),
        ];

        return view('cohortes.index', [
            'cohortes'  => $cohortes,
            'ocupacion' => $ocupacion,
            'totales'   => $totales,
            'programas' => Programa::query()->orderBy('nombre')->get(['id', 'nombre']),
            'empresas'  => Empresa::query()->whereIn('id', Cohorte::query()->whereNotNull('empresa_id')->select('empresa_id'))
                ->orderBy('razon_social')->get(['id', 'razon_social']),
        ]);
    }

    /** Búsqueda, filtros y orden del listado. */
    private function filtrar(Request $request): Builder
    {
        $query = Cohorte::query();

        if ($busqueda = trim((string) $request->input('q'))) {
            $query->where(fn ($q) => $q->where('cohorte.nombre', 'like', "%{$busqueda}%")
                ->orWhere('cohorte.codigo', 'like', "%{$busqueda}%")
                ->orWhere('cohorte.codigo_sence', 'like', "%{$busqueda}%")
                ->orWhere('cohorte.folio_accion_sence', 'like', "%{$busqueda}%"));
        }
        if ($programa = (int) $request->input('programa')) {
            $query->where('cohorte.programa_id', $programa);
        }
        $empresa = (string) $request->input('empresa');
        if ($empresa === 'abierta') {
            $query->whereNull('cohorte.empresa_id');
        } elseif ((int) $empresa > 0) {
            $query->where('cohorte.empresa_id', (int) $empresa);
        }
        if (array_key_exists($estado = (string) $request->input('estado'), Cohorte::ESTADOS)) {
            $query->where('cohorte.estado', $estado);
        }
        if ($request->input('sence') === 'alerta') {
            $query->conAlertaSence();
        }

        $orden = in_array($request->input('sort'), self::ORDENES, true) ? $request->input('sort') : 'fecha_inicio';
        $direccion = $request->input('dir', $orden === 'fecha_inicio' ? 'desc' : 'asc') === 'desc' ? 'desc' : 'asc';
        if ($orden === 'estado') {
            // Orden del ciclo de vida, no alfabético
            $query->orderByRaw("CASE cohorte.estado WHEN 'planificada' THEN 1 WHEN 'activa' THEN 2 WHEN 'finalizada' THEN 3 ELSE 4 END {$direccion}");
        } else {
            $query->orderBy("cohorte.{$orden}", $direccion);
        }

        return $query->orderBy('cohorte.id');
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Cohorte::class);

        $cohorte = new Cohorte([
            'programa_id' => $request->integer('programa') ?: null,
            'empresa_id'  => $request->integer('empresa') ?: null,
            'modalidad'   => 'online',
        ]);

        return view('cohortes.form', $this->datosFormulario($cohorte));
    }

    public function store(GuardarCohorteRequest $request): RedirectResponse
    {
        $cohorte = $this->gestion->crear($request->datos(), $request->user());

        return $this->conAvisoSence(
            redirect()->route('cohortes.show', $cohorte)->with('status', 'Cohorte registrada como planificada.'),
            $cohorte,
        );
    }

    public function show(Request $request, Cohorte $cohorte): View
    {
        Gate::authorize('view', $cohorte);

        $cohorte->load(['programa', 'empresa']);
        $ocupacion = $this->ocupacion->para($cohorte);

        // Avance general y resultados (las retiradas no cuentan para el avance)
        $resumen = DB::table('inscripcion')->where('cohorte_id', $cohorte->id)
            ->select('estado', DB::raw('count(*) as total'))->groupBy('estado')->pluck('total', 'estado')
            ->map(fn ($n) => (int) $n);
        $avancePromedio = DB::table('inscripcion')->where('cohorte_id', $cohorte->id)
            ->whereNotIn('estado', OcupacionCohorte::ESTADOS_QUE_LIBERAN)->avg('avance_pct');

        $estadoInscripcion = (string) $request->input('estado_inscripcion');
        $inscripciones = $cohorte->inscripciones()
            ->with('persona:id,nombres,apellidos,email,anonimizada_en')
            ->when(in_array($estadoInscripcion, ['inscrito', 'activo', 'aprobado', 'reprobado', 'retirado'], true),
                fn ($q) => $q->where('estado', $estadoInscripcion))
            ->orderByRaw("CASE estado WHEN 'activo' THEN 1 WHEN 'inscrito' THEN 2 WHEN 'aprobado' THEN 3 WHEN 'reprobado' THEN 4 ELSE 5 END")
            ->orderByDesc('avance_pct')->orderBy('id')
            ->paginate(25, ['*'], 'participantes')->withQueryString()->fragment('participantes');

        $cupos = $cohorte->cupos()
            ->with(['empresa:id,razon_social', 'contrato:id,participantes,fecha_cierre'])
            ->withCount(['licencias as activas_count' => fn ($q) => $q->where('estado', Licencia::ESTADO_ACTIVA)])
            ->orderByRaw("CASE estado WHEN 'vigente' THEN 0 WHEN 'suspendido' THEN 1 ELSE 2 END")->orderBy('id')
            ->get();

        return view('cohortes.show', [
            'cohorte'           => $cohorte,
            'ocupacion'         => $ocupacion,
            'resumen'           => $resumen,
            'avancePromedio'    => $avancePromedio !== null ? (float) $avancePromedio : null,
            'inscripciones'     => $inscripciones,
            'cupos'             => $cupos,
            'dependencias'      => $cohorte->dependencias(),
            'estadoInscripcion' => $estadoInscripcion,
        ]);
    }

    public function edit(Cohorte $cohorte): View
    {
        Gate::authorize('update', $cohorte);

        return view('cohortes.form', $this->datosFormulario($cohorte));
    }

    public function update(GuardarCohorteRequest $request, Cohorte $cohorte): RedirectResponse
    {
        $cohorte = $this->gestion->actualizar($cohorte, $request->datos(), $request->user());

        return $this->conAvisoSence(
            redirect()->route('cohortes.show', $cohorte)->with('status', 'Cambios guardados.'),
            $cohorte,
        );
    }

    public function estado(CambiarEstadoCohorteRequest $request, Cohorte $cohorte): RedirectResponse
    {
        $mensaje = $this->gestion->cambiarEstado($cohorte, $request->validated('estado'), $request->confirmaSinSence(), $request->user());

        return redirect()->route('cohortes.show', $cohorte)->with('status', $mensaje);
    }

    public function destroy(Request $request, Cohorte $cohorte): RedirectResponse
    {
        Gate::authorize('delete', $cohorte);

        try {
            $this->gestion->eliminar($cohorte, $request->user());
        } catch (DomainException $e) {
            return redirect()->route('cohortes.show', $cohorte)->withErrors(['eliminar' => $e->getMessage()]);
        }

        return redirect()->route('cohortes.index')->with('status', "Se eliminó la cohorte «{$cohorte->nombre}».");
    }

    // ── Ayudantes ──

    private function datosFormulario(Cohorte $cohorte): array
    {
        $bloqueada = $cohorte->tieneVinculos();

        return [
            'cohorte'       => $cohorte,
            'bloqueada'     => $bloqueada,
            'motivoBloqueo' => $bloqueada ? $this->gestion->motivoBloqueo($cohorte) : null,
            'ocupados'      => $cohorte->exists ? $this->ocupacion->para($cohorte)['ocupados'] : 0,
            'programas'     => Programa::query()
                ->where(fn ($q) => $q->where('activo', true)->orWhere('id', $cohorte->programa_id))
                ->orderBy('nombre')->get(['id', 'nombre', 'codigo_sence']),
            'empresas'      => Empresa::query()->orderBy('razon_social')->get(['id', 'razon_social', 'nombre_fantasia', 'usa_franquicia_sence']),
        ];
    }

    /** Recuerda, sin bloquear, que faltan datos SENCE para poder iniciar la cohorte. */
    private function conAvisoSence(RedirectResponse $respuesta, Cohorte $cohorte): RedirectResponse
    {
        $cohorte->loadMissing('empresa');
        if ($cohorte->tieneAlertaSence()) {
            $respuesta->with('aviso', 'La empresa usa la franquicia SENCE: falta ' . implode(' y ', $cohorte->faltantesSence())
                . '. Puedes guardarla así, pero complétalo antes de iniciar la cohorte.');
        }

        return $respuesta;
    }
}
