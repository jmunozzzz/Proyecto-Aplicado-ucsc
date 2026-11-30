<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>@yield('titulo', 'Evaluación') | NeuroManagement Chile</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='6' fill='%230f172a'/><text x='50%25' y='50%25' dominant-baseline='central' text-anchor='middle' font-size='14' font-family='sans-serif' font-weight='bold' fill='%2306b6d4'>NM</text></svg>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; -webkit-font-smoothing: antialiased; background: #f1f5f9; color: #0f172a; }
        .font-jakarta { font-family: 'Plus Jakarta Sans', sans-serif; }
        .foco:focus-visible { outline: 3px solid #0891b2; outline-offset: 2px; }
        .btn-principal { display: flex; width: 100%; align-items: center; justify-content: center; gap: .5rem; border-radius: .85rem;
            background: #0e7490; color: #fff; font-weight: 600; padding: .9rem 1rem; font-size: 1rem; transition: background .15s; }
        .btn-principal:hover { background: #155e75; }
        .btn-principal:disabled { background: #94a3b8; cursor: not-allowed; }
        .btn-secundario { display: flex; align-items: center; justify-content: center; gap: .5rem; border-radius: .85rem; border: 1.5px solid #cbd5e1;
            background: #fff; color: #334155; font-weight: 600; padding: .85rem 1rem; font-size: 1rem; }
        .btn-secundario:hover { background: #f8fafc; }
        .opcion { display: flex; align-items: flex-start; gap: .75rem; padding: .95rem 1rem; border: 1.5px solid #cbd5e1; border-radius: .85rem;
            background: #fff; font-size: 1rem; line-height: 1.4; cursor: pointer; transition: border-color .15s, background .15s; }
        .opcion:hover { border-color: #64748b; }
        .opcion:has(input:checked) { border-color: #0891b2; background: #ecfeff; box-shadow: 0 0 0 1px #0891b2; }
        .opcion:has(input:focus-visible) { outline: 3px solid #0891b2; outline-offset: 2px; }
        .opcion input { margin-top: .2rem; width: 1.15rem; height: 1.15rem; accent-color: #0e7490; flex-shrink: 0; }
    </style>
</head>
<body class="min-h-screen">
    <main class="mx-auto w-full max-w-xl px-4 py-6 sm:py-10">
        <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
            <header class="bg-slate-900 px-5 py-5 text-white sm:px-6">
                <div class="flex items-center gap-2.5">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-cyan-500 font-jakarta text-xs font-bold" aria-hidden="true">NM</span>
                    <span class="font-jakarta text-sm font-bold">NeuroManagement</span>
                </div>
                @isset($cuestionario)
                    <p class="mt-4 text-xs font-medium text-cyan-300">
                        {{ $cuestionario->modulo->programa->nombre }} · Módulo {{ $cuestionario->modulo->orden }}
                    </p>
                    <p class="mt-1 font-jakarta text-lg font-semibold leading-snug">{{ $cuestionario->titulo }}</p>
                @endisset
            </header>
            <div class="px-5 py-6 sm:px-6">
                @yield('contenido')
            </div>
        </div>
        <p class="mt-5 text-center text-xs text-slate-500">Este enlace es personal: no lo compartas.</p>
    </main>
</body>
</html>
