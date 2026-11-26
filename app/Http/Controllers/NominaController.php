<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\VerificaPertenenciaEmpresa;
use App\Models\CargaNomina;
use App\Models\CupoContrato;
use App\Models\Empresa;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Nominas\GestionCargasNomina;
use App\Services\Nominas\LectorCsvNomina;
use App\Services\Privacidad\TextosLegales;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Nóminas de una empresa: historial de cargas, plantilla, subida con vista previa,
 * confirmación (procesa en cola), descarte y descarga de filas con error. Todo auditado.
 */
class NominaController extends Controller
{
    use VerificaPertenenciaEmpresa;

    public function __construct(
        private GestionCargasNomina $cargas,
        private RegistroAuditoria $auditoria,
    ) {}

    public function index(Empresa $empresa, TextosLegales $textos): View
    {
        $cargas = CargaNomina::query()->with(['cupo.programa', 'subidaPor.persona'])
            ->where('empresa_id', $empresa->id)->orderByDesc('creada_en')->orderByDesc('id')->paginate(15);

        $cupos = CupoContrato::query()->with('programa')->where('empresa_id', $empresa->id)
            ->where('estado', CupoContrato::ESTADO_VIGENTE)->orderByDesc('id')->get()
            ->filter->admiteLicencias()->values();

        return view('empresas.nominas.index', [
            'empresa'     => $empresa,
            'cargas'      => $cargas,
            'cupos'       => $cupos,
            'declaracion' => $textos->vigente(TextosLegales::ENCARGO_EMPRESA, $empresa),
        ]);
    }

    public function plantilla(Empresa $empresa): Response
    {
        return response(LectorCsvNomina::plantilla(), 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla-nomina.csv"',
        ]);
    }

    public function store(Request $request, Empresa $empresa): RedirectResponse
    {
        $datos = $request->validate([
            'archivo'               => ['required', 'file', 'max:2048', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel,text/x-csv'],
            'cupo_contrato_id'      => ['nullable', 'integer', Rule::exists('cupo_contrato', 'id')->where('empresa_id', $empresa->id)],
            'acepta_declaracion'    => ['accepted'],
        ], [
            'archivo.required'            => 'Elige el archivo CSV de la nómina.',
            'archivo.max'                 => 'El archivo no puede superar 2 MB.',
            'archivo.mimetypes'           => 'El archivo debe ser CSV (guárdalo desde Excel como «CSV UTF-8»).',
            'cupo_contrato_id.exists'     => 'El cupo elegido no es de esta empresa.',
            'acepta_declaracion.accepted' => 'Debes aceptar la declaración de encargo de tratamiento para cargar datos de colaboradores.',
        ]);

        if (strtolower($request->file('archivo')->getClientOriginalExtension()) !== 'csv') {
            return back()->withErrors(['archivo' => 'El archivo debe tener extensión .csv.'])->withInput();
        }

        $cupo = filled($datos['cupo_contrato_id'] ?? null) ? CupoContrato::query()->find($datos['cupo_contrato_id']) : null;

        try {
            $resultado = $this->cargas->previsualizar($empresa, $request->file('archivo'), $cupo, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['archivo' => $e->getMessage()])->withInput();
        }

        return redirect()->route('empresas.nominas.show', [$empresa, $resultado['carga']])
            ->with('avisos_lectura', $resultado['avisos']);
    }

    public function show(Request $request, Empresa $empresa, CargaNomina $carga): View
    {
        $this->asegurarDeEmpresa($empresa, $carga);
        $carga->load(['cupo.programa', 'subidaPor.persona', 'confirmadaPor.persona']);

        $filtro = in_array($request->input('filtro'), ['errores', 'validas', 'fallidas'], true) ? $request->input('filtro') : 'todas';
        $filas = $carga->filas()->with(['personaExistente', 'licencia', 'operacion'])
            ->when($filtro === 'errores', fn ($q) => $q->where('estado_validacion', 'con_error'))
            ->when($filtro === 'validas', fn ($q) => $q->where('estado_validacion', 'valida'))
            ->when($filtro === 'fallidas', fn ($q) => $q->where('estado_proceso', 'fallida'))
            ->paginate(50)->withQueryString();

        $this->auditoria->registrar('consulta', 'carga_nomina', $carga->id, $empresa->id);

        return view('empresas.nominas.show', [
            'empresa' => $empresa,
            'carga'   => $carga,
            'filas'   => $filas,
            'filtro'  => $filtro,
            'balance' => $carga->enVistaPrevia() ? $this->cargas->balanceCupo($carga) : null,
        ]);
    }

    public function confirmar(Request $request, Empresa $empresa, CargaNomina $carga): RedirectResponse
    {
        $this->asegurarDeEmpresa($empresa, $carga);

        try {
            $carga = $this->cargas->confirmar($carga, $request->user());
        } catch (DomainException $e) {
            return redirect()->route('empresas.nominas.show', [$empresa, $carga])->withErrors(['confirmar' => $e->getMessage()]);
        }

        $mensaje = match ($carga->estado) {
            CargaNomina::ESTADO_EN_COLA, CargaNomina::ESTADO_PROCESANDO => 'Carga confirmada: se procesará en la cola (requiere php artisan queue:work).',
            CargaNomina::ESTADO_FALLIDA => 'La carga no se pudo procesar: revisa el detalle.',
            default => 'Carga procesada: ' . $carga->filas_procesadas . ' de ' . $carga->filas_validas . ' filas válidas.',
        };

        return redirect()->route('empresas.nominas.show', [$empresa, $carga])->with('status', $mensaje);
    }

    public function descartar(Request $request, Empresa $empresa, CargaNomina $carga): RedirectResponse
    {
        $this->asegurarDeEmpresa($empresa, $carga);

        try {
            $this->cargas->descartar($carga, $request->user());
        } catch (DomainException $e) {
            return redirect()->route('empresas.nominas.show', [$empresa, $carga])->withErrors(['confirmar' => $e->getMessage()]);
        }

        return redirect()->route('empresas.nominas.index', $empresa)->with('status', 'Carga descartada: no se creó ni modificó nada.');
    }

    /** Filas con error (validación o proceso) en CSV para que el cliente las corrija y vuelva a subir. */
    public function errores(Request $request, Empresa $empresa, CargaNomina $carga): StreamedResponse
    {
        $this->asegurarDeEmpresa($empresa, $carga);
        $this->auditoria->registrar('exportacion', 'carga_nomina.errores', $carga->id, $empresa->id);

        return response()->streamDownload(function () use ($carga) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, array_merge(['fila'], LectorCsvNomina::COLUMNAS, ['errores']), ';');

            $carga->filas()->where(fn ($q) => $q->where('estado_validacion', 'con_error')->orWhere('estado_proceso', 'fallida'))
                ->chunk(500, function ($filas) use ($salida) {
                    foreach ($filas as $f) {
                        // Se devuelve lo que vino en la planilla, con el mismo orden de columnas
                        $lector = app(LectorCsvNomina::class);
                        $crudos = [];
                        foreach ((array) $f->datos_crudos as $titulo => $valor) {
                            $crudos[$lector->normalizarEncabezado((string) $titulo)] = $valor;
                        }
                        $valores = array_map(fn ($c) => $this->celdaSegura((string) ($crudos[$c] ?? '')), LectorCsvNomina::COLUMNAS);
                        $error = $f->estado_validacion === 'con_error' ? $f->erroresTexto() : (string) $f->error_proceso;
                        fputcsv($salida, array_merge([$f->numero_fila], $valores, [$this->celdaSegura($error)]), ';');
                    }
                });
            fclose($salida);
        }, 'nomina-' . $carga->id . '-errores.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function celdaSegura(string $texto): string
    {
        return $texto !== '' && in_array($texto[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $texto : $texto;
    }
}
