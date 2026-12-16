<nav class="acc-tabs" aria-label="Secciones de pagos">
    <a href="{{ route('pagos.index') }}" class="acc-tab admin-focus"
       @if (request()->routeIs('pagos.index')) aria-current="page" @endif>
        <x-icon name="credit-card" class="w-4 h-4" /> Pagos
    </a>
    <a href="{{ route('pagos.por-cobrar') }}" class="acc-tab admin-focus" id="tab-por-cobrar"
       @if (request()->routeIs('pagos.por-cobrar')) aria-current="page" @endif>
        <x-icon name="clock" class="w-4 h-4" /> Por cobrar
        <span class="acc-contador tabular-nums {{ ($porCobrar ?? 0) > 0 ? 'alerta' : '' }}">{{ $porCobrar ?? 0 }}</span>
    </a>
</nav>
