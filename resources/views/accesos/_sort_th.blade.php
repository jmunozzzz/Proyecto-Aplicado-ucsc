@php
    $ordenActual = request('sort', 'fecha');
    $direccionActual = request('dir', 'desc');
    $activo = $ordenActual === $col;
    $nuevaDireccion = ($activo && $direccionActual === 'asc') ? 'desc' : 'asc';
@endphp
<a href="{{ route('accesos.index', array_merge(request()->except(['sort', 'dir', 'page']), ['sort' => $col, 'dir' => $nuevaDireccion])) }}"
   class="admin-focus {{ $activo ? ($direccionActual === 'asc' ? 'sort-asc text-nm-cyan' : 'sort-desc text-nm-cyan') : '' }}">
    {{ $label }}
</a>
