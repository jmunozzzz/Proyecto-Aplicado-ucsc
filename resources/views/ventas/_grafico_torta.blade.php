{{--
    Gráfico de torta «Ingresos cobrados por curso» (SVG, sin librerías).
    Parámetros:
      $id      identificador único del gráfico
      $titulo  título visible (h2)
      $torta   ['total', 'porciones' => [{clave, nombre, importe, porcentaje, color}]]
      $moneda  código ISO de la moneda
--}}
@php
    $decimales = \App\Support\Dinero::sinDecimales($moneda) ? 0 : 2;
    $fmtImporte = fn ($v) => number_format((float) $v, $decimales, ',', '.') . ' ' . $moneda;
    $fmtPct = fn (float $p) => number_format($p, 1, ',', '.') . ' %';
    $porciones = $torta['porciones'];
    $hayIngresos = bccomp($torta['total'], '0', 2) > 0 && count($porciones) > 0;

    // Geometría: porciones en sentido horario desde las 12, con el ángulo según el porcentaje.
    $c = 100; $r = 96;
    $punto = fn (float $frac) => [
        round($c + $r * sin(2 * M_PI * $frac), 3),
        round($c - $r * cos(2 * M_PI * $frac), 3),
    ];
    $acumulado = 0.0;
    foreach ($porciones as $i => $p) {
        $desde = $acumulado;
        $acumulado += $p['porcentaje'] / 100;
        [$x1, $y1] = $punto($desde);
        [$x2, $y2] = $punto(min($acumulado, 1));
        $grande = ($acumulado - $desde) > 0.5 ? 1 : 0;
        $porciones[$i]['path'] = "M{$c},{$c} L{$x1},{$y1} A{$r},{$r} 0 {$grande} 1 {$x2},{$y2} Z";
    }
@endphp
<figure class="panel p-4 sm:p-5 min-w-0 flex flex-col" aria-labelledby="{{ $id }}-titulo">
    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
        <h2 id="{{ $id }}-titulo" class="text-sm font-semibold text-white">{{ $titulo }}</h2>
        @if ($hayIngresos)
            <p class="text-xs text-slate-400">Total <span class="text-slate-200 font-medium tabular-nums" data-torta-total>{{ $fmtImporte($torta['total']) }}</span></p>
        @endif
    </div>

    @if (! $hayIngresos)
        <div class="flex-1 flex items-center justify-center py-14" role="status">
            <p class="text-sm text-slate-300">Sin ingresos para este período</p>
        </div>
    @else
        <div class="torta mt-4 flex flex-col sm:flex-row items-center gap-5" data-torta>
            <svg viewBox="0 0 200 200" class="torta-svg w-40 h-40 sm:w-44 sm:h-44 shrink-0" role="group"
                 aria-label="{{ $titulo }}">
                @foreach ($porciones as $p)
                    @php $etiqueta = $p['nombre'] . ': ' . $fmtImporte($p['importe']) . ' (' . $fmtPct($p['porcentaje']) . ')'; @endphp
                    @if (count($porciones) === 1)
                        <circle cx="100" cy="100" r="96" fill="{{ $p['color'] }}" class="torta-slice" tabindex="0" role="img"
                                aria-label="{{ $etiqueta }}" data-tip-label="{{ $p['nombre'] }}"
                                data-tip-valor="{{ $fmtImporte($p['importe']) }} · {{ $fmtPct($p['porcentaje']) }}"></circle>
                    @else
                        <path d="{{ $p['path'] }}" fill="{{ $p['color'] }}" class="torta-slice" tabindex="0" role="img"
                              aria-label="{{ $etiqueta }}" data-tip-label="{{ $p['nombre'] }}"
                              data-tip-valor="{{ $fmtImporte($p['importe']) }} · {{ $fmtPct($p['porcentaje']) }}"></path>
                    @endif
                @endforeach
            </svg>

            {{-- Leyenda: nombre, importe y porcentaje de cada porción (la identidad no depende solo del color) --}}
            <ul class="torta-leyenda w-full min-w-0 space-y-2" aria-label="Leyenda: {{ $titulo }}">
                @foreach ($porciones as $p)
                    <li class="flex items-start gap-2.5 text-sm" data-porcion="{{ $p['clave'] }}">
                        <span class="mt-1 w-2.5 h-2.5 rounded-sm shrink-0" style="background: {{ $p['color'] }}" aria-hidden="true"></span>
                        <span class="flex-1 min-w-0 text-slate-200 leading-snug">{{ $p['nombre'] }}</span>
                        <span class="shrink-0 text-right tabular-nums leading-snug">
                            <span class="text-slate-200">{{ $fmtImporte($p['importe']) }}</span>
                            <span class="block text-xs text-slate-400">{{ $fmtPct($p['porcentaje']) }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>

            <div class="chart-tip" aria-hidden="true" hidden>
                <strong class="chart-tip-valor"></strong>
                <span class="chart-tip-label"></span>
            </div>
        </div>
    @endif

    <p class="mt-4 text-xs text-slate-400">Distribución proporcional según los importes de la venta.</p>
</figure>
