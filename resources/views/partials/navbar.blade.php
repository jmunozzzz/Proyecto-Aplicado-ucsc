@php
    $enlacesNav = [
        ['href' => '#metodologia', 'label' => 'Metodología 90 Días'],
        ['href' => '#casos',       'label' => 'Casos y Resultados'],
        ['href' => '#trayectoria', 'label' => 'Trayectoria'],
        ['href' => '#curso',       'label' => 'Curso Online'],
    ];
    // Acceso único para Academia (alumnos), Portal de RRHH (empresas) y equipo interno
    $urlAcceso = auth()->check() ? route('dashboard') : route('login');
@endphp

<header id="navbar" class="fixed inset-x-0 top-0 z-50 bg-navy-950/95 backdrop-blur border-b border-white/10">
    <div class="max-w-7xl xl:max-w-none mx-auto px-5 lg:px-10 xl:px-[5vw] h-[4.5rem] flex items-center justify-between gap-5">

        <a href="{{ route('home') }}" class="shrink-0" aria-label="NeuroManagement — Inicio">
            <x-marca.logo variante="blanco" alto="h-6 sm:h-7" />
        </a>

        <nav class="hidden xl:flex items-center gap-5 2xl:gap-8 whitespace-nowrap" aria-label="Navegación principal">
            @foreach ($enlacesNav as $enlace)
                <a href="{{ $enlace['href'] }}" class="text-slate-200 hover:text-cian-400 text-[0.85rem] 2xl:text-[0.9rem] font-medium transition-colors">{{ $enlace['label'] }}</a>
            @endforeach
        </nav>

        <div class="flex items-center gap-2 sm:gap-3">
            <a href="#contacto"
               class="hidden sm:inline-flex whitespace-nowrap items-center gap-2 bg-cian-400 hover:bg-cian-300 text-navy-950 text-sm font-semibold
                      px-5 xl:px-4 2xl:px-5 py-3 rounded-md transition-colors">
                <x-icon name="calendar" class="w-4 h-4" />
                Agendar Diagnóstico Ejecutivo
            </a>
            {{-- Acceso único: Academia (alumnos), Portal de RRHH (empresas) y equipo interno --}}
            <a href="{{ $urlAcceso }}" id="nav-login-btn"
               class="hidden lg:inline-flex whitespace-nowrap items-center gap-2 border border-white/40 hover:border-cian-400 hover:text-cian-400 text-white text-sm font-semibold
                      px-5 xl:px-4 2xl:px-5 py-3 rounded-md transition-colors">
                <x-icon name="lock" class="w-4 h-4" />
                @auth Ir al panel @else <span class="xl:hidden 2xl:inline">Acceso&nbsp;</span>Academia / Portal @endauth
            </a>
            <button id="mobile-menu-btn" type="button"
                    class="xl:hidden p-2 -mr-2 text-white rounded-md hover:bg-white/10"
                    aria-label="Abrir menú" aria-controls="mobile-menu" aria-expanded="false">
                <x-icon name="bars" class="w-6 h-6" />
            </button>
        </div>
    </div>

    {{-- Menú móvil --}}
    <div id="mobile-menu" class="hidden xl:hidden border-t border-white/10 bg-navy-950">
        <nav class="max-w-7xl mx-auto px-5 py-3 flex flex-col" aria-label="Menú móvil">
            @foreach ($enlacesNav as $enlace)
                <a href="{{ $enlace['href'] }}" class="py-3.5 border-b border-white/10 text-slate-100 text-[0.95rem] font-medium">{{ $enlace['label'] }}</a>
            @endforeach
            <a href="{{ $urlAcceso }}" id="mobile-login-btn" class="py-3.5 text-slate-100 text-[0.95rem] font-medium inline-flex items-center gap-2">
                <x-icon name="lock" class="w-4 h-4 text-cian-400" />
                @auth Ir al panel @else Acceso Academia / Portal @endauth
            </a>
            <a href="#contacto" class="mt-2 mb-2 text-center bg-cian-400 text-navy-950 text-sm font-semibold px-5 py-3.5 rounded-md">
                Agendar Diagnóstico Ejecutivo
            </a>
        </nav>
    </div>
</header>
