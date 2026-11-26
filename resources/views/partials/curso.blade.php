@php
    // Curso online en Systeme.io (config/landing.php → SYSTEME_URL_COMPRA / SYSTEME_PRECIO_TEXTO en .env)
    $curso = config('landing.curso');
    $urlCompra = $curso['url_compra'] ?? null;
    $compraLista = is_string($urlCompra) && str_starts_with($urlCompra, 'https://');
    // UTM para identificar en Systeme.io las ventas que vienen de la landing
    $enlaceCompra = $compraLista
        ? $urlCompra . (str_contains($urlCompra, '?') ? '&' : '?') . http_build_query(['utm_source' => 'landing', 'utm_medium' => 'web', 'utm_campaign' => 'curso-online'])
        : null;
    $precio = trim((string) ($curso['precio'] ?? ''));

    $incluye = [
        ['titulo' => 'Las tres etapas del programa', 'texto' => 'El Analista, El Gobernador y El Estratega, organizadas por semanas.'],
        ['titulo' => 'Plataforma académica propia', 'texto' => 'Lecciones, materiales y avance en un mismo lugar, a tu ritmo.'],
        ['titulo' => 'Herramientas aplicables', 'texto' => 'Matriz RACI, feedback SBI, protocolos de comunicación y KPIs para usar desde la primera semana.'],
    ];
@endphp

{{-- ═══ Enganche: compra del curso online en Systeme.io ═══ --}}
<section id="curso" class="relative overflow-hidden text-white py-24 lg:py-28"
         style="background: radial-gradient(ellipse 60% 120% at 85% 50%, #0D3F8C 0%, #0A2C62 40%, #08193A 75%, #050E1C 100%);">
    <div class="pointer-events-none absolute inset-0 opacity-50" aria-hidden="true"
         style="background: linear-gradient(115deg, transparent 0 55%, rgba(60,198,216,.10) 55.2%, transparent 68%);"></div>

    <div class="relative max-w-7xl mx-auto px-5 lg:px-10 grid lg:grid-cols-12 gap-12 lg:gap-16 items-center">

        <div class="lg:col-span-7 fade-in-up">
            <p class="eyebrow text-cian-400">Curso online · Acceso individual</p>
            <h2 class="mt-5 font-sans font-extrabold tracking-[-0.025em] leading-[1.05] text-[2.4rem] sm:text-5xl lg:text-[3.4rem]">
                Empieza hoy tu<br><span class="text-cian-400">{{ $curso['nombre'] }}</span>
            </h2>
            <p class="mt-6 max-w-prose-ed text-slate-200 text-lg leading-relaxed">
                Si lideras un equipo y quieres aplicar el método por tu cuenta, el programa está disponible como curso online:
                el mismo recorrido que trabajamos con las empresas, en la plataforma académica de NeuroManagement.
            </p>

            <ul class="mt-10 space-y-6 max-w-prose-ed">
                @foreach ($incluye as $item)
                    <li class="flex gap-4">
                        <span class="mt-1 w-6 h-6 shrink-0 rounded-full bg-cian-400/15 text-cian-400 flex items-center justify-center">
                            <x-icon name="check-circle" class="w-4 h-4" />
                        </span>
                        <span>
                            <span class="block font-semibold text-white">{{ $item['titulo'] }}</span>
                            <span class="block mt-1 text-slate-300 text-[0.95rem] leading-relaxed">{{ $item['texto'] }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>

        {{-- Tarjeta de compra --}}
        <div class="lg:col-span-5 fade-in-up fade-delay-1">
            <div class="bg-white text-navy-900 rounded-lg p-8 sm:p-10 shadow-[0_30px_60px_-30px_rgba(0,0,0,.7)]">
                <p class="text-xs font-semibold tracking-[0.16em] uppercase text-cian-600">Programa online</p>
                <p class="mt-3 font-sans font-extrabold text-3xl tracking-[-0.02em]">{{ $curso['nombre'] }}<sup class="text-[0.45em] font-semibold align-super">®</sup></p>
                <p class="mt-2 text-slate-600">90 días de transformación organizacional</p>

                @if ($precio !== '')
                    <p class="mt-8 pt-6 border-t border-slate-200">
                        <span class="block text-xs font-semibold tracking-[0.16em] uppercase text-slate-500">Inversión</span>
                        <span class="block mt-1 font-sans font-extrabold text-[2.1rem] tracking-[-0.02em]">{{ $precio }}</span>
                    </p>
                @endif

                @if ($compraLista)
                    <a href="{{ $enlaceCompra }}" id="curso-comprar" rel="noopener"
                       class="mt-8 w-full inline-flex items-center justify-center gap-2.5 bg-cian-400 hover:bg-cian-300 text-navy-950 font-semibold text-base px-6 py-4 rounded-md transition-colors">
                        Comprar el curso
                        <x-icon name="arrow-right" class="w-4 h-4" />
                    </a>
                    <p class="mt-3 flex items-center justify-center gap-1.5 text-xs text-slate-500">
                        <x-icon name="lock" class="w-3.5 h-3.5" />
                        Pago seguro en la plataforma Systeme.io
                    </p>
                @else
                    {{-- Sin SYSTEME_URL_COMPRA en .env: no se muestra el botón de compra --}}
                    <a href="#contacto"
                       class="mt-8 w-full inline-flex items-center justify-center gap-2.5 bg-navy-900 hover:bg-navy-700 text-white font-semibold text-base px-6 py-4 rounded-md transition-colors">
                        Consultar inscripción
                    </a>
                    @if (app()->environment('local'))
                        <p class="mt-3 text-xs text-slate-500 border-l-2 border-cian-500 pl-3">
                            Entorno local: falta configurar <code>SYSTEME_URL_COMPRA</code> en <code>.env</code> para mostrar «Comprar el curso».
                        </p>
                    @endif
                @endif

                <p class="mt-8 pt-6 border-t border-slate-200 text-sm text-slate-600">
                    ¿Es para tu empresa o tu equipo directivo?
                    <a href="#contacto" class="font-semibold text-cian-600 hover:underline">Agenda un diagnóstico ejecutivo</a>
                </p>
            </div>
        </div>
    </div>
</section>
