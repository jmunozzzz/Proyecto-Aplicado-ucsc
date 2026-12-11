{{-- Barras horizontales de una serie. Variables: $filas (list de [etiqueta, codigo?, valor|null, titulo]),
     $max (fin del eje), $ticks (marcas del eje) y $num (formateador) de la vista que lo incluye. --}}
<div class="ecb" role="list">
    @foreach ($filas as $f)
        @php $pct = $f['valor'] !== null ? max(0, min(100, $f['valor'] / $max * 100)) : null; @endphp
        <div class="ecb-fila" role="listitem">
            <span class="ecb-etq" title="{{ $f['titulo'] }}">@if (! empty($f['codigo']))<small>{{ $f['codigo'] }}</small>@endif{{ $f['etiqueta'] }}</span>
            <div class="ecb-pista" title="{{ $f['titulo'] }}">
                @foreach ($ticks as $t)
                    <span class="ecb-grid" style="left: {{ $t / $max * 100 }}%" aria-hidden="true"></span>
                @endforeach
                @if ($pct !== null)
                    <span class="ecb-barra" style="width: {{ $pct }}%" aria-hidden="true"></span>
                    <span class="ecb-valor" style="left: {{ $pct }}%">{{ $num($f['valor']) }}</span>
                @else
                    <span class="ecb-valor" style="left: 0">— <span class="text-slate-500">(menos de {{ $minimo }})</span></span>
                @endif
            </div>
        </div>
    @endforeach
    <span aria-hidden="true"></span>
    <div class="ecb-eje" aria-hidden="true">
        @foreach ($ticks as $t)
            <span style="left: {{ $t / $max * 100 }}%">{{ $t }}</span>
        @endforeach
    </div>
</div>
