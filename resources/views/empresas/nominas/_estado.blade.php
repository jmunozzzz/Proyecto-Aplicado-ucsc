{{-- Estado de una carga: punto de color + texto --}}
@php
    $clase = match ($carga->estado) {
        'completada'             => 'activo',
        'completada_con_errores' => 'negociacion',
        'fallida'                => 'perdida',
        'en_cola', 'procesando'  => 'propuesta',
        'previsualizada'         => 'prospecto',
        default                  => 'inactivo',
    };
@endphp
<span class="badge badge-{{ $clase }}" data-estado-carga="{{ $carga->estado }}">{{ $carga->estadoLabel() }}</span>
