{{-- ═══ Cierre: Diagnóstico Ejecutivo — formulario conectado a SolicitudReunionController (paso 1) y Calendly (paso 2) ═══ --}}
<section id="contacto" class="bg-slate-50 border-t border-slate-200 py-24 lg:py-32">
    <div class="max-w-7xl mx-auto px-5 lg:px-10">

        <div class="grid lg:grid-cols-12 gap-14 lg:gap-16 items-start">

            {{-- ── Columna informativa ── --}}
            <div class="lg:col-span-5 fade-in-up">
                <p class="eyebrow text-cian-600">Diagnóstico ejecutivo</p>
                <h2 class="mt-5 font-display font-semibold text-navy-900 text-3xl sm:text-4xl lg:text-[2.85rem] leading-[1.12]">
                    Conversemos sobre tu organización.
                </h2>
                <p class="mt-6 text-slate-600 text-lg leading-relaxed">
                    Una reunión de 45 minutos por videollamada con Jorge Vargas Fara para entender tu contexto y evaluar
                    si Evolución Consciente es el camino adecuado.
                </p>

                <h3 class="mt-12 text-xs font-semibold tracking-[0.16em] uppercase text-slate-500">Qué abordamos en la reunión</h3>
                <ol class="mt-5 border-t border-slate-200">
                    @foreach ([
                        'Lectura inicial de la situación de tu organización',
                        'Principales fricciones entre áreas y niveles de liderazgo',
                        'Enfoque propuesto y alcance del programa de 90 días',
                        'Próximos pasos, sin compromiso',
                    ] as $i => $item)
                        <li class="flex gap-5 py-4 border-b border-slate-200">
                            <span class="font-display text-cian-600 font-semibold w-5 shrink-0">{{ $i + 1 }}</span>
                            <span class="text-navy-900">{{ $item }}</span>
                        </li>
                    @endforeach
                </ol>

                <dl class="mt-12 space-y-4 text-[0.95rem]">
                    <div class="flex gap-4">
                        <dt class="w-24 shrink-0 text-slate-500">Correo</dt>
                        <dd><a href="mailto:jorgevargas@neuromanagementchile.cl" class="text-navy-900 hover:text-cian-600 break-all">jorgevargas@neuromanagementchile.cl</a></dd>
                    </div>
                    <div class="flex gap-4">
                        <dt class="w-24 shrink-0 text-slate-500">WhatsApp</dt>
                        <dd><a href="https://wa.me/56998474988" target="_blank" rel="noopener" class="text-navy-900 hover:text-cian-600">+56 9 9847 4988</a></dd>
                    </div>
                    <div class="flex gap-4">
                        <dt class="w-24 shrink-0 text-slate-500">Base</dt>
                        <dd class="text-navy-900">Santiago de Chile · Programas en Chile y Argentina</dd>
                    </div>
                </dl>
            </div>

            {{-- ── RIGHT: Solicitud (paso 1) y agenda en Calendly (paso 2) ── --}}
            <div class="lg:col-span-7 fade-in-up fade-delay-1" id="agendar">
                @php
                    $solicitudAgenda = $solicitudAgenda ?? null;
                    $calendlyUrl = config('services.calendly.event_url');
                    $calendlyListo = is_string($calendlyUrl) && str_starts_with($calendlyUrl, 'https://calendly.com/');
                    $reunionActual = $solicitudAgenda?->reunionActual();
                    $confirmada = $reunionActual && $reunionActual->estado === \App\Models\Reunion::ESTADO_CONFIRMADA;
                    // Enlace alternativo: sin datos personales en la URL; solo el identificador opaco para vincular la reserva
                    $enlaceAlternativo = $calendlyListo && $solicitudAgenda
                        ? $calendlyUrl . (str_contains($calendlyUrl, '?') ? '&' : '?') . http_build_query(['utm_source' => 'landing', 'utm_medium' => 'web', 'utm_content' => $solicitudAgenda->public_id])
                        : null;
                    $campoTrampa = \App\Http\Controllers\SolicitudReunionController::CAMPO_TRAMPA;
                    $campoTiempo = \App\Http\Controllers\SolicitudReunionController::CAMPO_TIEMPO;
                @endphp

                @if ($solicitudAgenda)
                    {{-- ── Paso 2: elegir fecha y hora ── --}}
                    <div class="bg-white border border-slate-200 rounded-lg p-7 sm:p-10 lg:p-12"
                         id="agenda"
                         data-estado-url="{{ route('agendamiento.estado', $solicitudAgenda->public_id) }}"
                         data-calendly-url="{{ $calendlyListo ? $calendlyUrl : '' }}"
                         data-nombre="{{ $solicitudAgenda->nombre_completo }}"
                         data-email="{{ $solicitudAgenda->email }}"
                         data-correlacion="{{ $solicitudAgenda->public_id }}">

                        {{-- Estado real de la solicitud --}}
                        <div class="flex items-start gap-3" id="agenda-estado" role="status" aria-live="polite">
                            <div class="w-9 h-9 rounded-full flex items-center justify-center flex-shrink-0 {{ $confirmada ? 'bg-cian-600' : 'bg-cian-500/10' }}">
                                <svg class="w-4 h-4 {{ $confirmada ? 'text-white' : 'text-cian-600' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <p class="font-display font-semibold text-navy-900 text-xl" data-agenda-titulo>{{ $solicitudAgenda->estadoLabel() }}</p>
                                <p class="text-slate-600 text-[0.95rem] mt-1 leading-relaxed" data-agenda-detalle>
                                    @if ($confirmada)
                                        {{ ucfirst($reunionActual->enZona('inicio')->locale('es')->isoFormat('dddd D [de] MMMM [a las] HH:mm')) }} (hora de Chile).
                                        Calendly te envió la invitación a {{ $solicitudAgenda->email }}.
                                    @elseif ($solicitudAgenda->estado === \App\Models\SolicitudReunion::ESTADO_CANCELADA)
                                        Tu reunión fue cancelada. Puedes elegir un nuevo horario.
                                    @elseif ($solicitudAgenda->estado === \App\Models\SolicitudReunion::ESTADO_REPROGRAMADA)
                                        Estamos registrando el nuevo horario que elegiste en Calendly.
                                    @else
                                        Gracias, {{ $solicitudAgenda->nombre_completo }}. Guardamos tus datos; ahora elige el horario de tu reunión de 45 minutos.
                                    @endif
                                </p>
                            </div>
                        </div>

                        @if (! $confirmada)
                            @if ($calendlyListo)
                                <button type="button" id="agenda-abrir"
                                        class="mt-8 w-full inline-flex items-center justify-center gap-2.5 bg-navy-900 hover:bg-navy-700 text-white
                                               font-semibold text-base px-8 py-4 rounded-md transition-colors"
                                        aria-controls="agenda-calendly" aria-expanded="false">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    </svg>
                                    <span>Elegir fecha y hora</span>
                                </button>

                                {{-- Calendario de Calendly (se carga al presionar el botón) --}}
                                <div id="agenda-calendly" class="mt-6 rounded-md overflow-hidden border border-slate-200" style="min-width:280px;height:700px" hidden></div>

                                <p class="mt-4 text-slate-500 text-xs leading-relaxed" id="agenda-alternativa">
                                    <span data-alternativa-texto>¿No carga el calendario?</span>
                                    <a href="{{ $enlaceAlternativo }}" target="_blank" rel="noopener"
                                       class="font-semibold text-cian-600 hover:underline">Abrir la página de reservas</a>
                                    (ahí deberás escribir tu nombre y correo).
                                </p>
                            @else
                                <div class="mt-8 bg-slate-50 border-l-2 border-cian-500 p-5" role="note" id="agenda-sin-configurar">
                                    <p class="text-navy-900 text-sm font-semibold">El calendario de reservas todavía no está disponible.</p>
                                    <p class="text-slate-600 text-sm mt-1 leading-relaxed">
                                        Tu solicitud quedó guardada. Te escribiremos a {{ $solicitudAgenda->email }} para coordinar el horario de la reunión.
                                    </p>
                                </div>
                            @endif
                        @endif

                        <form method="POST" action="{{ route('agendamiento.nueva') }}" class="mt-6 text-center">
                            @csrf
                            <button type="submit" class="text-slate-500 hover:text-navy-900 text-xs underline underline-offset-2">
                                Enviar una solicitud con otros datos
                            </button>
                        </form>
                    </div>
                @else
                    {{-- ── Paso 1: datos de la solicitud ── --}}
                    <div class="bg-white border border-slate-200 rounded-lg p-7 sm:p-10 lg:p-12">
                        <h3 class="font-display font-semibold text-navy-900 text-2xl">Solicitud de diagnóstico ejecutivo</h3>
                        <p class="mt-2 text-slate-500 text-sm mb-8">Paso 1 de 2 · Luego elige fecha y hora en la agenda de Jorge Vargas Fara.</p>

                        @error('formulario')
                        <div class="border-l-2 border-red-700 bg-slate-50 p-4 mb-6" role="alert">
                            <p class="text-red-800 text-sm">{{ $message }}</p>
                        </div>
                        @enderror

                        <form id="contact-form" action="{{ route('contacto.send') }}" method="POST" class="space-y-6" novalidate>
                            @csrf
                            {{-- Protección contra envíos automatizados: campo trampa oculto y momento en que se mostró el formulario --}}
                            <div class="hidden" aria-hidden="true">
                                <label for="{{ $campoTrampa }}">No completar este campo</label>
                                <input type="text" id="{{ $campoTrampa }}" name="{{ $campoTrampa }}" tabindex="-1" autocomplete="off" value="">
                            </div>
                            <input type="hidden" name="{{ $campoTiempo }}" value="{{ \Illuminate\Support\Facades\Crypt::encryptString((string) time()) }}">

                            {{-- Nombre + Email --}}
                            <div class="grid sm:grid-cols-2 gap-6">
                                <div>
                                    <label for="nombre" class="block text-navy-900 text-sm font-medium mb-2">
                                        Nombre completo <span class="text-cian-600" aria-hidden="true">*</span>
                                    </label>
                                    <input type="text" id="nombre" name="nombre" value="{{ old('nombre') }}" placeholder="Ej: María González"
                                           autocomplete="name" class="nm-input {{ $errors->has('nombre') ? 'error' : '' }}" required>
                                    @error('nombre')<p class="text-red-700 text-xs mt-1.5">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="email" class="block text-navy-900 text-sm font-medium mb-2">
                                        Correo electrónico <span class="text-cian-600" aria-hidden="true">*</span>
                                    </label>
                                    <input type="email" id="email" name="email" value="{{ old('email') }}" placeholder="Ej: maria@empresa.com"
                                           autocomplete="email" class="nm-input {{ $errors->has('email') ? 'error' : '' }}" required>
                                    @error('email')<p class="text-red-700 text-xs mt-1.5">{{ $message }}</p>@enderror
                                </div>
                            </div>

                            {{-- Empresa + Cargo --}}
                            <div class="grid sm:grid-cols-2 gap-6">
                                <div>
                                    <label for="empresa" class="block text-navy-900 text-sm font-medium mb-2">
                                        Empresa <span class="text-cian-600" aria-hidden="true">*</span>
                                    </label>
                                    <input type="text" id="empresa" name="empresa" value="{{ old('empresa') }}" placeholder="Ej: Grupo Industrial S.A."
                                           autocomplete="organization" class="nm-input {{ $errors->has('empresa') ? 'error' : '' }}" required>
                                    @error('empresa')<p class="text-red-700 text-xs mt-1.5">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="cargo" class="block text-navy-900 text-sm font-medium mb-2">
                                        Tu cargo <span class="text-cian-600" aria-hidden="true">*</span>
                                    </label>
                                    <input type="text" id="cargo" name="cargo" value="{{ old('cargo') }}" placeholder="Ej: Gerente General / Gerente de Personas"
                                           autocomplete="organization-title" class="nm-input {{ $errors->has('cargo') ? 'error' : '' }}" required>
                                    @error('cargo')<p class="text-red-700 text-xs mt-1.5">{{ $message }}</p>@enderror
                                </div>
                            </div>

                            {{-- Tamaño de la organización --}}
                            <div>
                                <label for="tamano" class="block text-navy-900 text-sm font-medium mb-2">
                                    Tamaño de tu organización <span class="text-cian-600" aria-hidden="true">*</span>
                                </label>
                                <select id="tamano" name="tamano" class="nm-input cursor-pointer {{ $errors->has('tamano') ? 'error' : '' }}" required>
                                    <option value="">Selecciona una opción...</option>
                                    @foreach (\App\Models\SolicitudReunion::TAMANOS as $valor => $etiqueta)
                                        <option value="{{ $valor }}" @selected(old('tamano') === $valor)>{{ $etiqueta }}</option>
                                    @endforeach
                                </select>
                                @error('tamano')<p class="text-red-700 text-xs mt-1.5">{{ $message }}</p>@enderror
                            </div>

                            {{-- Principal desafío --}}
                            <div>
                                <label for="mensaje" class="block text-navy-900 text-sm font-medium mb-2">
                                    ¿Cuál es tu principal desafío hoy? <span class="text-cian-600" aria-hidden="true">*</span>
                                </label>
                                <textarea id="mensaje" name="mensaje" rows="4"
                                          placeholder="Describe brevemente la situación actual y qué esperas lograr con el programa."
                                          class="nm-input resize-none {{ $errors->has('mensaje') ? 'error' : '' }}" required>{{ old('mensaje') }}</textarea>
                                @error('mensaje')<p class="text-red-700 text-xs mt-1.5">{{ $message }}</p>@enderror
                            </div>

                            <p class="text-slate-500 text-xs leading-relaxed">
                                Información confidencial: se usa solo para preparar la reunión y no se comparte con terceros.
                            </p>

                            <button type="submit" id="submit-btn"
                                    class="w-full group inline-flex items-center justify-center gap-2.5 bg-navy-900 hover:bg-navy-700 text-white
                                           font-semibold text-base px-8 py-4 rounded-md transition-colors">
                                <span>Solicitar diagnóstico y elegir horario</span>
                                <svg class="w-5 h-5 group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"/>
                                </svg>
                            </button>

                            <div class="flex flex-wrap items-center justify-center gap-x-5 gap-y-1 text-slate-500 text-xs">
                                @foreach (['Sin costo', 'Sin compromiso', '45 minutos por videollamada'] as $beneficio)
                                <span class="flex items-center gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-cian-600" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                    </svg>
                                    {{ $beneficio }}
                                </span>
                                @endforeach
                            </div>
                        </form>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- ── Estado de envío del formulario ── --}}
    <script>
        document.getElementById('contact-form')?.addEventListener('submit', function () {
            const btn = document.getElementById('submit-btn');
            btn.disabled = true;
            btn.innerHTML = '<svg class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg><span>Guardando tu solicitud...</span>';
        });
    </script>

    {{-- ── Agenda en Calendly: calendario embebido con precarga; la confirmación la da el servidor ── --}}
    <script>
        (function () {
            const agenda = document.getElementById('agenda');
            const abrir = document.getElementById('agenda-abrir');
            if (!agenda || !abrir) return;

            const contenedor = document.getElementById('agenda-calendly');
            const alternativa = document.getElementById('agenda-alternativa');
            const textoAlternativa = alternativa.querySelector('[data-alternativa-texto]');
            const titulo = agenda.querySelector('[data-agenda-titulo]');
            const detalle = agenda.querySelector('[data-agenda-detalle]');
            let cargado = false;
            let consultas = 0;

            const mostrarEstado = (t, d) => { titulo.textContent = t; detalle.textContent = d; };
            const destacarAlternativa = (texto) => {
                alternativa.classList.add('text-red-600', 'font-medium');
                if (texto) textoAlternativa.textContent = texto;
            };

            const iniciar = () => {
                window.Calendly.initInlineWidget({
                    url: agenda.dataset.calendlyUrl,
                    parentElement: contenedor,
                    // Precarga oficial: el cliente no vuelve a escribir nombre ni correo
                    prefill: { name: agenda.dataset.nombre, email: agenda.dataset.email },
                    // utm_content vuelve en el webhook firmado (tracking) y vincula la reserva con la solicitud
                    utm: { utmSource: 'landing', utmMedium: 'web', utmContent: agenda.dataset.correlacion },
                });
            };

            abrir.addEventListener('click', () => {
                contenedor.hidden = false;
                abrir.setAttribute('aria-expanded', 'true');
                abrir.hidden = true;
                abrir.style.display = 'none'; // la clase inline-flex anula el atributo hidden
                if (window.Calendly) {
                    iniciar();
                } else {
                    const script = document.createElement('script');
                    script.src = 'https://assets.calendly.com/assets/external/widget.js';
                    script.async = true;
                    script.onload = iniciar;
                    script.onerror = () => {
                        contenedor.hidden = true;
                        destacarAlternativa('No pudimos cargar el calendario.');
                    };
                    document.head.appendChild(script);
                }
                // Si el calendario no responde en 12 s, se destaca el enlace alternativo
                setTimeout(() => { if (!cargado) destacarAlternativa('El calendario está tardando en cargar.'); }, 12000);
            });

            // Consulta el estado guardado: solo el webhook verificado confirma la reunión
            const consultarEstado = () => {
                fetch(agenda.dataset.estadoUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                    .then((r) => (r.ok ? r.json() : null))
                    .then((datos) => {
                        if (datos && datos.reunion) {
                            const inicio = datos.reunion.inicio.charAt(0).toUpperCase() + datos.reunion.inicio.slice(1);
                            mostrarEstado(datos.etiqueta, inicio + ' (hora de Chile). Calendly te envió la invitación a ' + agenda.dataset.email + '.');
                            return;
                        }
                        if (++consultas < 20) {
                            setTimeout(consultarEstado, 3000);
                        } else {
                            mostrarEstado('Horario enviado a Calendly',
                                'Calendly te enviará la confirmación por correo. Aquí verás la reunión confirmada en cuanto la recibamos.');
                        }
                    })
                    .catch(() => { if (++consultas < 20) setTimeout(consultarEstado, 3000); });
            };

            // El widget envía la precarga (mensaje oficial calendly.prefill) al cargar el iframe, a veces
            // antes de que Calendly la escuche. Se reenvía el mismo mensaje cuando Calendly avisa que está
            // listo y al elegir horario, solo al iframe propio y al origen exacto de Calendly.
            const reenviarPrecarga = (e) => {
                const iframe = contenedor.querySelector('iframe');
                if (!iframe || e.source !== iframe.contentWindow) return;
                e.source.postMessage({
                    event: 'calendly.prefill',
                    payload: { name: agenda.dataset.nombre, email: agenda.dataset.email },
                }, e.origin);
            };

            // Eventos del calendario embebido: solo mejoran la experiencia visual
            window.addEventListener('message', (e) => {
                if (!/^https:\/\/([a-z0-9-]+\.)?calendly\.com$/.test(e.origin)) return;
                const evento = e.data && e.data.event;
                if (typeof evento !== 'string' || evento.indexOf('calendly.') !== 0) return;

                if (evento === 'calendly.event_type_viewed' || evento === 'calendly.date_and_time_selected') {
                    reenviarPrecarga(e);
                }

                if (evento === 'calendly.profile_page_viewed' || evento === 'calendly.event_type_viewed') {
                    cargado = true;
                    alternativa.classList.remove('text-red-600', 'font-medium');
                    textoAlternativa.textContent = '¿No carga el calendario?';
                }
                if (evento === 'calendly.date_and_time_selected') {
                    mostrarEstado('Confirma tu horario', 'Revisa los datos en el calendario y confirma la reunión.');
                }
                if (evento === 'calendly.event_scheduled') {
                    mostrarEstado('Horario enviado a Calendly', 'Estamos esperando la confirmación de Calendly…');
                    consultarEstado();
                }
            });
        })();
    </script>
</section>
