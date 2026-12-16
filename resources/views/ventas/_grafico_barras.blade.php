{{--
    Gráfico de barras de una sola serie (HTML/CSS, sin librerías).
    Parámetros:
      $id       identificador único del gráfico
      $titulo   título visible (h2)
      $tramos   lista de tramos [{etiqueta, detalle, importe, pagos}] con los ceros ya incluidos
      $campo    'importe' | 'pagos'
      $moneda   código ISO de la moneda del gráfico
--}}
@php
    $esImporte = $campo === 'importe';
    $decimales = \App\Support\Dinero::sinDecimales($moneda) ? 0 : 2;
    $valores = array_map(fn ($t) => (float) $t[$campo], $tramos);
    $maximo = max($valores ?: [0]);

    // Escala con 4 intervalos: «redonda» para importes; paso entero mínimo para cantidades.
    if (! $esImporte) {
        $tope = max(1, (int) ceil($maximo / 4)) * 4;
    } elseif ($maximo <= 0) {
        $tope = 1;
    } else {
        $exp = 10 ** floor(log10($maximo));
        $f = $maximo / $exp;
        $tope = ($f <= 1 ? 1 : ($f <= 2 ? 2 : ($f <= 2.5 ? 2.5 : ($f <= 5 ? 5 : 10)))) * $exp;
    }
    $paso = $tope / 4;
    $ticks = array_map(fn ($i) => $paso * $i, range(0, 4));

    $sinCeroFinal = fn (string $s) => preg_replace('/,0+$/', '', $s);
    $formatoTick = function (float $v) use ($esImporte, $decimales, $sinCeroFinal) {
        if (! $esImporte) {
            return number_format($v, 0, ',', '.');
        }
        if ($v >= 1_000_000) {
            return $sinCeroFinal(number_format($v / 1_000_000, 1, ',', '.')) . 'M';
        }
        if ($v >= 10_000) {
            return $sinCeroFinal(number_format($v / 1_000, 1, ',', '.')) . 'K';
        }

        return $sinCeroFinal(number_format($v, $decimales, ',', '.'));
    };
    $formatoValor = fn (float $v) => $esImporte
        ? number_format($v, $decimales, ',', '.') . ' ' . $moneda
        : number_format($v, 0, ',', '.') . ' ' . ($v == 1 ? 'pago' : 'pagos');

    // Etiquetas del eje X: como máximo ~8 visibles para que no se encimen
    $n = count($tramos);
    $saltoEtiqueta = max(1, (int) ceil($n / 8));
@endphp
<figure class="panel p-4 sm:p-5 min-w-0" aria-labelledby="{{ $id }}-titulo">
    <h2 id="{{ $id }}-titulo" class="text-sm font-semibold text-white">{{ $titulo }}</h2>

    <div class="chart mt-4" data-chart>
        <div class="chart-plot">
            @foreach ($ticks as $t)
                <div class="chart-grid {{ $loop->first ? 'is-base' : '' }}" style="bottom: {{ $t / $tope * 100 }}%" aria-hidden="true">
                    <span class="chart-tick">{{ $formatoTick($t) }}</span>
                </div>
            @endforeach

            <div class="chart-bars">
                @foreach ($tramos as $tramo)
                    @php $v = (float) $tramo[$campo]; @endphp
                    <div class="chart-slot" tabindex="0" role="img"
                         aria-label="{{ $tramo['detalle'] }}: {{ $formatoValor($v) }}"
                         data-tip-label="{{ $tramo['detalle'] }}" data-tip-valor="{{ $formatoValor($v) }}">
                        <span class="chart-bar" style="height: {{ $v > 0 ? max(1.5, $v / $tope * 100) : 0 }}%"></span>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="chart-xlabels" aria-hidden="true">
            @foreach ($tramos as $i => $tramo)
                @php
                    $conEtiqueta = $i % $saltoEtiqueta === 0;
                    // En pantallas angostas se oculta una de cada dos etiquetas (clase is-sec)
                    $secundaria = $conEtiqueta && $n > 8 && intdiv($i, $saltoEtiqueta) % 2 === 1;
                @endphp
                <span class="{{ $secundaria ? 'is-sec' : '' }}">{{ $conEtiqueta ? $tramo['etiqueta'] : '' }}</span>
            @endforeach
        </div>

        <div class="chart-tip" aria-hidden="true" hidden>
            <strong class="chart-tip-valor"></strong>
            <span class="chart-tip-label"></span>
        </div>
    </div>

    {{-- Vista de tabla para lectores de pantalla --}}
    <table class="sr-only">
        <caption>{{ $titulo }}</caption>
        <thead><tr><th scope="col">Período</th><th scope="col">{{ $esImporte ? 'Importe cobrado' : 'Pagos aprobados' }}</th></tr></thead>
        <tbody>
            @foreach ($tramos as $tramo)
                <tr><th scope="row">{{ $tramo['detalle'] }}</th><td>{{ $formatoValor((float) $tramo[$campo]) }}</td></tr>
            @endforeach
        </tbody>
    </table>
</figure>
