<nav class="acc-tabs" aria-label="Secciones de gestión de accesos">
    <a href="{{ route('accesos.index') }}" class="acc-tab admin-focus"
       @if (request()->routeIs('accesos.index')) aria-current="page" @endif>
        <x-icon name="key" class="w-4 h-4" /> Accesos
        <span class="acc-contador tabular-nums">{{ number_format($totales['total'] ?? 0, 0, ',', '.') }}</span>
    </a>
    <a href="{{ route('accesos.problemas') }}" class="acc-tab admin-focus" id="tab-problemas"
       @if (request()->routeIs('accesos.problemas')) aria-current="page" @endif>
        <x-icon name="exclamation-triangle" class="w-4 h-4" /> Requiere atención
        <span class="acc-contador tabular-nums {{ ($totales['problemas'] ?? 0) > 0 ? 'alerta' : '' }}" data-problemas="{{ $totales['problemas'] ?? 0 }}">{{ number_format($totales['problemas'] ?? 0, 0, ',', '.') }}</span>
    </a>
    <a href="{{ route('accesos.historial') }}" class="acc-tab admin-focus"
       @if (request()->routeIs('accesos.historial')) aria-current="page" @endif>
        <x-icon name="clock" class="w-4 h-4" /> Historial
    </a>
</nav>
