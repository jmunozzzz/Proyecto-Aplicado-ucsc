@php
    // Videos de intervenciones reales (public/videos/jorge-en-accion). Ancho y alto originales para respetar el encuadre.
    // ACTIVO PENDIENTE: confirmar con el cliente/participantes la autorización de uso público de cada video.
    $videos = [
        ['archivo' => 'video-1', 'ancho' => 478,  'alto' => 850,  'titulo' => 'Conversación con equipos',
         'etiqueta' => 'Video 1 de Jorge Vargas: conversación al aire libre junto a una pileta'],
        ['archivo' => 'video-2', 'ancho' => 478,  'alto' => 850,  'titulo' => 'Por qué invertir en mandos medios',
         'etiqueta' => 'Video 2 de Jorge Vargas: por qué invertir en un programa para mandos medios y jefaturas'],
        ['archivo' => 'video-3', 'ancho' => 1080, 'alto' => 1920, 'titulo' => 'Cuando los equipos se capacitan',
         'etiqueta' => 'Video 3 de Jorge Vargas: qué pasa cuando los equipos se capacitan'],
    ];

    // Fotografías originales de talleres y cierres de programa
    $fotos = [
        ['archivo' => 'taller-equipo.jpg', 'ancho' => 1500, 'alto' => 1129, 'leyenda' => 'Taller presencial con equipos',
         'alt' => 'Jorge Vargas junto a un grupo de participantes de un taller, sonriendo y saludando a la cámara en una sala de trabajo.'],
        ['archivo' => 'entrega-diplomas.jpg', 'ancho' => 1199, 'alto' => 831, 'leyenda' => 'Cierre de programa y entrega de diplomas',
         'alt' => 'Jorge Vargas celebra con un grupo de participantes que muestran sus diplomas al aire libre, junto a una laguna.'],
    ];
@endphp

<section id="jorge" class="bg-white py-24 lg:py-32">
    <div class="max-w-7xl mx-auto px-5 lg:px-10">

        <div class="grid lg:grid-cols-12 gap-8 items-end fade-in-up">
            <div class="lg:col-span-7">
                <p class="eyebrow text-cian-600">Intervenciones reales</p>
                <h2 class="mt-5 font-display font-semibold text-navy-900 text-3xl sm:text-4xl leading-[1.15]">
                    En terreno, con los equipos que sostienen la operación.
                </h2>
            </div>
            <p class="lg:col-span-5 text-slate-600 leading-relaxed">
                Registros de sesiones, talleres y cierres de programa. Sin imágenes de archivo: cada pieza corresponde a un trabajo realizado.
            </p>
        </div>

        {{-- Videos verticales: una fila en escritorio, carrusel deslizable en móvil --}}
        <div class="mt-14 -mx-5 px-5 lg:mx-auto lg:px-0 lg:max-w-4xl flex lg:grid lg:grid-cols-3 gap-5 lg:gap-8 overflow-x-auto snap-x snap-mandatory pb-2 fade-in-up fade-delay-1">
            @foreach ($videos as $video)
                <figure class="shrink-0 w-[72%] xs:w-[55%] sm:w-[40%] lg:w-auto snap-start">
                    <div class="bg-navy-950 rounded-md overflow-hidden">
                        <video controls playsinline preload="none"
                               class="jorge-video block w-full h-auto"
                               width="{{ $video['ancho'] }}" height="{{ $video['alto'] }}"
                               style="aspect-ratio: 9 / 16; object-fit: cover"
                               poster="{{ asset('videos/jorge-en-accion/' . $video['archivo'] . '.jpg') }}"
                               aria-label="{{ $video['etiqueta'] }}">
                            <source src="{{ route('jorge-en-accion.video', $video['archivo']) }}" type="video/mp4">
                            Tu navegador no puede reproducir este video.
                        </video>
                    </div>
                    <figcaption class="mt-3 text-sm font-medium text-navy-900">{{ $video['titulo'] }}</figcaption>
                </figure>
            @endforeach
        </div>

        {{-- Fotografías de talleres --}}
        <div class="mt-12 grid md:grid-cols-2 gap-5 lg:gap-8 fade-in-up fade-delay-2">
            @foreach ($fotos as $foto)
                <figure>
                    <img src="{{ asset('images/jorge-en-accion/' . $foto['archivo']) }}"
                         width="{{ $foto['ancho'] }}" height="{{ $foto['alto'] }}"
                         loading="lazy" decoding="async"
                         class="block w-full aspect-[3/2] object-cover rounded-md"
                         alt="{{ $foto['alt'] }}">
                    <figcaption class="mt-3 text-sm text-slate-600">{{ $foto['leyenda'] }}</figcaption>
                </figure>
            @endforeach
        </div>
    </div>
    {{-- Pausar los demás videos al reproducir uno: lo hace el script global de layouts/app --}}
</section>
