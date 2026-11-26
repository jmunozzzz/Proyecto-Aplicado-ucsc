<!DOCTYPE html>
<html lang="es" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="NeuroManagement — Jorge Vargas Fara. Firma de transformación organizacional para directorios, gerencias y áreas de personas en Chile y Argentina. Programa insignia Evolución Consciente: 90 días de transformación organizacional.">
    <meta name="author" content="Jorge Vargas Fara — NeuroManagement">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="index, follow">
    <meta name="theme-color" content="#0A1A30">

    <title>@yield('title', 'NeuroManagement | Jorge Vargas Fara — Transformación Organizacional')</title>

    <!-- Open Graph -->
    <meta property="og:type"        content="website">
    <meta property="og:url"         content="{{ config('app.url') }}">
    <meta property="og:title"       content="NeuroManagement | Jorge Vargas Fara">
    <meta property="og:description" content="Evolución Consciente: 90 días de transformación organizacional para directorios, gerencias y áreas de personas.">
    {{-- ACTIVO PENDIENTE: public/images/marca/og-image.jpg (1200×630, navy + logo oficial) --}}
    <meta property="og:image"       content="{{ asset('images/marca/og-image.jpg') }}">
    <meta name="twitter:card"       content="summary_large_image">

    {{-- ACTIVO PENDIENTE: reemplazar por public/favicon.svg derivado del isotipo oficial (los cinco círculos) --}}
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='6' fill='%230A1A30'/><circle cx='11' cy='11' r='5' fill='%23ffffff'/><circle cx='11' cy='22' r='5' fill='%23ffffff'/><circle cx='21' cy='9' r='2.5' fill='%2322B8CC'/><circle cx='22' cy='16' r='3' fill='%2322B8CC'/><circle cx='21.5' cy='23' r='3.5' fill='%23ffffff'/></svg>">

    <!-- Tipografía: Source Serif 4 (titulares editoriales) + Inter (texto y UI) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Source+Serif+4:opsz,wght@8..60,500;8..60,600;8..60,700&display=swap" rel="stylesheet">

    <!-- Tailwind CSS (Play CDN) -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        // Paleta tipográfica única de la marca: serif editorial para titulares, sans para el resto
                        'display': ['"Source Serif 4"', 'Georgia', 'serif'],
                        'sans':    ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                    },
                    colors: {
                        // Paleta estricta de marca: navy ejecutivo, cian corporativo, blanco y grises neutros
                        navy: {
                            950: '#050E1C',
                            900: '#0A1A30',
                            800: '#102641',
                            700: '#1A3556',
                            600: '#2A4A70',
                        },
                        cian: {
                            300: '#7FDCE8',
                            400: '#3CC6D8',
                            500: '#16A9BD', // acento sobre fondos oscuros
                            600: '#0E8597', // acento y enlaces sobre blanco (contraste AA)
                            700: '#0B6A79',
                        },
                    },
                    screens: { 'xs': '480px' },
                    maxWidth: { 'prose-ed': '38rem' },
                }
            }
        }
    </script>

    <style>
        /* Al saltar a una sección (#metodologia, #casos…) queda justo bajo el navbar fijo, que mide 4.5rem:
           con un margen mayor se asomaría el final de la sección anterior. */
        html { scroll-behavior: smooth; scroll-padding-top: 4.5rem; }
        body { font-family: 'Inter', ui-sans-serif, system-ui, sans-serif; -webkit-font-smoothing: antialiased; overflow-x: hidden; }
        .font-display { font-feature-settings: "liga", "kern"; letter-spacing: -0.015em; }

        /* Navbar: borde y sombra sutiles al desplazar */
        #navbar { transition: box-shadow .3s ease, border-color .3s ease; }
        #navbar.scrolled { box-shadow: 0 1px 0 rgba(10,26,48,.08), 0 8px 24px -12px rgba(10,26,48,.18); }

        /* Etiqueta de sección (eyebrow) */
        .eyebrow { display: inline-flex; align-items: center; gap: .75rem; font-size: .75rem; font-weight: 600; letter-spacing: .18em; text-transform: uppercase; }
        .eyebrow::before { content: ""; width: 2rem; height: 1px; background: currentColor; }

        /* Aparición al desplazar (desactivada si el usuario prefiere menos movimiento) */
        .fade-in-up { opacity: 0; transform: translateY(16px); transition: opacity .7s ease, transform .7s ease; }
        .fade-in-up.visible { opacity: 1; transform: none; }
        .fade-delay-1 { transition-delay: .08s; } .fade-delay-2 { transition-delay: .16s; } .fade-delay-3 { transition-delay: .24s; }
        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
            .fade-in-up { opacity: 1; transform: none; transition: none; }
        }

        /* Formulario */
        .nm-input {
            width: 100%; padding: .8rem 1rem; background: #fff;
            border: 1px solid #CBD5E1; border-radius: .375rem;
            font-size: .9375rem; color: #0A1A30; transition: border-color .2s, box-shadow .2s;
        }
        .nm-input::placeholder { color: #94A3B8; }
        .nm-input:focus { outline: none; border-color: #0E8597; box-shadow: 0 0 0 3px rgba(22,169,189,.15); }
        .nm-input.error { border-color: #B91C1C; }
        select.nm-input { appearance: none; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%2364748B' stroke-width='1.6'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='m19.5 8.25-7.5 7.5-7.5-7.5'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right .9rem center; background-size: 1rem; padding-right: 2.5rem; }

        :focus-visible { outline: 2px solid #16A9BD; outline-offset: 2px; }
    </style>

    @yield('styles')
</head>
<body class="bg-white text-navy-900">

    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] bg-navy-900 text-white text-sm px-4 py-2 rounded">Saltar al contenido</a>

    @include('partials.navbar')

    <main id="main-content">
        @yield('content')
    </main>

    @include('partials.footer')

    <script>
        (() => {
            const nav = document.getElementById('navbar');
            const onScroll = () => nav?.classList.toggle('scrolled', window.scrollY > 8);
            window.addEventListener('scroll', onScroll, { passive: true });
            onScroll();

            // Menú móvil accesible
            const btn = document.getElementById('mobile-menu-btn');
            const menu = document.getElementById('mobile-menu');
            const setMenu = (abierto) => {
                menu?.classList.toggle('hidden', !abierto);
                btn?.setAttribute('aria-expanded', abierto ? 'true' : 'false');
            };
            btn?.addEventListener('click', () => setMenu(menu.classList.contains('hidden')));
            menu?.querySelectorAll('a').forEach(a => a.addEventListener('click', () => setMenu(false)));
            document.addEventListener('keydown', (e) => { if (e.key === 'Escape') setMenu(false); });

            // Al reproducir un video de la página se pausan los demás
            document.addEventListener('play', (e) => {
                document.querySelectorAll('video').forEach(v => { if (v !== e.target) v.pause(); });
            }, true);

            // Aparición al desplazar
            const io = new IntersectionObserver((entries) => {
                entries.forEach(e => { if (e.isIntersecting) { e.target.classList.add('visible'); io.unobserve(e.target); } });
            }, { threshold: .08, rootMargin: '0px 0px -40px 0px' });
            document.querySelectorAll('.fade-in-up').forEach(el => io.observe(el));
        })();
    </script>

    @yield('scripts')
</body>
</html>
