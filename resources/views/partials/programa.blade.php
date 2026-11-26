@php
    // Arquitectura del programa «Evolución Consciente» (fuente: Documento de Oferta y Programa, tres módulos)
    $etapas = [
        [
            'mes' => 'Mes 1', 'rol' => 'El Analista', 'foco' => 'Diagnóstico',
            'resumen' => 'Conocer la realidad organizacional antes de intervenirla.',
            'puntos' => ['Auditoría de la realidad organizacional', 'Mapa de dependencias entre áreas', 'Detección de fricciones operativas'],
            'entregable' => 'Informe de clima y diagnóstico de fricciones, validado con gerencia.',
        ],
        [
            'mes' => 'Mes 2', 'rol' => 'El Gobernador', 'foco' => 'Liderazgo y Ejecución',
            'resumen' => 'Fortalecer a jefaturas y mandos medios para decidir y coordinar con autonomía.',
            'puntos' => ['Inteligencia emocional y autogestión', 'Matriz RACI de decisiones y autonomía', 'Protocolos de comunicación entre áreas', 'Feedback con modelo SBI'],
            'entregable' => 'Mapa de decisiones (RACI) y acuerdos de coordinación documentados.',
        ],
        [
            'mes' => 'Mes 3', 'rol' => 'El Estratega', 'foco' => 'Gobernanza y Resultados',
            'resumen' => 'Alinear la dirección estratégica con indicadores y rendición de cuentas.',
            'puntos' => ['Alineación estratégica', 'KPIs ejecutivos', 'Accountability', 'Comités de seguimiento'],
            'entregable' => 'Roadmap de gobernanza con KPIs y comités de control de gestión.',
        ],
    ];

    $diferenciadores = [
        ['icono' => 'academic-cap', 'titulo' => 'Plataforma Académica Propia',
         'texto' => 'Cada participante accede a su ruta de aprendizaje. El área de personas sigue el avance del programa desde un portal de seguimiento para RRHH.'],
        ['icono' => 'calendar', 'titulo' => 'Acompañamiento Semanal Ejecutivo',
         'texto' => 'Sesiones semanales con la gerencia y las jefaturas para revisar avances, destrabar decisiones y sostener los acuerdos en la operación.'],
        ['icono' => 'chart-bar', 'titulo' => 'Medición de Resultados',
         'texto' => 'Cada etapa cierra con entregables y checkpoints definidos, para que el directorio vea con evidencia qué cambió en la organización.'],
    ];
@endphp

<section id="metodologia" class="bg-navy-900 text-white py-24 lg:py-32">
    <div class="max-w-7xl mx-auto px-5 lg:px-10">

        <div class="grid lg:grid-cols-12 gap-8 lg:gap-12 items-end">
            <div class="lg:col-span-7 fade-in-up">
                <p class="eyebrow text-cian-400">Metodología 90 días</p>
                <h2 class="mt-5 font-display font-semibold text-3xl sm:text-4xl lg:text-[2.85rem] leading-[1.12]">
                    Evolución Consciente: tres etapas, un mismo hilo conductor.
                </h2>
            </div>
            <p class="lg:col-span-5 text-slate-300 text-lg leading-relaxed fade-in-up fade-delay-1">
                Primero entendemos cómo funciona realmente la organización. Luego fortalecemos a quienes la conducen.
                Al final, dejamos instalada la gobernanza que sostiene los resultados.
            </p>
        </div>

        {{-- Las tres etapas --}}
        <ol class="mt-16 grid lg:grid-cols-3 border-t border-white/15">
            @foreach ($etapas as $i => $etapa)
                <li class="relative pt-10 pb-10 lg:pb-0 lg:pr-10 {{ $i > 0 ? 'border-t lg:border-t-0 lg:border-l border-white/15 lg:pl-10' : '' }} fade-in-up fade-delay-{{ $i + 1 }}">
                    <p class="text-xs font-semibold tracking-[0.18em] uppercase text-cian-400">{{ $etapa['mes'] }}</p>
                    <h3 class="mt-4 font-display text-2xl sm:text-[1.7rem] font-semibold">{{ $etapa['rol'] }}</h3>
                    <p class="mt-1 text-slate-400 text-sm font-medium">{{ $etapa['foco'] }}</p>
                    <p class="mt-5 text-slate-200 leading-relaxed">{{ $etapa['resumen'] }}</p>
                    <ul class="mt-6 space-y-2.5">
                        @foreach ($etapa['puntos'] as $punto)
                            <li class="flex gap-3 text-[0.95rem] text-slate-300">
                                <span class="mt-2.5 w-3 h-px bg-cian-400 shrink-0" aria-hidden="true"></span>
                                <span>{{ $punto }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-7 pt-5 border-t border-white/10 text-sm text-slate-400 leading-relaxed">
                        <span class="block text-[0.7rem] font-semibold tracking-[0.16em] uppercase text-slate-500 mb-1">Entregable</span>
                        {{ $etapa['entregable'] }}
                    </p>
                </li>
            @endforeach
        </ol>

        {{-- Diferenciadores --}}
        <div class="mt-20 lg:mt-24 rounded-lg bg-white text-navy-900 grid md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-slate-200">
            @foreach ($diferenciadores as $i => $d)
                <div class="p-8 lg:p-10 fade-in-up fade-delay-{{ $i + 1 }}">
                    <span class="inline-flex w-11 h-11 items-center justify-center rounded-md bg-cian-500/10 text-cian-600">
                        <x-icon :name="$d['icono']" class="w-6 h-6" />
                    </span>
                    <h3 class="mt-6 font-display text-xl font-semibold">{{ $d['titulo'] }}</h3>
                    <p class="mt-3 text-slate-600 leading-relaxed text-[0.95rem]">{{ $d['texto'] }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>
