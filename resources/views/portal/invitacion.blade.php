<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Activa tu acceso | Portal de RRHH · NeuroManagement Chile</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='6' fill='%230f172a'/><text x='50%25' y='50%25' dominant-baseline='central' text-anchor='middle' font-size='14' font-family='sans-serif' font-weight='bold' fill='%2306b6d4'>NM</text></svg>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { theme: { extend: { colors: { 'nm-cyan': '#06b6d4' } } } };</script>
    <style>
        html, body { background-color: #0a1120; }
        body { font-family: 'Inter', sans-serif; -webkit-font-smoothing: antialiased; }
        .font-jakarta { font-family: 'Plus Jakarta Sans', sans-serif; }
        .nm-field { width: 100%; padding: .75rem 1rem; background: rgba(30,41,59,.6); border: 1.5px solid rgba(71,85,105,.6);
            border-radius: .65rem; font-size: .925rem; color: #f1f5f9; }
        .nm-field:focus { outline: none; border-color: #06b6d4; box-shadow: 0 0 0 4px rgba(6,182,212,.15); }
        .nm-field[aria-invalid="true"] { border-color: #f87171; }
        .focus-ring:focus-visible { outline: 2px solid #22d3ee; outline-offset: 3px; }
    </style>
</head>
<body class="min-h-screen text-slate-100 flex items-center justify-center px-4 py-10">
    <main class="w-full max-w-md">
        <div class="flex items-center gap-3 mb-8">
            <span class="w-11 h-11 rounded-xl bg-nm-cyan text-white font-jakarta font-bold text-sm flex items-center justify-center" aria-hidden="true">NM</span>
            <div class="leading-tight">
                <p class="font-jakarta font-bold text-white">NeuroManagement</p>
                <p class="text-xs text-slate-400">Portal de RRHH</p>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-800 bg-[#0f172a] p-6 sm:p-8">
            <h1 class="font-jakarta text-2xl font-bold text-white">Activa tu acceso</h1>
            <p class="mt-2 text-sm text-slate-400">
                Hola {{ $contacto->nombre }}. Crea tu contraseña para seguir la formación de los colaboradores de
                <span class="text-slate-200">{{ $contacto->empresa?->razon_social }}</span>.
            </p>
            <p class="mt-1 text-xs text-slate-500">Usuario: {{ $contacto->email }}</p>

            <form method="POST" action="{{ $accion }}" class="mt-6 space-y-4" novalidate>
                @csrf
                <div>
                    <label for="password" class="block text-sm font-medium text-slate-300 mb-1.5">Contraseña</label>
                    <input type="password" name="password" id="password" class="nm-field" autocomplete="new-password" required minlength="10"
                           @error('password') aria-invalid="true" aria-describedby="error-password" @enderror>
                    <p class="mt-1.5 text-xs text-slate-500">Al menos 10 caracteres, con letras y números.</p>
                    @error('password')<p class="mt-1.5 text-sm text-rose-300" id="error-password" role="alert">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password_confirmation" class="block text-sm font-medium text-slate-300 mb-1.5">Repite la contraseña</label>
                    <input type="password" name="password_confirmation" id="password_confirmation" class="nm-field" autocomplete="new-password" required>
                </div>
                <button type="submit" class="focus-ring w-full rounded-xl bg-nm-cyan hover:bg-cyan-400 transition-colors py-3 font-semibold text-white">Crear contraseña y entrar</button>
            </form>
        </div>
        <p class="mt-6 text-xs text-slate-500 text-center">El enlace es personal, vence a las 72 horas y sirve una sola vez.</p>
    </main>
</body>
</html>
