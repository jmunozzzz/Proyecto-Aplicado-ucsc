@php
    /*
     * ── Logos de clientes ────────────────────────────────────────────────────────────
     * Publicar SOLO logos con autorización escrita del cliente.
     * La lista vive en config/landing.php (la usan también la franja de la portada).
     */
    $clientes = config('landing.clientes'); // definidos en config/landing.php (compartidos con la portada)
    $clientes = array_values(array_filter($clientes, fn ($c) => is_file(public_path('images/clientes/' . $c['archivo']))));

    /*
     * ── Casos empresariales ──────────────────────────────────────────────────────────
     * Solo casos con resultados verificables y autorización del cliente (o anonimizados por acuerdo).
     * Nada de cifras sin respaldo documental: si un resultado no tiene evidencia, se describe cualitativamente.
     * Imagen opcional: public/images/casos/{imagen} (foto real de la intervención, 4:3, mínimo 1200 px de ancho).
     * Ejemplo de entrada:
     *   ['sector' => 'Industria · Chile', 'titulo' => '...', 'contexto' => '...', 'intervencion' => '...',
     *    'resultados' => ['...', '...'], 'fuente' => 'Informe de cierre validado por gerencia (2026)', 'imagen' => 'caso-1.jpg'],
     */
    $casos = [];

    /*
     * ── Testimonios en video de clientes ─────────────────────────────────────────────
     * Archivos: public/videos/casos/{archivo}.mp4 (verticales 9:16). Nombre y cargo tomados del rótulo de cada video.
     * ACTIVO PENDIENTE: pósters public/videos/casos/{archivo}.jpg (mismo encuadre 9:16); mientras falten se usa un
     * cuadro del propio video. caso-1.mp4 pesa ~100 MB: conviene comprimirlo (≈10 MB) antes de publicar.
     */
    $videosClientes = [
        ['archivo' => 'caso-1', 'ancho' => 1080, 'alto' => 1920, 'cuadro' => '1',
         'nombre' => 'Equipo SONNE', 'cargo' => 'Testimonio del equipo', // ACTIVO PENDIENTE: nombre y cargo de quien habla
         'organizacion' => 'SONNE, Centro Médico y Terapéutico Infanto Juvenil',
         'etiqueta' => 'Testimonio en video de un integrante del equipo de SONNE, Centro Médico y Terapéutico Infanto Juvenil'],
        ['archivo' => 'caso-2', 'ancho' => 478, 'alto' => 850, 'cuadro' => '2',
         'nombre' => 'Claudio Fernández', 'cargo' => 'Terapeuta de parejas · SONNE',
         'organizacion' => 'SONNE, Centro Médico y Terapéutico Infanto Juvenil',
         'etiqueta' => 'Testimonio en video de Claudio Fernández, terapeuta de parejas de SONNE'],
        ['archivo' => 'caso-3', 'ancho' => 478, 'alto' => 850, 'cuadro' => '2',
         'nombre' => 'Karen Carrasco Montoya', 'cargo' => 'Coordinadora de operaciones · SONNE',
         'organizacion' => 'SONNE, Centro Médico y Terapéutico Infanto Juvenil',
         'etiqueta' => 'Testimonio en video de Karen Carrasco Montoya, coordinadora de operaciones de SONNE'],
    ];

    // Metodología de intervención (bloque «De la realidad organizacional a la transformación medible»)
    $fasesIntervencion = [
        ['icono' => 'diagnostico', 'titulo' => 'Diagnóstico inicial',
         'texto' => 'Identificamos las brechas de liderazgo, autonomía, comunicación y gestión que limitan el crecimiento de la organización.'],
        ['icono' => 'intervencion', 'titulo' => 'Intervención estratégica',
         'texto' => 'Desarrollamos las capacidades de los <strong class="font-semibold text-navy-900">mandos medios</strong> mediante nuestra <strong class="font-semibold text-navy-900">metodología C.L.E.</strong>, formación aplicada y <strong class="font-semibold text-navy-900">acompañamiento semanal</strong>.'],
        ['icono' => 'evolucion', 'titulo' => 'Evolución y resultados',
         'texto' => 'Evaluamos los avances, la aplicación de herramientas y el desarrollo de competencias mediante informes ejecutivos.'],
    ];

    // En desarrollo se muestran marcadores de posición para ver dónde van los activos pendientes
    $verMarcadores = app()->environment('local');
@endphp

<section id="casos" class="bg-white py-24 lg:py-32">
    <div class="max-w-7xl mx-auto px-5 lg:px-10">

        <div class="max-w-3xl fade-in-up">
            <p class="eyebrow text-cian-600">Casos y resultados</p>
            <h2 class="mt-5 font-display font-semibold text-navy-900 text-3xl sm:text-4xl lg:text-[2.85rem] leading-[1.12]">
                Organizaciones de Chile y Argentina que decidieron ordenar su forma de gestionar.
            </h2>
            <p class="mt-6 text-slate-600 text-lg leading-relaxed">
                Trabajamos con empresas donde el crecimiento dejó al descubierto fricciones entre áreas, jefaturas sobrepasadas
                y decisiones que no bajan a la operación.
            </p>
        </div>

        {{-- Presencia internacional: grilla uniforme y monocromática de clientes autorizados --}}
        <div class="mt-16 fade-in-up fade-delay-1">
            <div class="flex items-center gap-4 text-xs font-semibold tracking-[0.16em] uppercase text-slate-500">
                <span>Presencia</span>
                <span class="h-px flex-1 bg-slate-200" aria-hidden="true"></span>
                <span class="text-navy-900">Chile</span>
                <span class="w-1 h-1 rounded-full bg-cian-500" aria-hidden="true"></span>
                <span class="text-navy-900">Argentina</span>
            </div>

            @if (count($clientes))
                <ul class="mt-8 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 border-t border-l border-slate-200 [&>li:last-child:nth-child(odd)]:col-span-2 sm:[&>li:last-child:nth-child(odd)]:col-span-1" aria-label="Clientes">
                    @foreach ($clientes as $cliente)
                        <li class="border-r border-b border-slate-200 h-28 flex items-center justify-center p-6">
                            <img src="{{ asset('images/clientes/' . $cliente['archivo']) }}" alt="{{ $cliente['nombre'] }}"
                                 loading="lazy" class="max-h-12 max-w-[8.5rem] w-auto object-contain opacity-80">
                        </li>
                    @endforeach
                </ul>
            @elseif ($verMarcadores)
                {{-- MARCADOR (solo en entorno local): agregar logos autorizados en public/images/clientes/ y declararlos en $clientes --}}
                <ul class="mt-8 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 border-t border-l border-slate-200" aria-label="Marcadores de logos de clientes">
                    @foreach (range(1, 6) as $n)
                        <li class="border-r border-b border-slate-200 h-28 flex flex-col items-center justify-center p-4 text-center">
                            <span class="text-[0.7rem] font-semibold tracking-wider uppercase text-slate-400">Logo cliente {{ $n }}</span>
                            <span class="mt-1 text-[0.65rem] text-slate-400 break-all">images/clientes/cliente-{{ $n }}.svg</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        {{-- Testimonios en video de clientes (public/videos/casos, servidos por la ruta casos.video con soporte de rangos) --}}
        <div class="mt-20 grid lg:grid-cols-12 gap-10 lg:gap-12 items-start">
            <div class="lg:col-span-4 lg:pt-2 fade-in-up">
                <p class="text-xs font-semibold tracking-[0.16em] uppercase text-slate-500">Testimonios en video</p>
                <h3 class="mt-4 font-display text-2xl sm:text-[1.75rem] font-semibold text-navy-900 leading-snug">
                    En palabras de los equipos que vivieron el proceso.
                </h3>
                <p class="mt-4 text-slate-600 leading-relaxed">
                    Testimonios del equipo de {{ $videosClientes[0]['organizacion'] }}.
                </p>
            </div>

            <div class="lg:col-span-8 -mx-5 px-5 lg:mx-0 lg:px-0 flex lg:grid lg:grid-cols-3 gap-5 lg:gap-6 overflow-x-auto snap-x snap-mandatory pb-2 fade-in-up fade-delay-1">
                @foreach ($videosClientes as $video)
                    @php($poster = is_file(public_path('videos/casos/' . $video['archivo'] . '.jpg')) ? asset('videos/casos/' . $video['archivo'] . '.jpg') : null)
                    <figure class="shrink-0 w-[72%] xs:w-[55%] sm:w-[40%] lg:w-auto snap-start">
                        <div class="bg-navy-950 rounded-md overflow-hidden">
                            <video controls playsinline preload="metadata"
                                   class="block w-full h-auto"
                                   width="{{ $video['ancho'] }}" height="{{ $video['alto'] }}"
                                   style="aspect-ratio: 9 / 16; object-fit: cover"
                                   @if ($poster) poster="{{ $poster }}" @endif
                                   aria-label="{{ $video['etiqueta'] }}">
                                {{-- Sin póster, el fragmento #t muestra un cuadro del video como miniatura --}}
                                <source src="{{ route('casos.video', $video['archivo']) }}{{ $poster ? '' : '#t=' . $video['cuadro'] }}" type="video/mp4">
                                Tu navegador no puede reproducir este video.
                            </video>
                        </div>
                        <figcaption class="mt-4 border-t border-slate-200 pt-3">
                            <span class="block text-sm font-semibold text-navy-900">{{ $video['nombre'] }}</span>
                            <span class="block mt-0.5 text-sm text-slate-500">{{ $video['cargo'] }}</span>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        </div>

        {{-- ── Metodología de intervención: de la realidad organizacional a la transformación medible ── --}}
        <div class="mt-20 bg-slate-50 border border-slate-200 rounded-xl px-7 py-9 sm:px-10 sm:py-10 lg:px-12 lg:py-12 fade-in-up">
            <p class="text-xs font-semibold tracking-[0.14em] uppercase text-cian-600">Metodología de intervención</p>
            <h3 class="mt-4 font-sans font-bold tracking-[-0.02em] text-navy-900 text-2xl sm:text-3xl lg:text-[2.1rem] leading-tight">
                De la realidad organizacional a la transformación medible.
            </h3>

            <ol class="mt-10 grid md:grid-cols-3 gap-10 md:gap-8 lg:gap-12">
                @foreach ($fasesIntervencion as $i => $fase)
                    <li>
                        <span class="block font-sans font-semibold text-cian-600 text-[2rem] leading-none tracking-tight">{{ sprintf('%02d', $i + 1) }}</span>
                        <span class="mt-5 block text-cian-600" aria-hidden="true">
                            @if ($fase['icono'] === 'diagnostico')
                                <x-icon name="clipboard-list" class="w-8 h-8" />
                            @elseif ($fase['icono'] === 'intervencion')
                                <x-icon name="users" class="w-8 h-8" />
                            @else
                                {{-- Barras con tendencia al alza (mismo trazo que los íconos Heroicons del sitio) --}}
                                <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M4 20v-3M8.5 20v-6M13 20v-5M17.5 20V10M3 21h18"/>
                                    <path d="m4 11 4.5-4 4 3L19 4m0 0h-3.5M19 4v3.5"/>
                                </svg>
                            @endif
                        </span>
                        <h4 class="mt-5 font-semibold text-navy-900 text-lg">{{ $fase['titulo'] }}</h4>
                        <p class="mt-3 text-slate-600 text-[0.95rem] leading-relaxed">{!! $fase['texto'] !!}</p>
                    </li>
                @endforeach
            </ol>

            <div class="mt-10 pt-8 border-t border-slate-200 text-center">
                <p class="font-semibold text-cian-600 text-lg">90 días de transformación organizacional.</p>
                <p class="mt-3 text-sm text-slate-500">
                    Personas <span class="mx-1" aria-hidden="true">•</span> Estrategia <span class="mx-1" aria-hidden="true">•</span> Resultados
                </p>
            </div>
        </div>

        {{-- Casos empresariales autorizados (se muestran solo cuando $casos tiene entradas): contexto → intervención → resultados --}}
        @if (count($casos))
            <div class="mt-12 grid lg:grid-cols-2 gap-8">
                @foreach ($casos as $caso)
                    <article class="border border-slate-200 rounded-lg overflow-hidden flex flex-col fade-in-up">
                        @if (! empty($caso['imagen']) && is_file(public_path('images/casos/' . $caso['imagen'])))
                            <img src="{{ asset('images/casos/' . $caso['imagen']) }}" alt="" loading="lazy" class="w-full aspect-[16/9] object-cover">
                        @endif
                        <div class="p-8 lg:p-10 flex-1 flex flex-col">
                            <p class="text-xs font-semibold tracking-[0.16em] uppercase text-cian-600">{{ $caso['sector'] }}</p>
                            <h3 class="mt-3 font-display text-2xl font-semibold text-navy-900">{{ $caso['titulo'] }}</h3>
                            <dl class="mt-6 space-y-5 text-[0.95rem] leading-relaxed">
                                <div><dt class="font-semibold text-navy-900">Contexto</dt><dd class="mt-1 text-slate-600">{{ $caso['contexto'] }}</dd></div>
                                <div><dt class="font-semibold text-navy-900">Intervención</dt><dd class="mt-1 text-slate-600">{{ $caso['intervencion'] }}</dd></div>
                                <div>
                                    <dt class="font-semibold text-navy-900">Resultados</dt>
                                    <dd class="mt-1"><ul class="space-y-1.5 text-slate-600">
                                        @foreach ($caso['resultados'] as $r)
                                            <li class="flex gap-3"><span class="mt-2.5 w-3 h-px bg-cian-600 shrink-0" aria-hidden="true"></span>{{ $r }}</li>
                                        @endforeach
                                    </ul></dd>
                                </div>
                            </dl>
                            @if (! empty($caso['fuente']))
                                <p class="mt-auto pt-6 text-xs text-slate-500">Fuente: {{ $caso['fuente'] }}</p>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</section>
