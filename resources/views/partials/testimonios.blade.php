@php
    /*
     * Testimonios ejecutivos. VERIFICAR ANTES DE PUBLICAR: cada testimonio debe contar con autorización escrita
     * de la persona, con su nombre (o iniciales acordadas), cargo y, si lo autoriza, empresa y país.
     * Retrato opcional (foto real, nunca de stock): public/images/testimonios/{foto}, cuadrada, mínimo 400×400.
     */
    $resenas = [
        ['nombre' => 'Anna K.', 'cargo' => 'Gerencia',
         'texto' => 'Lo que más valoramos fue su capacidad para escuchar, detectar rápidamente los puntos de fricción y transformar esas observaciones en acciones aplicables. No se queda en la teoría.'],
        ['nombre' => 'James R.', 'cargo' => 'Equipo Directivo',
         'texto' => 'El trabajo con Jorge nos permitió mirar nuestra operación desde otra perspectiva. Logramos identificar brechas de comunicación, liderazgo y coordinación que antes estaban normalizadas dentro del equipo.'],
        ['nombre' => 'Maria L.', 'cargo' => 'Jefatura',
         'texto' => 'Jorge genera conversaciones que te sacan de la comodidad y te hacen revisar en serio cómo estamos liderando, tomando decisiones y coordinando a los equipos. Eso termina generando aprendizaje concreto y aplicable.'],
        ['nombre' => 'Steven W.', 'cargo' => 'Jefe de Área',
         'texto' => 'Lo más valioso fue entender que liderar no es estar encima de todo, sino dar contexto, marcar prioridades y hacer seguimiento.'],
        ['nombre' => 'Sophia L.', 'cargo' => 'Subgerente Comercial',
         'texto' => 'El mayor cambio fue en la comunicación con el equipo. Hoy las expectativas están más claras y las conversaciones son mucho más directas.'],
        ['nombre' => 'Alex T.', 'cargo' => 'Responsable de Personas y Cultura',
         'texto' => 'Jorge te hace revisar hábitos que uno termina naturalizando en el día a día. Eso me permitió cambiar la forma en que coordino y tomo decisiones.'],
    ];
@endphp

<section id="testimonios" class="bg-slate-50 border-y border-slate-200 py-24 lg:py-32">
    <div class="max-w-7xl mx-auto px-5 lg:px-10">

        <div class="max-w-3xl fade-in-up">
            <p class="eyebrow text-cian-600">Testimonios ejecutivos</p>
            <h2 class="mt-5 font-display font-semibold text-navy-900 text-3xl sm:text-4xl leading-[1.15]">
                Lo que cambia cuando el liderazgo se vuelve un sistema.
            </h2>
        </div>

        <ul class="mt-14 grid md:grid-cols-2 lg:grid-cols-3 gap-px bg-slate-200 border border-slate-200 rounded-lg overflow-hidden fade-in-up fade-delay-1"
            aria-label="Testimonios de clientes">
            @foreach ($resenas as $resena)
                <li class="bg-white">
                    <figure class="h-full p-8 lg:p-9 flex flex-col">
                        <span class="font-display text-5xl leading-none text-cian-500" aria-hidden="true">“</span>
                        <blockquote class="mt-2 text-navy-900 text-[1.02rem] leading-relaxed flex-1">
                            <p>{{ $resena['texto'] }}</p>
                        </blockquote>
                        <figcaption class="mt-8 pt-5 border-t border-slate-100">
                            <span class="block font-semibold text-navy-900">{{ $resena['nombre'] }}</span>
                            <span class="block mt-0.5 text-sm text-slate-500">{{ $resena['cargo'] }}</span>
                        </figcaption>
                    </figure>
                </li>
            @endforeach
        </ul>
    </div>
</section>
