@php
    $ordenActual = request('sort', 'fecha_inicio');
    $direccionActual = request('dir', $ordenActual === 'fecha_inicio' ? 'desc' : 'asc');
    $activo = $ordenActual === $col;
    $nuevaDireccion = ($activo && $direccionActual === 'asc') ? 'desc' : 'asc';
@endphp
<a href="{{ route('cohortes.index', array_merge(request()->except(['sort', 'dir', 'page']), ['sort' => $col, 'dir' => $nuevaDireccion])) }}"
   class="admin-focus {{ $activo ? ($direccionActual === 'asc' ? 'sort-asc text-nm-cyan' : 'sort-desc text-nm-cyan') : '' }}">
    {{ $label }}
</a>
