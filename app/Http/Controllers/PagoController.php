<?php

namespace App\Http\Controllers;

use App\Models\Contrato;
use App\Models\Pago;
use App\Models\PagoManual;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Pagos\CobrosContrato;
use App\Services\Pagos\ConsultaPagos;
use App\Services\Pagos\ExcedeSaldo;
use App\Support\Dinero;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pagos: todos los pagos (Systeme.io y manuales), registro de pagos de contratos con empresas,
 * saldos «Por cobrar», anulación con motivo y exportación. Solo administradores (manage-pagos).
 */
class PagoController extends Controller
{
    public function index(Request $request, ConsultaPagos $consulta, CobrosContrato $cobros): View
    {
        $filtros = $request->only(ConsultaPagos::FILTROS);

        return view('pagos.index', [
            'pagos'      => $consulta->consulta($filtros)->paginate(25)->withQueryString(),
            'totales'    => $consulta->totales($filtros),
            'filtros'    => $filtros,
            'hayFiltros' => collect($filtros)->filter(fn ($v) => filled($v))->isNotEmpty(),
            'monedas'    => $consulta->monedas(),
            'empresas'   => $consulta->empresas(),
            'medios'     => PagoManual::MEDIOS + Pago::MEDIOS,
            'porCobrar'  => $cobros->porCobrar()->count(),
        ]);
    }

    public function porCobrar(CobrosContrato $cobros): View
    {
        $filas = $cobros->porCobrar();

        return view('pagos.por-cobrar', [
            'filas'   => $filas,
            // Saldo total por moneda (nunca se suman monedas distintas)
            'totales' => $filas->groupBy(fn ($f) => $f->contrato->moneda)
                ->map(fn ($g) => ['contratos' => $g->count(), 'saldo' => $g->reduce(fn ($s, $f) => bcadd($s, $f->saldo, 2), '0')]),
        ]);
    }

    public function show(int $pago, CobrosContrato $cobros): View
    {
        $pago = Pago::query()->with(['venta.personaPagadora', 'venta.empresaPagadora', 'venta.detalles.programa',
            'manual.contrato.programa', 'manual.registradoPor', 'manual.anuladoPor'])->findOrFail($pago);
        $contrato = $pago->manual?->contrato;

        return view('pagos.show', [
            'pago'     => $pago,
            'contrato' => $contrato,
            'saldo'    => $contrato ? $cobros->saldo($contrato) : null,
        ]);
    }

    public function create(int $contrato, CobrosContrato $cobros): View|RedirectResponse
    {
        $contrato = Contrato::query()->with(['empresa', 'programa'])->findOrFail($contrato);
        if ($contrato->etapa !== Contrato::ETAPA_GANADA) {
            return redirect()->route('empresas.show', $contrato->empresa_id)->withErrors(['pagos' => 'Solo se registran pagos de contratos ganados.']);
        }

        return view('pagos.registrar', [
            'contrato' => $contrato,
            'saldo'    => $cobros->saldo($contrato),
            'medios'   => PagoManual::MEDIOS,
        ]);
    }

    public function store(Request $request, int $contrato, CobrosContrato $cobros): RedirectResponse
    {
        $contrato = Contrato::query()->with('programa')->findOrFail($contrato);

        $datos = $request->validate([
            'monto'            => ['required', 'string', 'max:30'],
            'fecha'            => ['required', 'date_format:Y-m-d', 'before_or_equal:' . now()->local()->format('Y-m-d')],
            'medio'            => ['required', Rule::in(array_keys(PagoManual::MEDIOS))],
            'comprobante'      => ['nullable', 'string', 'max:100'],
            'nota'             => ['nullable', 'string', 'max:500'],
            'confirmar_exceso' => ['nullable', 'boolean'],
        ], [
            'monto.required'         => 'Indica el monto pagado.',
            'fecha.required'         => 'Indica la fecha del pago.',
            'fecha.before_or_equal'  => 'La fecha del pago no puede ser futura.',
            'medio.in'               => 'Elige un medio de pago.',
            'comprobante.max'        => 'El comprobante admite hasta 100 caracteres.',
            'nota.max'               => 'La nota admite hasta 500 caracteres.',
        ]);

        $monto = Dinero::leer($datos['monto'], $contrato->moneda);
        if ($monto === null || bccomp($monto, '0', 2) <= 0) {
            return back()->withInput()->withErrors(['monto' => Dinero::sinDecimales($contrato->moneda)
                ? 'Escribe el monto en ' . $contrato->moneda . ' sin decimales, por ejemplo 1.500.000.'
                : 'Escribe un monto válido, por ejemplo 1.250,50.']);
        }

        try {
            $pago = $cobros->registrar($contrato, [
                'monto'       => $monto,
                // Día elegido en Chile, a la hora actual de Chile; se guarda en UTC
                'fecha'       => Carbon::createFromFormat('!Y-m-d', $datos['fecha'], \App\Support\Fecha::zona())->setTimeFrom(now()->local())->utc(),
                'medio'       => $datos['medio'],
                'comprobante' => $datos['comprobante'] ?? null,
                'nota'        => $datos['nota'] ?? null,
            ], $request->user(), $request->boolean('confirmar_exceso'));
        } catch (ExcedeSaldo $e) {
            return back()->withInput()->with('exceso', true)->withErrors(['monto' => 'El monto (' . Dinero::formato($e->monto, $e->moneda)
                . ') supera el saldo pendiente (' . Dinero::formato($e->saldo, $e->moneda) . '). Si es correcto, confirma que quieres registrarlo igual.']);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors([str_contains($e->getMessage(), 'comprobante') ? 'comprobante' : 'monto' => $e->getMessage()]);
        }

        return redirect()->route('pagos.show', $pago->id)->with('status', 'Pago registrado: ' . Dinero::formato($pago->monto, $pago->moneda) . '.');
    }

    public function anular(Request $request, int $pago, CobrosContrato $cobros): RedirectResponse
    {
        $pago = Pago::query()->with('venta')->findOrFail($pago);
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:500']], [
            'motivo.required' => 'Indica el motivo de la anulación.',
            'motivo.max'      => 'El motivo admite hasta 500 caracteres.',
        ]);

        try {
            $cobros->anular($pago, $datos['motivo'], $request->user());
        } catch (DomainException $e) {
            return redirect()->route('pagos.show', $pago->id)->withErrors(['motivo' => $e->getMessage()]);
        }

        return redirect()->route('pagos.show', $pago->id)->with('status', 'Pago anulado. Ya no cuenta en los ingresos ni en el saldo del contrato.');
    }

    /** CSV para Excel (UTF-8 con BOM y «;») con los mismos filtros. Queda en la auditoría como «exportacion». */
    public function exportar(Request $request, ConsultaPagos $consulta, RegistroAuditoria $auditoria): StreamedResponse
    {
        $filtros = $request->only(ConsultaPagos::FILTROS);
        $total = $consulta->consulta($filtros)->count();

        $auditoria->registrar('exportacion', 'pago.listado', 'filas:' . $total);
        Log::info('Pagos exportados', ['filas' => $total, 'user_id' => $request->user()?->id]);

        return response()->streamDownload(function () use ($consulta, $filtros) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, ['Fecha', 'Pagador', 'Empresa', 'Concepto', 'Origen', 'Medio', 'Comprobante', 'Estado', 'Monto', 'Moneda', 'Transacción'], ';');

            $consulta->consulta($filtros)->chunk(500, function ($pagos) use ($salida) {
                foreach ($pagos as $p) {
                    fputcsv($salida, array_map(fn ($v) => self::celdaSegura($v), [
                        $p->fecha?->format('d-m-Y H:i'),
                        self::pagador($p),
                        $p->venta?->empresaPagadora?->razon_social ?? '',
                        self::concepto($p),
                        $p->esManual() ? 'Contrato (manual)' : 'Systeme.io',
                        $p->medioLabel(),
                        $p->manual?->comprobante ?? '',
                        $p->estadoLabel(),
                        // Número sin separador de miles para que Excel lo sume
                        number_format((float) $p->monto, Dinero::sinDecimales($p->moneda) ? 0 : 2, ',', ''),
                        $p->moneda,
                        $p->id_transaccion,
                    ]), ';');
                }
            });

            fclose($salida);
        }, 'pagos-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function pagador(Pago $p): string
    {
        $persona = $p->venta?->personaPagadora;

        return $persona ? trim($persona->nombres . ' ' . $persona->apellidos) : ($p->venta?->empresaPagadora?->razon_social ?? '—');
    }

    public static function concepto(Pago $p): string
    {
        if ($p->manual?->contrato) {
            return 'Contrato #' . $p->manual->contrato_id . ($p->manual->contrato->programa ? ' · ' . $p->manual->contrato->programa->nombre : '');
        }

        return $p->venta?->detalles?->pluck('descripcion')->filter()->implode(', ') ?: 'Venta #' . $p->venta_id;
    }

    /** Evita que Excel interprete como fórmula un texto que empieza con =, +, - o @. */
    private static function celdaSegura(mixed $valor): string
    {
        $texto = (string) $valor;

        return $texto !== '' && in_array($texto[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $texto : $texto;
    }
}
