<?php

namespace App\Http\Controllers;

use App\Support\Fecha;
use App\Models\Pago;
use App\Models\VentaDetalle;
use App\Services\Ventas\DistribucionIngresosPorCurso;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Módulo «Ventas e ingresos» (solo lectura).
 *
 * Los indicadores y gráficos se calculan exclusivamente con pagos aprobados
 * (`pago.estado = 'aprobado'`) y se separan por moneda: nunca se suman importes
 * de monedas distintas.
 */
class VentaController extends Controller
{
    /** Hasta este número de días (inclusive) los gráficos agrupan por día; sobre eso, por mes. */
    private const MAX_DIAS_AGRUPACION_DIARIA = 31;

    /** Meses que muestran los gráficos cuando no hay fechas seleccionadas. */
    private const MESES_POR_DEFECTO = 6;

    private const MESES_ABREV = [1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    /** Paleta categórica (validada sobre el fondo de los paneles, #0f172a), en orden fijo. */
    private const COLORES_CURSO = ['#3987e5', '#d95926', '#199e70', '#c98500', '#d55181', '#0ca30c', '#9085e9', '#e66767'];

    /** Grises neutros para las categorías agrupadas (no compiten con los colores de los cursos). */
    private const COLOR_OTROS = '#94a3b8';
    private const COLOR_SIN_CURSO = '#64748b';

    private const OTROS_CURSOS = 'otros';

    public function index(Request $request): View
    {
        $rules = [
            'desde'  => ['nullable', 'date_format:Y-m-d'],
            'hasta'  => ['nullable', 'date_format:Y-m-d'],
            'moneda' => ['nullable', 'string', 'size:3'],
        ];
        if ($request->filled('desde') && $request->filled('hasta')) {
            $rules['hasta'][] = 'after_or_equal:desde';
        }

        $filtros = $request->validate($rules, [
            'desde.date_format'    => 'La fecha «Desde» no es válida.',
            'hasta.date_format'    => 'La fecha «Hasta» no es válida.',
            'hasta.after_or_equal' => 'La fecha «Hasta» debe ser igual o posterior a «Desde».',
        ]);

        // Días en hora de Chile; a la base (UTC) se le pasan con ->utc()
        $desde = ! empty($filtros['desde']) ? Carbon::createFromFormat('Y-m-d', $filtros['desde'], Fecha::zona())->startOfDay() : null;
        $hasta = ! empty($filtros['hasta']) ? Carbon::createFromFormat('Y-m-d', $filtros['hasta'], Fecha::zona())->startOfDay() : null;

        // ¿Existe al menos un pago aprobado? (sin filtros) — distingue «sin datos» de «sin resultados».
        $hayPagos = Pago::query()->where('estado', 'aprobado')->exists();

        $aprobados = fn (): Builder => Pago::query()
            ->where('estado', 'aprobado')
            ->when($desde, fn (Builder $q) => $q->where('fecha', '>=', $desde->copy()->utc()))
            // «Hasta» incluye el día completo: fecha < inicio del día siguiente.
            ->when($hasta, fn (Builder $q) => $q->where('fecha', '<', $hasta->copy()->addDay()->utc()));

        $porMoneda = $hayPagos
            ? $aprobados()
                ->selectRaw('moneda, COUNT(*) as pagos, SUM(monto) as importe')
                ->groupBy('moneda')
                ->orderBy('moneda')
                ->get()
            : collect();

        $pagos = $aprobados()
            ->with('venta.detalles.programa')
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $graficos = $porMoneda->isNotEmpty()
            ? $this->graficos($aprobados, $porMoneda->pluck('moneda'), $filtros['moneda'] ?? null, $desde, $hasta)
            : null;

        return view('ventas.index', compact('hayPagos', 'porMoneda', 'pagos', 'graficos'));
    }

    /**
     * Series de los gráficos «Importe cobrado por período» y «Pagos aprobados por período»
     * para una sola moneda, con todos los pagos aprobados del filtro (antes de paginar)
     * y los días o meses sin pagos en cero.
     *
     * @param  \Closure(): Builder  $aprobados
     * @param  Collection<int, string>  $monedas
     */
    private function graficos(\Closure $aprobados, Collection $monedas, ?string $monedaSolicitada, ?Carbon $desde, ?Carbon $hasta): array
    {
        $monedas = $monedas->values();
        $moneda = $monedaSolicitada !== null && $monedas->contains(strtoupper($monedaSolicitada))
            ? strtoupper($monedaSolicitada)
            : ($monedas->contains('CLP') ? 'CLP' : $monedas->first());

        // Período de los gráficos
        $hoy = Carbon::today(Fecha::zona());
        if ($desde === null && $hasta === null) {
            // Sin fechas: últimos 6 meses completos (incluye el mes actual).
            $inicio = $hoy->copy()->startOfMonth()->subMonths(self::MESES_POR_DEFECTO - 1);
            $fin = $hoy->copy()->endOfMonth()->startOfDay();
            $porDefecto = true;
        } else {
            // Con fechas: el mismo rango del filtro. Un extremo abierto se acota al pago aprobado más lejano.
            $porDefecto = false;
            $inicio = $desde ?? $this->fechaExtrema($aprobados, 'min') ?? $hasta->copy();
            $fin = $hasta ?? max($hoy, $this->fechaExtrema($aprobados, 'max') ?? $hoy);
            $inicio = $inicio->copy()->startOfDay();
            $fin = $fin->copy()->startOfDay();
        }

        // Por fecha de calendario: un cambio de horario (septiembre/abril en Chile) no resta un día
        $dias = (int) Carbon::parse($inicio->format('Y-m-d'), 'UTC')->diffInDays(Carbon::parse($fin->format('Y-m-d'), 'UTC')) + 1;
        $porDia = $dias <= self::MAX_DIAS_AGRUPACION_DIARIA;

        // Tramos vacíos (en cero) del período
        $tramos = [];
        // Cursor de calendario (sin hora ni horario de verano): solo da claves y etiquetas
        $diaInicio = Carbon::parse($inicio->format('Y-m-d'), 'UTC');
        $diaFin = Carbon::parse($fin->format('Y-m-d'), 'UTC');
        $cursor = $porDia ? $diaInicio : $diaInicio->copy()->startOfMonth();
        $limite = $porDia ? $diaFin : $diaFin->copy()->startOfMonth();
        while ($cursor->lte($limite)) {
            $clave = $cursor->format($porDia ? 'Y-m-d' : 'Y-m');
            $tramos[$clave] = [
                'clave'    => $clave,
                'etiqueta' => $porDia ? $cursor->format('d/m') : self::MESES_ABREV[$cursor->month] . ' ' . $cursor->format('Y'),
                'detalle'  => $porDia ? $cursor->format('d/m/Y') : ucfirst(self::MESES_ABREV[$cursor->month]) . ' ' . $cursor->format('Y'),
                'importe'  => 0.0,
                'pagos'    => 0,
            ];
            $porDia ? $cursor->addDay() : $cursor->addMonth();
        }

        // Pagos aprobados de la moneda en el período (todas las filas, sin paginar)
        $aprobados()
            ->where('moneda', $moneda)
            ->where('fecha', '>=', $inicio->copy()->utc())
            ->where('fecha', '<', $fin->copy()->addDay()->utc())
            ->select(['id', 'fecha', 'monto'])
            ->lazyById(500)
            ->each(function (Pago $pago) use (&$tramos, $porDia) {
                $clave = $pago->fecha->local()->format($porDia ? 'Y-m-d' : 'Y-m');
                if (isset($tramos[$clave])) {
                    $tramos[$clave]['importe'] += (float) $pago->monto;
                    $tramos[$clave]['pagos']++;
                }
            });

        $tramos = array_values($tramos);

        return [
            'moneda'      => $moneda,
            'monedas'     => $monedas->all(),
            'agrupacion'  => $porDia ? 'dia' : 'mes',
            'por_defecto' => $porDefecto,
            'inicio'      => $inicio,
            'fin'         => $fin,
            'tramos'      => $tramos,
            'hay_datos'   => collect($tramos)->sum('pagos') > 0,
            'torta'       => $this->ingresosPorCurso($moneda, $inicio, $fin),
        ];
    }

    /**
     * Gráfico «Ingresos cobrados por curso»: importe cobrado en el período y la moneda,
     * repartido entre los cursos de cada venta en proporción al importe de sus líneas.
     *
     * Los colores se asignan por curso según su ingreso histórico en la moneda (no según el
     * período), para que un curso conserve su color al cambiar el filtro de fechas. Con más de
     * 8 cursos, los que quedan fuera de los 7 primeros se agrupan en «Otros cursos».
     */
    private function ingresosPorCurso(string $moneda, Carbon $inicio, Carbon $fin): array
    {
        $distribucion = new DistribucionIngresosPorCurso();
        $finExclusivo = $fin->copy()->addDay();

        $historico = [];
        $periodo = [];
        $nombres = [];
        $total = '0.00';

        Pago::query()
            ->where('estado', 'aprobado')
            ->where('moneda', $moneda)
            ->with('venta.detalles.programa')
            ->lazyById(200)
            ->each(function (Pago $pago) use ($distribucion, $moneda, $inicio, $finExclusivo, &$historico, &$periodo, &$nombres, &$total) {
                $detalles = $pago->venta?->detalles ?? collect();
                $lineas = $detalles->map(function (VentaDetalle $d) use (&$nombres) {
                    $programaId = $d->programa !== null ? (string) $d->programa->getKey() : null;
                    if ($programaId !== null) {
                        $nombres[$programaId] = $d->programa->nombre;
                    }

                    return ['programa_id' => $programaId, 'importe' => $this->importeLinea($d)];
                });

                $partes = $distribucion->repartir((string) $pago->getRawOriginal('monto'), $moneda, $lineas);
                $enPeriodo = $pago->fecha->gte($inicio) && $pago->fecha->lt($finExclusivo);
                if ($enPeriodo) {
                    $total = bcadd($total, (string) $pago->getRawOriginal('monto'), 2);
                }
                foreach ($partes as $clave => $importe) {
                    $historico[$clave] = bcadd($historico[$clave] ?? '0', $importe, 2);
                    if ($enPeriodo) {
                        $periodo[$clave] = bcadd($periodo[$clave] ?? '0', $importe, 2);
                    }
                }
            });

        // Color fijo por curso: ranking histórico (mayor ingreso primero; empate por ID)
        $cursos = array_values(array_filter(array_keys($historico), fn ($c) => $c !== DistribucionIngresosPorCurso::SIN_CURSO));
        usort($cursos, fn ($a, $b) => bccomp($historico[$b], $historico[$a], 2) ?: bccomp((string) $a, (string) $b));
        $conColor = count($cursos) <= count(self::COLORES_CURSO)
            ? $cursos
            : array_slice($cursos, 0, count(self::COLORES_CURSO) - 1);
        $colores = array_combine($conColor, array_slice(self::COLORES_CURSO, 0, count($conColor))) ?: [];

        // Porciones del período
        $porciones = [];
        $otros = '0.00';
        $sinCurso = '0.00';
        foreach ($periodo as $clave => $importe) {
            if (bccomp($importe, '0', 2) <= 0) {
                continue;
            }
            if ($clave === DistribucionIngresosPorCurso::SIN_CURSO) {
                $sinCurso = bcadd($sinCurso, $importe, 2);
            } elseif (isset($colores[$clave])) {
                $porciones[] = ['clave' => (string) $clave, 'nombre' => $nombres[$clave] ?? 'Curso ' . $clave, 'importe' => $importe, 'color' => $colores[$clave]];
            } else {
                $otros = bcadd($otros, $importe, 2);
            }
        }
        usort($porciones, fn ($a, $b) => bccomp($b['importe'], $a['importe'], 2) ?: strcmp($a['nombre'], $b['nombre']));
        if (bccomp($otros, '0', 2) > 0) {
            $porciones[] = ['clave' => self::OTROS_CURSOS, 'nombre' => 'Otros cursos', 'importe' => $otros, 'color' => self::COLOR_OTROS];
        }
        if (bccomp($sinCurso, '0', 2) > 0) {
            $porciones[] = ['clave' => DistribucionIngresosPorCurso::SIN_CURSO, 'nombre' => 'Sin curso identificado', 'importe' => $sinCurso, 'color' => self::COLOR_SIN_CURSO];
        }

        $suma = array_reduce($porciones, fn (string $acc, array $p) => bcadd($acc, $p['importe'], 2), '0.00');
        foreach ($porciones as &$porcion) {
            $porcion['porcentaje'] = bccomp($total, '0', 2) > 0 ? (float) bcdiv(bcmul($porcion['importe'], '100', 6), $total, 6) : 0.0;
        }
        unset($porcion);

        return [
            'total'     => $total,
            'suma'      => $suma,
            'cuadra'    => bccomp($suma, $total, 2) === 0,
            'porciones' => $porciones,
        ];
    }

    /** Importe final de la línea: `total` (columna generada) o, si no viene, cantidad × precio − descuento. */
    private function importeLinea(VentaDetalle $detalle): string
    {
        $total = $detalle->getRawOriginal('total');
        if ($total !== null && $total !== '') {
            return (string) $total;
        }

        return bcsub(
            bcmul((string) $detalle->cantidad, (string) $detalle->getRawOriginal('precio_unitario'), 2),
            (string) ($detalle->getRawOriginal('descuento') ?? '0'),
            2
        );
    }

    /** Fecha (día) del primer o último pago aprobado que coincide con el filtro. */
    private function fechaExtrema(\Closure $aprobados, string $funcion): ?Carbon
    {
        $valor = $aprobados()->{$funcion}('fecha');

        return $valor !== null ? Fecha::local($valor)->startOfDay() : null;
    }
}
