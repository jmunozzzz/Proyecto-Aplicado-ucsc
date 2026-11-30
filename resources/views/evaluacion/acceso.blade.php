<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Evaluación del módulo | NeuroManagement Chile</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Inter, system-ui, -apple-system, 'Segoe UI', sans-serif; color: #0f172a; background: transparent; }
        .caja { border: 1.5px solid #cbd5e1; border-radius: 14px; background: #fff; padding: 20px; max-width: 560px; margin: 0 auto; }
        .etiqueta { margin: 0; font-size: 12px; font-weight: 600; color: #0e7490; text-transform: uppercase; letter-spacing: .05em; }
        h1 { margin: 6px 0 0; font-size: 19px; line-height: 1.3; }
        p { margin: 10px 0 0; font-size: 15px; line-height: 1.5; color: #475569; }
        form { margin-top: 16px; display: flex; flex-wrap: wrap; gap: 10px; }
        label { width: 100%; font-size: 14px; font-weight: 600; color: #334155; }
        input[type=email] { flex: 1 1 220px; min-width: 0; padding: 12px 14px; font-size: 16px; border: 1.5px solid #94a3b8; border-radius: 10px; }
        input[type=email]:focus { outline: 3px solid #67e8f9; border-color: #0891b2; }
        input[aria-invalid=true] { border-color: #e11d48; }
        button { flex: 0 0 auto; padding: 12px 18px; font-size: 15px; font-weight: 600; color: #fff; background: #0e7490; border: 0; border-radius: 10px; cursor: pointer; }
        button:hover { background: #155e75; }
        button:focus-visible { outline: 3px solid #67e8f9; outline-offset: 2px; }
        .error { width: 100%; margin: 0; font-size: 14px; color: #be123c; }
        .ok { margin-top: 14px; padding: 12px 14px; border-radius: 10px; background: #ecfdf5; color: #065f46; font-size: 15px; }
    </style>
</head>
<body>
    <div class="caja">
        <p class="etiqueta">Evaluación del módulo</p>
        <h1>{{ $cuestionario->modulo->titulo }}</h1>

        @if (! $cuestionario->publicado())
            <p>La evaluación de este módulo todavía no está disponible.</p>
        @elseif (! empty($enviado))
            <div class="ok" role="status">
                Listo. Si tu correo está inscrito en el programa y ya completaste este módulo, te llegará tu enlace personal en unos minutos.
                Revisa también la carpeta de spam.
            </div>
        @else
            <p>Al completar el módulo te enviamos por correo un enlace personal para responder la evaluación. ¿No lo encuentras? Escribe tu correo y te lo reenviamos.</p>
            <form method="POST" action="{{ route('evaluacion.acceso.solicitar', $cuestionario) }}" novalidate>
                <label for="email">Tu correo</label>
                <input type="email" id="email" name="email" autocomplete="email" required maxlength="255"
                       value="{{ $email ?? '' }}" placeholder="nombre@empresa.cl"
                       @if (! empty($error)) aria-invalid="true" aria-describedby="error-email" @endif>
                <button type="submit">Reenviar mi enlace</button>
                @if (! empty($error))<p class="error" id="error-email" role="alert">{{ $error }}</p>@endif
            </form>
        @endif
    </div>
</body>
</html>
