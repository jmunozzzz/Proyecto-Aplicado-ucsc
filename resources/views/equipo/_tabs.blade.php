<nav class="acc-tabs" aria-label="Secciones de equipo y permisos">
    <a href="{{ route('equipo.index') }}" class="acc-tab admin-focus"
       @if (request()->routeIs('equipo.index', 'equipo.show', 'equipo.create')) aria-current="page" @endif>
        <x-icon name="users" class="w-4 h-4" /> Equipo
        <span class="acc-contador tabular-nums">{{ $totales['total'] ?? 0 }}</span>
    </a>
    <a href="{{ route('equipo.permisos') }}" class="acc-tab admin-focus"
       @if (request()->routeIs('equipo.permisos')) aria-current="page" @endif>
        <x-icon name="shield-check" class="w-4 h-4" /> Permisos
    </a>
</nav>
