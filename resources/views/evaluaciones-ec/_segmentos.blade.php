{{-- Barra segmentada de una distribución por tramos (de menor a mayor). Variables: $tramos, $aria, $personas. --}}
<div class="ecs" role="img" aria-label="{{ $aria }}: {{ collect($tramos)->map(fn ($t) => $t['nombre'] . ' ' . $t['cantidad'])->implode(', ') }}">
    @foreach ($tramos as $i => $t)
        @if ($t['cantidad'] > 0)
            <span class="ecs-seg ec-t{{ $i + 1 }}" style="flex: {{ $t['cantidad'] }} 1 0"
                  title="{{ $t['nombre'] }}: {{ $personas($t['cantidad']) }} ({{ number_format($t['porcentaje'], 0, ',', '.') }} %)"></span>
        @endif
    @endforeach
</div>
