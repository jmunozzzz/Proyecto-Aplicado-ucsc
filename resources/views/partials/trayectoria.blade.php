@php
    /*
     * Retrato editorial de Jorge Vargas Fara.
     * ACTIVO PENDIENTE: public/images/jorge/retrato-editorial.jpg — foto original (no de stock), vertical 4:5,
     * mínimo 1200×1500, fondo neutro o de oficina, sin textos sobreimpresos.
     * Mientras no exista, se usa el afiche oficial «Sobre mí» completo (sin recortes).
     */
    $retrato = is_file(public_path('images/jorge/retrato-editorial.jpg'))
        ? ['src' => asset('images/jorge/retrato-editorial.jpg'), 'ancho' => 1200, 'alto' => 1500, 'clase' => 'aspect-[4/5] object-cover',
           'alt' => 'Retrato de Jorge Vargas Fara, estratega organizacional y fundador de NeuroManagement.']
        : ['src' => asset('images/jorge-en-accion/sobre-mi.png'), 'ancho' => 844, 'alto' => 1500, 'clase' => 'h-auto',
           'alt' => 'Afiche «Sobre mí»: Jorge Vargas Fara, estratega organizacional y director externo, habla con micrófono ante un público. '
                  . 'Destaca: magíster en Gestión de Personas, más de 20 años de experiencia, presencia en Chile y Latinoamérica y enfoque en resultados.'];

    // Credenciales con respaldo en el material oficial de la marca (afiche «Sobre mí»)
    $credenciales = [
        ['titulo' => 'Formación', 'texto' => 'Magíster en Gestión de Personas.'],
        ['titulo' => 'Experiencia', 'texto' => 'Más de 20 años acompañando a organizaciones y equipos directivos.'],
        ['titulo' => 'Rol', 'texto' => 'Estratega organizacional y director externo.'],
        ['titulo' => 'Presencia', 'texto' => 'Organizaciones en Chile y Argentina.'],
    ];
@endphp

<section id="trayectoria" class="bg-white py-24 lg:py-32 border-t border-slate-200">
    <div class="max-w-7xl mx-auto px-5 lg:px-10 grid lg:grid-cols-12 gap-14 lg:gap-16 items-start">

        <figure class="lg:col-span-5 fade-in-up">
            <img src="{{ $retrato['src'] }}" width="{{ $retrato['ancho'] }}" height="{{ $retrato['alto'] }}"
                 loading="lazy" decoding="async"
                 class="block w-full max-w-md mx-auto lg:max-w-none rounded-md {{ $retrato['clase'] }}"
                 alt="{{ $retrato['alt'] }}">
        </figure>

        <div class="lg:col-span-7 lg:pt-4">
            <p class="eyebrow text-cian-600 fade-in-up">Trayectoria</p>
            <h2 class="mt-5 font-display font-semibold text-navy-900 text-3xl sm:text-4xl lg:text-[2.85rem] leading-[1.12] fade-in-up fade-delay-1">
                Jorge Vargas Fara
            </h2>
            <p class="mt-2 text-lg text-slate-500 fade-in-up fade-delay-1">Fundador de NeuroManagement · Estratega Organizacional</p>

            <div class="mt-10 space-y-6 text-slate-700 text-[1.05rem] leading-[1.8] max-w-prose-ed fade-in-up fade-delay-2">
                <p>
                    Jorge trabaja con gerencias y equipos directivos en el punto donde la estrategia se encuentra con las personas
                    que deben ejecutarla. Su foco no está en la motivación de un día, sino en instalar formas de decidir,
                    coordinar y rendir cuentas que se sostengan cuando el consultor ya no está.
                </p>
                <p>
                    Su enfoque aplica la neurociencia a la gestión: entender cómo reaccionan las personas bajo presión, cómo
                    se toman decisiones en contextos de incertidumbre y qué condiciones permiten que un equipo aprenda.
                    Ese entendimiento se traduce en herramientas concretas —diagnósticos, matrices de responsabilidad,
                    protocolos de comunicación, indicadores— aplicadas con rigor metodológico y medidas por etapa.
                </p>
                <p>
                    Ha desarrollado programas con organizaciones de Chile y Argentina, desde la primera línea operativa
                    hasta el directorio.
                </p>
            </div>

            <blockquote class="mt-12 border-l-2 border-cian-500 pl-6 max-w-prose-ed fade-in-up fade-delay-3">
                <p class="font-display text-2xl sm:text-[1.7rem] leading-snug text-navy-900">
                    «La tecnología entrega datos; el ser humano aporta el criterio.»
                </p>
                <footer class="mt-3 text-sm text-slate-500">Jorge Vargas Fara</footer>
            </blockquote>

            <dl class="mt-14 grid sm:grid-cols-2 gap-x-10 border-t border-slate-200 fade-in-up fade-delay-3">
                @foreach ($credenciales as $c)
                    <div class="py-5 border-b border-slate-200">
                        <dt class="text-xs font-semibold tracking-[0.16em] uppercase text-slate-500">{{ $c['titulo'] }}</dt>
                        <dd class="mt-1.5 text-navy-900">{{ $c['texto'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </div>
</section>
