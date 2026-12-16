<?php

namespace App\Http\Controllers;

use App\Models\Cohorte;
use App\Models\ContactoEmpresa;
use App\Models\Contrato;
use App\Models\Empresa;
use App\Models\OperacionSysteme;
use App\Models\Rubro;
use App\Services\Auditoria\RegistroAuditoria;
use App\Support\Rut;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Directorio de empresas (clientes y prospectos): listado con filtros, ficha, alta y edición.
 * Los rubros se eligen de la lista o se crean desde el mismo formulario.
 */
class EmpresaController extends Controller
{
    private const ORDENES = ['razon_social', 'fecha_alta', 'estado', 'tamano'];

    public function index(Request $request): View
    {
        $empresas = $this->filtrar($request)->with('rubro')->paginate(20)->withQueryString();

        $porEstado = Empresa::query()->select('estado', DB::raw('count(*) as total'))->groupBy('estado')->pluck('total', 'estado');
        $totales = [
            'total' => (int) $porEstado->sum(),
        ] + collect(Empresa::ESTADOS)->map(fn ($_, $clave) => (int) ($porEstado[$clave] ?? 0))->all();

        $rubros = Rubro::query()->orderBy('nombre')->get(['id', 'nombre']);

        // Embudo comercial de todas las empresas, por moneda (nunca se suman monedas distintas)
        $abiertas = Contrato::ETAPAS_ABIERTAS;
        $marcas = implode(', ', array_fill(0, count($abiertas), '?'));
        $embudoGlobal = Contrato::query()
            ->select('moneda')
            ->selectRaw("SUM(CASE WHEN etapa IN ({$marcas}) THEN valor ELSE 0 END) AS abierto", $abiertas)
            ->selectRaw("SUM(CASE WHEN etapa IN ({$marcas}) THEN 1 ELSE 0 END) AS abiertas", $abiertas)
            ->selectRaw('SUM(CASE WHEN etapa = ? THEN valor ELSE 0 END) AS ganado', [Contrato::ETAPA_GANADA])
            ->selectRaw('SUM(CASE WHEN etapa = ? THEN 1 ELSE 0 END) AS ganadas', [Contrato::ETAPA_GANADA])
            ->groupBy('moneda')
            ->orderBy('moneda')
            ->get();

        return view('empresas.index', compact('empresas', 'totales', 'rubros', 'embudoGlobal'));
    }

    /**
     * Exporta el listado con los mismos filtros y orden de la pantalla, en CSV para Excel
     * (UTF-8 con BOM y separador «;»). Solo datos de la empresa, sin datos de contactos.
     * Queda registrado en la auditoría como «exportacion».
     */
    public function exportar(Request $request, RegistroAuditoria $auditoria): StreamedResponse
    {
        $query = $this->filtrar($request)->with('rubro');
        $total = (clone $query)->count();

        $auditoria->registrar('exportacion', 'empresa.listado', 'filas:' . $total);
        Log::info('Listado de empresas exportado', ['filas' => $total, 'user_id' => $request->user()?->id]);

        return response()->streamDownload(function () use ($query) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, ['RUT', 'Razón social', 'Nombre de fantasía', 'Rubro', 'Tamaño', 'Región', 'Ciudad', 'Estado', 'Origen', 'Franquicia SENCE', 'Etiquetas', 'Fecha de alta'], ';');

            $query->chunk(500, function ($empresas) use ($salida) {
                foreach ($empresas as $e) {
                    fputcsv($salida, array_map(fn ($v) => $this->celdaSegura($v), [
                        $e->rutFormateado(),
                        $e->razon_social,
                        $e->nombre_fantasia ?? '',
                        $e->rubro?->nombre ?? '',
                        $e->tamano,
                        $e->region,
                        $e->ciudad,
                        $e->estadoLabel(),
                        $e->origen ?? '',
                        $e->usa_franquicia_sence ? 'Sí' : 'No',
                        implode(', ', (array) ($e->etiquetas ?? [])),
                        $e->fecha_alta?->format('d-m-Y') ?? '',
                    ]), ';');
                }
            });

            fclose($salida);
        }, 'empresas-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Evita que Excel interprete un texto como fórmula (inyección CSV). */
    private function celdaSegura(mixed $valor): string
    {
        $texto = (string) $valor;

        return $texto !== '' && in_array($texto[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $texto : $texto;
    }

    /** Búsqueda, filtros y orden del listado (compartidos por la pantalla y la exportación). */
    private function filtrar(Request $request): Builder
    {
        $query = Empresa::query();

        // Búsqueda por razón social, nombre de fantasía o RUT (con o sin puntos)
        if ($busqueda = trim((string) $request->input('q'))) {
            $rut = preg_replace('/[^0-9kK]/', '', $busqueda);
            $query->where(function ($q) use ($busqueda, $rut) {
                $q->whereContiene('razon_social', $busqueda)
                  ->orWhereContiene('nombre_fantasia', $busqueda);
                if ($rut !== '') {
                    $q->orWhereRaw("REPLACE(rut, '-', '') like ?", ['%' . strtoupper($rut) . '%']);
                }
            });
        }

        if (array_key_exists($estado = (string) $request->input('estado'), Empresa::ESTADOS)) {
            $query->where('estado', $estado);
        }
        if ($rubroId = (int) $request->input('rubro')) {
            $query->where('rubro_id', $rubroId);
        }
        if (array_key_exists($tamano = (string) $request->input('tamano'), Empresa::TAMANOS)) {
            $query->where('tamano', $tamano);
        }

        $orden = in_array($request->input('sort'), self::ORDENES, true) ? $request->input('sort') : 'razon_social';
        $direccion = $request->input('dir') === 'desc' ? 'desc' : 'asc';
        if ($orden === 'tamano') {
            // Orden por tramo (de menor a mayor), no alfabético
            $query->orderByRaw("CASE tamano WHEN '1-49' THEN 1 WHEN '50-199' THEN 2 WHEN '200-999' THEN 3 WHEN '1000+' THEN 4 ELSE 5 END {$direccion}");
        } else {
            $query->orderBy($orden, $direccion);
        }

        return $query->orderBy('id');
    }

    public function show(Empresa $empresa): View
    {
        $empresa->load([
            'rubro',
            // Personas vinculadas por historial laboral: cargos vigentes primero
            'historialLaboral' => fn ($q) => $q->with('persona')
                ->orderByRaw('fecha_fin is null desc')->orderByDesc('fecha_inicio'),
            // Contactos activos primero
            'contactos' => fn ($q) => $q->with('usuario')->orderByDesc('activo')->orderBy('nombre'),
            // Oportunidades: abiertas primero, luego las más recientes
            'contratos' => fn ($q) => $q->with(['programa', 'vendedor.persona'])
                ->orderByRaw("CASE etapa WHEN 'negociacion' THEN 1 WHEN 'propuesta' THEN 2 WHEN 'ganada' THEN 3 ELSE 4 END")
                ->orderByDesc('fecha_propuesta')->orderByDesc('id'),
            'kpis' => fn ($q) => $q->with('cohorte.programa')->orderByDesc('fecha_antes')->orderByDesc('id'),
            'reportesProgramados' => fn ($q) => $q->with(['destinatarios', 'envios' => fn ($e) => $e->limit(1)])->orderByDesc('activo')->orderBy('nombre'),
        ]);

        $rolesContactos = ContactoEmpresa::rolesDe($empresa->contactos->pluck('id'));

        // Última solicitud de vinculación con Systeme.io (etiqueta corporativa)
        $operacionSysteme = OperacionSysteme::query()
            ->where('empresa_id', $empresa->id)->where('tipo', 'crear_etiqueta')
            ->latest('id')->first();

        $alertasSence = $this->alertasSence($empresa);

        // Cupos y licencias (fase 3): vigentes primero
        $cupos = $empresa->cupos()
            ->with(['contrato', 'programa', 'cohorte', 'licencias' => fn ($q) => $q->with(['persona', 'inscripcion', 'movimientos.responsable.persona'])
                ->orderByRaw("CASE estado WHEN 'activa' THEN 0 WHEN 'suspendida' THEN 1 ELSE 2 END")->orderBy('id')])
            ->orderByRaw("CASE estado WHEN 'vigente' THEN 0 WHEN 'suspendido' THEN 1 ELSE 2 END")->orderByDesc('id')
            ->get();
        $licenciaIds = $cupos->flatMap(fn ($c) => $c->licencias->pluck('id'));
        // Última operación de Systeme.io de cada licencia (matrícula o baja)
        $operacionesLicencia = $licenciaIds->isEmpty() ? collect() : OperacionSysteme::query()
            ->where('referencia_tipo', 'licencia')->whereIn('referencia_id', $licenciaIds)
            ->orderByDesc('id')->get()->unique('referencia_id')->keyBy('referencia_id');
        // Colaboradores que pueden recibir licencia: vínculo vigente y datos tratables
        $elegibles = $cupos->isEmpty() ? collect() : \App\Models\Persona::query()
            ->whereIn('id', $empresa->historialLaboral->whereNull('fecha_fin')->pluck('persona_id'))
            ->whereNull('anonimizada_en')->whereNull('bloqueada_en')
            ->orderBy('apellidos')->orderBy('nombres')->get(['id', 'nombres', 'apellidos', 'email']);
        $cohortesPorPrograma = $cupos->isEmpty() ? collect() : Cohorte::query()
            ->whereIn('programa_id', $cupos->pluck('programa_id')->unique())
            ->where(fn ($q) => $q->whereNull('empresa_id')->orWhere('empresa_id', $empresa->id))
            // Abiertas, más la que ya tiene asignada cada cupo aunque se haya cerrado después
            ->where(fn ($q) => $q->whereNotIn('estado', Cohorte::ESTADOS_CERRADOS)->orWhereIn('id', $cupos->pluck('cohorte_id')->filter()))
            ->orderBy('fecha_inicio')->get(['id', 'programa_id', 'nombre', 'fecha_inicio'])->groupBy('programa_id');

        // Resumen del embudo comercial por moneda (sin mezclar monedas)
        $embudo = $empresa->contratos
            ->groupBy('moneda')
            ->map(fn ($grupo) => [
                'abierto'  => $grupo->filter->estaAbierta()->sum(fn ($c) => (float) $c->valor),
                'ganado'   => $grupo->where('etapa', \App\Models\Contrato::ETAPA_GANADA)->sum(fn ($c) => (float) $c->valor),
                'abiertas' => $grupo->filter->estaAbierta()->count(),
                'ganadas'  => $grupo->where('etapa', \App\Models\Contrato::ETAPA_GANADA)->count(),
            ])
            ->sortKeys();

        $dependencias = $empresa->dependencias();

        $cargasRecientes = \App\Models\CargaNomina::query()->where('empresa_id', $empresa->id)
            ->orderByDesc('creada_en')->orderByDesc('id')->limit(3)->get();

        // Cobros de los contratos ganados (módulo Pagos): valor, pagado y saldo
        $saldosContratos = \Illuminate\Support\Facades\Schema::hasTable('pago_manual')
            ? app(\App\Services\Pagos\CobrosContrato::class)->saldos($empresa->contratos->where('etapa', \App\Models\Contrato::ETAPA_GANADA))
            : collect();

        return view('empresas.show', compact('empresa', 'embudo', 'dependencias', 'rolesContactos', 'operacionSysteme', 'alertasSence',
            'cupos', 'operacionesLicencia', 'elegibles', 'cohortesPorPrograma', 'cargasRecientes', 'saldosContratos'));
    }

    /**
     * Avisos para empresas que usan la franquicia tributaria SENCE: oportunidades vigentes de
     * programas sin código SENCE y cohortes abiertas de la empresa sin código o sin folio de acción.
     *
     * @return list<string>
     */
    private function alertasSence(Empresa $empresa): array
    {
        if (! $empresa->usa_franquicia_sence) {
            return [];
        }

        $alertas = [];
        foreach ($empresa->contratos as $c) {
            if ($c->etapa !== Contrato::ETAPA_PERDIDA && $c->programa && blank($c->programa->codigo_sence)) {
                $alertas[] = "La oportunidad de «{$c->programa->nombre}» es de un programa sin código SENCE.";
            }
        }

        $cohortes = Cohorte::query()->with('programa:id,nombre')
            ->where('empresa_id', $empresa->id)->whereNotIn('estado', Cohorte::ESTADOS_CERRADOS)
            ->where(fn ($q) => $q->whereNull('codigo_sence')->orWhere('codigo_sence', '')
                ->orWhereNull('folio_accion_sence')->orWhere('folio_accion_sence', ''))
            ->orderBy('fecha_inicio')->get();
        foreach ($cohortes as $cohorte) {
            $faltan = array_filter([
                blank($cohorte->codigo_sence) ? 'código SENCE' : null,
                blank($cohorte->folio_accion_sence) ? 'folio de acción' : null,
            ]);
            $alertas[] = "La cohorte «{$cohorte->nombre}»" . ($cohorte->programa ? " ({$cohorte->programa->nombre})" : '')
                . ' no tiene ' . implode(' ni ', $faltan) . '.';
        }

        return array_values(array_unique($alertas));
    }

    /** Elimina la empresa solo si no tiene registros asociados (todas las referencias son RESTRICT). */
    public function destroy(Request $request, Empresa $empresa): RedirectResponse
    {
        $dependencias = $empresa->dependencias();
        if ($dependencias !== []) {
            $detalle = implode(', ', $dependencias);

            return redirect()->route('empresas.show', $empresa)
                ->withErrors(['eliminar' => "No se puede eliminar: la empresa tiene {$detalle}."]);
        }

        $nombre = $empresa->razon_social;
        $id = $empresa->id;
        $empresa->delete();

        Log::info('Empresa eliminada', ['empresa_id' => $id, 'user_id' => $request->user()?->id]);

        return redirect()->route('empresas.index')->with('status', "Se eliminó la empresa «{$nombre}».");
    }

    public function create(): View
    {
        return view('empresas.form', [
            'empresa' => new Empresa(['estado' => Empresa::ESTADO_PROSPECTO, 'usa_franquicia_sence' => false]),
            'rubros'  => Rubro::query()->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $this->validar($request);

        $empresa = DB::transaction(function () use ($datos) {
            $empresa = new Empresa($this->atributos($datos));
            $empresa->save();

            return $empresa;
        });

        Log::info('Empresa creada', ['empresa_id' => $empresa->id, 'user_id' => $request->user()?->id]);

        return redirect()->route('empresas.show', $empresa)->with('status', 'Empresa registrada correctamente.');
    }

    public function edit(Empresa $empresa): View
    {
        return view('empresas.form', [
            'empresa' => $empresa,
            'rubros'  => Rubro::query()->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function update(Request $request, Empresa $empresa): RedirectResponse
    {
        $datos = $this->validar($request, $empresa);

        DB::transaction(fn () => $empresa->fill($this->atributos($datos))->save());

        Log::info('Empresa actualizada', ['empresa_id' => $empresa->id, 'user_id' => $request->user()?->id]);

        return redirect()->route('empresas.show', $empresa)->with('status', 'Cambios guardados.');
    }

    /** Valida el formulario. Normaliza el RUT antes de validar (acepta puntos y k minúscula). */
    private function validar(Request $request, ?Empresa $empresa = null): array
    {
        $request->merge([
            'rut'          => Rut::normalizar($request->input('rut')),
            'rubro_nuevo'  => trim((string) $request->input('rubro_nuevo')),
        ]);

        $validador = validator($request->all(), [
            'rut'                  => ['required', 'string', 'regex:/^[0-9]{7,8}-[0-9K]$/',
                                       Rule::unique('empresa', 'rut')->ignore($empresa?->id)],
            'razon_social'         => ['required', 'string', 'max:255'],
            'nombre_fantasia'      => ['nullable', 'string', 'max:255'],
            'rubro_id'             => ['nullable', 'required_without:rubro_nuevo', 'integer', Rule::exists('rubro', 'id')],
            'rubro_nuevo'          => ['nullable', 'string', 'max:255'],
            'tamano'               => ['required', Rule::in(array_keys(Empresa::TAMANOS))],
            'region'               => ['required', 'string', 'max:255'],
            'ciudad'               => ['required', 'string', 'max:255'],
            'estado'               => ['required', Rule::in(array_keys(Empresa::ESTADOS))],
            'origen'               => ['nullable', 'string', 'max:255'],
            'usa_franquicia_sence' => ['nullable', 'boolean'],
            'objetivos_y_dolores'  => ['nullable', 'string', 'max:5000'],
            'etiquetas'            => ['nullable', 'string', 'max:1000'],
        ], [
            'rut.required'              => 'El RUT es obligatorio.',
            'rut.regex'                 => 'Ingresa el RUT con dígito verificador, por ejemplo 76.123.456-7.',
            'rut.unique'                => 'Ya existe una empresa registrada con este RUT.',
            'razon_social.required'     => 'La razón social es obligatoria.',
            'rubro_id.required_without' => 'Elige un rubro o escribe uno nuevo.',
            'rubro_id.exists'           => 'El rubro elegido no existe.',
            'tamano.required'           => 'Selecciona el tamaño de la empresa.',
            'tamano.in'                 => 'Selecciona uno de los tramos de tamaño.',
            'region.required'           => 'La región es obligatoria.',
            'ciudad.required'           => 'La ciudad es obligatoria.',
            'estado.in'                 => 'Selecciona un estado válido.',
        ]);

        // Dígito verificador (módulo 11), solo si el formato ya es correcto
        $validador->after(function (Validator $v) use ($request) {
            if (! $v->errors()->has('rut') && ! Rut::esValido((string) $request->input('rut'))) {
                $v->errors()->add('rut', 'El dígito verificador del RUT no es válido.');
            }
        });

        return $validador->validate();
    }

    /** Atributos de la empresa a partir de los datos validados (crea el rubro nuevo si corresponde). */
    private function atributos(array $datos): array
    {
        $rubroId = $datos['rubro_id'] ?? null;
        if (($datos['rubro_nuevo'] ?? '') !== '') {
            // Reutiliza un rubro existente con el mismo nombre (sin distinguir mayúsculas)
            $nombre = preg_replace('/\s+/', ' ', $datos['rubro_nuevo']);
            $rubro = Rubro::query()->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])->first()
                ?? Rubro::query()->create(['nombre' => $nombre]);
            $rubroId = $rubro->id;
        }

        $etiquetas = collect(explode(',', (string) ($datos['etiquetas'] ?? '')))
            ->map(fn ($e) => trim(preg_replace('/\s+/', ' ', $e)))
            ->filter()
            ->unique(fn ($e) => mb_strtolower($e))
            ->values()
            ->all();

        return [
            'rut'                  => $datos['rut'],
            'razon_social'         => trim($datos['razon_social']),
            'nombre_fantasia'      => filled($datos['nombre_fantasia'] ?? null) ? trim($datos['nombre_fantasia']) : null,
            'rubro_id'             => $rubroId,
            'tamano'               => $datos['tamano'],
            'region'               => trim($datos['region']),
            'ciudad'               => trim($datos['ciudad']),
            'estado'               => $datos['estado'],
            'origen'               => filled($datos['origen'] ?? null) ? trim($datos['origen']) : null,
            'usa_franquicia_sence' => (bool) ($datos['usa_franquicia_sence'] ?? false),
            'objetivos_y_dolores'  => filled($datos['objetivos_y_dolores'] ?? null) ? trim($datos['objetivos_y_dolores']) : null,
            'etiquetas'            => $etiquetas === [] ? null : $etiquetas,
        ];
    }
}
