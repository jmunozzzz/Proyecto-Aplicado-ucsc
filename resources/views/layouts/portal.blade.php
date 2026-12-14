<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Portal de RRHH') | NeuroManagement Chile</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='6' fill='%230f172a'/><text x='50%25' y='50%25' dominant-baseline='central' text-anchor='middle' font-size='14' font-family='sans-serif' font-weight='bold' fill='%2306b6d4'>NM</text></svg>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: {
            fontFamily: { jakarta: ['"Plus Jakarta Sans"', 'sans-serif'], inter: ['Inter', 'sans-serif'] },
            colors: { 'nm-cyan': '#06b6d4' },
        } } };
    </script>
    @include('empresas._estilos')
    <style>
        html, body { background-color: #0a1120; }
        body { font-family: 'Inter', sans-serif; -webkit-font-smoothing: antialiased; color: #e2e8f0; }
        .font-jakarta { font-family: 'Plus Jakarta Sans', sans-serif; }
        .panel { background: #0f172a; border: 1px solid #1e293b; border-radius: .75rem; }
        .admin-focus:focus-visible { outline: 2px solid #06b6d4; outline-offset: 2px; }
        .nav-portal a { padding: .4rem .75rem; border-radius: .5rem; font-size: .875rem; font-weight: 500; color: #94a3b8; }
        .nav-portal a:hover { color: #fff; background: #1e293b; }
        .nav-portal a[aria-current="page"] { color: #fff; background: #1e293b; }
    </style>
</head>
<body class="min-h-screen">
    <header class="border-b border-slate-800 bg-[#0b1222]">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 py-3 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <span class="w-9 h-9 rounded-lg bg-nm-cyan/15 text-nm-cyan font-jakarta font-bold flex items-center justify-center shrink-0" aria-hidden="true">NM</span>
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-white font-jakarta truncate">Portal de RRHH</p>
                    <p class="text-xs text-slate-400 truncate" id="empresa-portal">{{ $contexto->empresa->razon_social }}</p>
                </div>
            </div>
            <nav class="nav-portal flex items-center gap-1" aria-label="Portal">
                <a href="{{ route('portal.inicio') }}" class="admin-focus" @if (request()->routeIs('portal.inicio')) aria-current="page" @endif>Resumen</a>
                <a href="{{ route('portal.colaboradores') }}" class="admin-focus" @if (request()->routeIs('portal.colaboradores')) aria-current="page" @endif>Colaboradores</a>
                <a href="{{ route('portal.evaluaciones') }}" class="admin-focus" @if (request()->routeIs('portal.evaluaciones')) aria-current="page" @endif>Evaluaciones</a>
            </nav>
            <div class="flex items-center gap-3">
                <span class="hidden sm:block text-xs text-slate-400">{{ $contexto->contacto->nombre }}</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn-sec admin-focus !h-9 text-xs">Cerrar sesión</button>
                </form>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 sm:px-6 py-6 sm:py-8">
        @if (session('status'))
            <div class="mb-6 rounded-xl border border-nm-cyan/30 bg-nm-cyan/10 px-4 py-3 text-sm text-cyan-100" role="status">{{ session('status') }}</div>
        @endif
        @yield('content')
    </main>

    <footer class="mx-auto max-w-6xl px-4 sm:px-6 pb-8 text-xs text-slate-500">
        Información de tus colaboradores tratada por encargo de {{ $contexto->empresa->razon_social }} (Ley 21.719). Cada consulta y exportación queda registrada.
    </footer>
</body>
</html>
