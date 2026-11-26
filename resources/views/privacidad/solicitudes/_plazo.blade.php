{{-- Situación del plazo legal: texto + icono, nunca solo color --}}
@php
    $situacion = $solicitud->situacionPlazo();
    $dias = $solicitud->diasRestantes();
@endphp
<span class="plazo plazo-{{ $situacion }}" data-plazo="{{ $situacion }}">
    @switch($situacion)
        @case('vencida')
            <x-icon name="exclamation-triangle" class="w-4 h-4" /> Vencida hace {{ abs($dias) }} {{ abs($dias) === 1 ? 'día' : 'días' }}
            @break
        @case('por_vencer')
            <x-icon name="clock" class="w-4 h-4" /> {{ $dias === 0 ? 'Vence hoy' : 'Vence en ' . $dias . ($dias === 1 ? ' día' : ' días') }}
            @break
        @case('al_dia')
            Vence en {{ $dias }} días
            @break
        @default
            Cerrada
    @endswitch
</span>
