<nav class="ec-tabs" aria-label="Secciones de Evaluaciones EC">
    <a href="{{ route('evaluaciones-ec.panel', array_filter(['empresa' => request('empresa')])) }}" class="ec-tab admin-focus"
       @if (request()->routeIs('evaluaciones-ec.panel')) aria-current="page" @endif>
        <x-icon name="chart-bar" class="w-4 h-4" /> Panel ejecutivo
    </a>
    <a href="{{ route('evaluaciones-ec.index') }}" class="ec-tab admin-focus"
       @if (request()->routeIs('evaluaciones-ec.index')) aria-current="page" @endif>
        <x-icon name="arrow-path" class="w-4 h-4" /> Datos y sincronización
    </a>
    @if (request()->routeIs('evaluaciones-ec.vista-empresa'))
        <a href="{{ url()->current() }}" class="ec-tab admin-focus" aria-current="page">
            <x-icon name="eye" class="w-4 h-4" /> Vista de la empresa
        </a>
    @endif
</nav>
