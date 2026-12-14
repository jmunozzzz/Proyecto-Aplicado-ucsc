@if (session('enlace_equipo'))
    <div class="panel p-4 space-y-2" role="status" id="enlace-equipo">
        <p class="text-sm text-slate-300">Los correos no se envían en este entorno (MAIL_MAILER={{ config('mail.default') }}). Copia el enlace y compártelo con la persona:</p>
        <div class="flex gap-2">
            <input type="text" readonly value="{{ session('enlace_equipo') }}" class="nm-input-dark font-mono text-xs" aria-label="Enlace personal" onclick="this.select()">
        </div>
    </div>
@endif
