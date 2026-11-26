@php
    // Las tres etapas del programa, en el orden de la metodología (Mes 1 → Mes 3)
    $modulosHero = [
        ['rol' => 'El Analista',   'texto' => 'Análisis y toma de decisiones', 'icono' => 'analista'],
        ['rol' => 'El Gobernador', 'texto' => 'Liderazgo y gestión de equipos', 'icono' => 'gobernador'],
        ['rol' => 'El Estratega',  'texto' => 'Planificación y ejecución estratégica', 'icono' => 'estratega'],
    ];
    // Foto: public/images/jorge/retrato-hero.jpg (1269×1240, fondo azul). Se escala por altura, sin deformar.
@endphp

{{-- ═══ Hero B2B — Programa insignia «Evolución Consciente» ═══ --}}
<section id="hero" class="relative overflow-hidden pt-[4.5rem] text-white"
         style="background: radial-gradient(ellipse 70% 90% at 78% 45%, #0D3F8C 0%, #0A2C62 38%, #08193A 68%, #050E1C 100%);">

    {{-- Haz diagonal sutil --}}
    <div class="pointer-events-none absolute inset-0 opacity-60" aria-hidden="true"
         style="background: linear-gradient(115deg, transparent 0 46%, rgba(60,198,216,.10) 46.2%, transparent 58%);"></div>

    <div class="relative max-w-7xl xl:max-w-none mx-auto px-5 lg:px-10 xl:px-[5vw]">
        <div class="xl:min-h-[47rem] 2xl:min-h-[50rem] xl:flex xl:flex-col pt-12 pb-10 sm:pt-16 xl:pt-14 xl:pb-8">

            {{-- ── Texto ── --}}
            <div class="relative z-10 xl:max-w-[36rem] 2xl:max-w-[40rem]">
                <div class="flex flex-wrap xl:flex-nowrap items-center gap-x-4 gap-y-3 text-[0.7rem] sm:text-xs font-semibold tracking-[0.18em] xl:tracking-[0.14em] 2xl:tracking-[0.18em] uppercase fade-in-up">
                    <span class="inline-flex items-center gap-3 text-slate-200 whitespace-nowrap">
                        <span class="w-8 h-px bg-cian-400" aria-hidden="true"></span>
                        Transformación organizacional
                    </span>
                    <span class="hidden sm:block w-px h-4 bg-white/25" aria-hidden="true"></span>
                    <span class="inline-flex items-center gap-4 normal-case tracking-normal text-sm font-semibold">
                        <span class="inline-flex items-center gap-2">
                            {{-- Bandera de Chile --}}
                            <svg class="w-6 h-4 rounded-[2px] shadow-sm" viewBox="0 0 30 20" aria-hidden="true">
                                <rect width="30" height="20" fill="#D52B1E"/><rect width="30" height="10" fill="#fff"/><rect width="10" height="10" fill="#0039A6"/>
                                <polygon fill="#fff" points="5,2.2 5.9,4.6 8.4,4.6 6.4,6.1 7.1,8.5 5,7.1 2.9,8.5 3.6,6.1 1.6,4.6 4.1,4.6"/>
                            </svg>
                            Chile
                        </span>
                        <span class="w-px h-4 bg-white/25" aria-hidden="true"></span>
                        <span class="inline-flex items-center gap-2">
                            {{-- Bandera de Argentina (versión de ornato, sin sol) --}}
                            <svg class="w-6 h-4 rounded-[2px] shadow-sm" viewBox="0 0 30 20" aria-hidden="true">
                                <rect width="30" height="20" fill="#74ACDF"/><rect y="6.67" width="30" height="6.66" fill="#fff"/>
                            </svg>
                            Argentina
                        </span>
                    </span>
                </div>

                <h1 class="mt-8 fade-in-up fade-delay-1">
                    <span class="block font-sans font-extrabold tracking-[-0.03em] leading-[0.98] text-[3.1rem] sm:text-[4.2rem] xl:text-[4.25rem] 2xl:text-[5rem]">
                        Evolución Consciente<sup class="text-[0.32em] font-semibold align-super ml-0.5">®</sup>
                    </span>
                    <span class="mt-5 flex gap-3 sm:gap-4 font-sans font-bold text-cian-400 tracking-[-0.015em] leading-[1.1] text-[1.6rem] sm:text-[2.1rem] xl:text-[2.1rem] 2xl:text-[2.5rem]">
                        <span class="font-light text-cian-400 -skew-x-12" aria-hidden="true">/</span>
                        <span>90 días de transformación organizacional</span>
                    </span>
                </h1>

                <p class="mt-6 max-w-[33rem] text-slate-200 text-lg leading-relaxed fade-in-up fade-delay-2">
                    Desarrollamos líderes autónomos, equipos con criterio y organizaciones preparadas para sostener su crecimiento.
                </p>

                {{-- Las tres etapas --}}
                <ul class="mt-9 grid grid-cols-1 sm:grid-cols-3 gap-5 sm:gap-0 sm:divide-x sm:divide-white/15 fade-in-up fade-delay-2" aria-label="Etapas del programa">
                    @foreach ($modulosHero as $i => $m)
                        <li class="flex gap-3 {{ $i > 0 ? 'sm:pl-5' : '' }} {{ $i < 2 ? 'sm:pr-5' : '' }}">
                            <span class="text-cian-400 shrink-0 mt-0.5">
                                @if ($m['icono'] === 'analista')
                                    <x-icon name="chart-bar" class="w-7 h-7" />
                                @elseif ($m['icono'] === 'gobernador')
                                    <x-icon name="user-group" class="w-7 h-7" />
                                @else
                                    <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                        <circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5.5"/><circle cx="12" cy="12" r="2"/>
                                        <path stroke-linecap="round" d="M12 12l7-7m0 0h-3m3 0v3"/>
                                    </svg>
                                @endif
                            </span>
                            <span>
                                <span class="block font-semibold text-white text-[0.95rem]">{{ $m['rol'] }}</span>
                                <span class="block mt-0.5 text-slate-300 text-[0.8rem] leading-snug">{{ $m['texto'] }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>

                <div class="mt-10 flex flex-col sm:flex-row gap-3 sm:gap-4 fade-in-up fade-delay-3">
                    <a href="#contacto"
                       class="inline-flex whitespace-nowrap items-center justify-center gap-2.5 bg-cian-400 hover:bg-cian-300 text-navy-950 font-semibold px-6 xl:px-5 2xl:px-6 py-4 rounded-md transition-colors">
                        <x-icon name="calendar" class="w-5 h-5" />
                        Agendar Diagnóstico Ejecutivo
                        <x-icon name="arrow-right" class="w-4 h-4" />
                    </a>
                    <a href="#metodologia"
                       class="inline-flex whitespace-nowrap items-center justify-center gap-2.5 border border-white/70 hover:bg-white/10 text-white font-semibold px-6 xl:px-5 2xl:px-6 py-4 rounded-md transition-colors">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                            <circle cx="12" cy="12" r="9"/><path stroke-linejoin="round" d="M10 8.8v6.4l5.2-3.2-5.2-3.2Z"/>
                        </svg>
                        Conocer la metodología
                    </a>
                </div>
            </div>

            {{-- ── Retrato (móvil y tablet: debajo del texto) ── --}}
            <figure class="xl:hidden relative mt-12 -mx-5 sm:mx-auto sm:max-w-lg">
                <img src="{{ asset('images/jorge/retrato-hero.jpg') }}" width="1269" height="1240"
                     class="block w-full h-auto"
                     style="-webkit-mask-image: linear-gradient(to bottom, #000 70%, transparent); mask-image: linear-gradient(to bottom, #000 70%, transparent);"
                     alt="Jorge Vargas Fara, de traje azul y brazos cruzados, sonríe frente a un fondo azul de oficina.">
                <figcaption class="absolute left-5 sm:left-0 bottom-2">
                    <span class="flex gap-3 items-start">
                        <span class="text-cian-400 text-3xl font-light -skew-x-12 leading-none" aria-hidden="true">/</span>
                        <span>
                            <span class="block font-extrabold italic text-2xl leading-tight">Jorge Vargas Fara</span>
                            <span class="block text-slate-200 text-sm mt-1">Estratega Organizacional &amp; Director Externo</span>
                        </span>
                    </span>
                </figcaption>
            </figure>
            <p class="xl:hidden mt-6 text-center text-sm text-slate-300">
                Personas <span class="text-cian-400 mx-1.5">•</span> Estrategia <span class="text-cian-400 mx-1.5">•</span> Resultados
            </p>

            {{-- ── Empresas que confían (logos de config/landing.php) ── --}}
            <div class="relative z-10 mt-12 xl:mt-auto bg-white text-navy-900 rounded-lg shadow-[0_20px_50px_-20px_rgba(0,0,0,.6)]
                        px-6 py-6 lg:py-5 flex flex-col lg:flex-row lg:items-center gap-6 lg:gap-0 fade-in-up fade-delay-3">
                <p class="flex items-center gap-3 shrink-0 lg:pr-8 font-semibold text-[1.05rem] leading-tight">
                    <span class="w-[3px] h-10 bg-cian-400 rounded-full" aria-hidden="true"></span>
                    <span>Empresas que<br class="hidden lg:block"> confían en nosotros</span>
                </p>
                <ul class="grid grid-cols-2 xs:grid-cols-3 sm:grid-cols-5 lg:flex lg:flex-1 items-center gap-y-6 lg:border-l border-slate-200 [&>li:last-child:nth-child(odd)]:col-span-2 xs:[&>li:last-child:nth-child(odd)]:col-span-1" aria-label="Empresas clientes">
                    @foreach (config('landing.clientes') as $i => $cliente)
                        <li class="flex justify-center items-center lg:flex-1 px-3 lg:px-5 {{ $i > 0 ? 'lg:border-l border-slate-200' : '' }}">
                            <img src="{{ asset('images/clientes/' . $cliente['archivo']) }}" alt="{{ $cliente['nombre'] }}"
                                 loading="lazy" class="{{ $cliente['alto'] }} w-auto max-w-[8.5rem] object-contain opacity-90">
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

        {{-- ── Retrato y firma (escritorio amplio) ── --}}
        <div class="hidden xl:block absolute inset-0 pointer-events-none">
            <img src="{{ asset('images/jorge/retrato-hero.jpg') }}" width="1269" height="1240"
                 fetchpriority="high"
                 class="absolute bottom-[3rem] left-[72%] 2xl:left-[67%] -translate-x-1/2 h-[38rem] 2xl:h-[44rem] w-auto max-w-none"
                 style="-webkit-mask-image: linear-gradient(to right, transparent 0, #000 18%, #000 82%, transparent 100%), linear-gradient(to bottom, transparent 0, #000 14%); -webkit-mask-composite: source-in; mask-image: linear-gradient(to right, transparent 0, #000 18%, #000 82%, transparent 100%), linear-gradient(to bottom, transparent 0, #000 14%); mask-composite: intersect;"
                 alt="Jorge Vargas Fara, de traje azul y brazos cruzados, sonríe frente a un fondo azul de oficina.">

            <div class="absolute right-[3vw] top-[24%] w-[14rem]">
                <p class="flex gap-3 items-start">
                    <span class="text-cian-400 text-5xl font-light -skew-x-12 leading-none" aria-hidden="true">/</span>
                    <span>
                        <span class="block font-extrabold italic text-[1.85rem] leading-[1.05] tracking-[-0.01em]">Jorge<br>Vargas Fara</span>
                        <span class="block text-slate-200 text-[0.95rem] mt-3 leading-snug">Estratega Organizacional<br>&amp; Director Externo</span>
                    </span>
                </p>
            </div>

            <div class="absolute right-[3vw] bottom-[10.5rem] text-right">
                <span class="inline-block w-14 h-[3px] bg-cian-400 mb-4" aria-hidden="true"></span>
                <p class="text-sm text-slate-200">
                    Personas <span class="text-cian-400 mx-1.5">•</span> Estrategia <span class="text-cian-400 mx-1.5">•</span> Resultados
                </p>
            </div>
        </div>
    </div>
</section>
