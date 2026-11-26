@extends('layouts.admin')

@section('title', 'Ventas e ingresos')
@section('page_title', 'Ventas e ingresos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Ventas e ingresos'],
    ]" />
@endsection

@section('styles')
<style>
    /* ── Tarjetas KPI ── */
    .stat-card {
        background: #0f172a;
        border: 1px solid #1e293b;
        border-radius: .75rem;
        padding: 1rem 1.125rem;
    }

    /* ── Campos del filtro ── */
    .nm-input-dark {
        width: 100%;
        height: 2.5rem;
        background: #0b1222;
        border: 1px solid #334155;
        border-radius: .5rem;
        color: #e2e8f0;
        padding: 0 .85rem;
        font-size: .875rem;
        font-family: 'Inter', sans-serif;
        color-scheme: dark;
        transition: border-color .15s;
    }
    .nm-input-dark:hover { border-color: #475569; }
    .nm-input-dark:focus { outline: none; border-color: #06b6d4; }

    /* ── Tabla ── */
    .nm-table { width: 100%; min-width: 560px; border-collapse: collapse; }
    .nm-table thead tr { border-bottom: 1px solid #1e293b; }
    .nm-table th {
        padding: .75rem 1rem; text-align: left;
        font-size: .75rem; font-weight: 500;
        color: #94a3b8; white-space: nowrap;
    }
    .nm-table tbody tr { border-bottom: 1px solid #172033; }
    .nm-table tbody tr:last-child { border-bottom: none; }
    .nm-table td { padding: .9rem 1rem; font-size: .875rem; vertical-align: middle; color: #cbd5e1; }

    /* ── Gráficos de barras (una serie) ── */
    .chart { position: relative; }
    .chart-plot { position: relative; height: 11rem; margin-left: 3rem; }
    .chart-grid { position: absolute; left: 0; right: 0; height: 1px; background: #1e293b; }
    .chart-grid.is-base { background: #334155; }
    .chart-tick {
        position: absolute; right: calc(100% + .5rem); bottom: 0; transform: translateY(50%);
        font-size: .6875rem; color: #94a3b8; white-space: nowrap; font-variant-numeric: tabular-nums;
    }
    .chart-bars { position: absolute; inset: 0; display: flex; align-items: flex-end; gap: 2px; }
    .chart-slot {
        flex: 1 1 0; min-width: 0; height: 100%;
        display: flex; align-items: flex-end; justify-content: center; outline: none;
    }
    .chart-bar {
        display: block; width: 100%; max-width: 24px;
        background: #0891b2; border-radius: 4px 4px 0 0; transition: background .12s;
    }
    .chart-slot:hover .chart-bar, .chart-slot:focus-visible .chart-bar { background: #22d3ee; }
    .chart-slot:focus-visible .chart-bar { outline: 2px solid #22d3ee; outline-offset: 2px; }
    .chart-xlabels { display: flex; gap: 2px; margin-left: 3rem; margin-top: .4rem; }
    .chart-xlabels span {
        flex: 1 1 0; min-width: 0; text-align: center; white-space: nowrap; overflow: visible;
        font-size: .6875rem; color: #94a3b8; font-variant-numeric: tabular-nums;
    }
    @media (max-width: 639px) {
        .chart-xlabels span.is-sec { visibility: hidden; }
    }
    .chart-tip {
        position: absolute; z-index: 5; pointer-events: none; transform: translate(-50%, -100%);
        padding: .35rem .55rem; border-radius: .375rem; white-space: nowrap;
        background: #1e293b; border: 1px solid #334155; font-size: .75rem; line-height: 1.3;
    }
    .chart-tip-valor { display: block; color: #fff; font-weight: 600; }
    .chart-tip-label { display: block; color: #94a3b8; }

    /* ── Gráfico de torta (ingresos por curso) ── */
    .torta { position: relative; }
    .torta-slice {
        stroke: #0f172a; stroke-width: 2; stroke-linejoin: round;   /* separación de 2px entre porciones */
        outline: none; transition: opacity .12s;
    }
    .torta-svg:hover .torta-slice:not(:hover) { opacity: .55; }
    .torta-slice:focus-visible { stroke: #e2e8f0; }

    /* ── Paginación ── */
    .pg-btn {
        display: inline-flex; align-items: center; justify-content: center;
        min-width: 2rem; height: 2rem; padding: 0 .5rem;
        border-radius: .375rem; font-size: .8rem; font-weight: 500;
        border: 1px solid #334155; color: #cbd5e1; background: transparent;
        text-decoration: none; transition: background .15s, color .15s;
    }
    .pg-btn:hover  { background: #1e293b; color: #fff; }
    .pg-btn.active { background: #0891b2; color: #fff; border-color: #0891b2; }
    .pg-btn.disabled { opacity: .35; pointer-events: none; }
</style>
@endsection

@section('content')
@php
    // Formato de importes: CLP sin decimales; otras monedas con 2 decimales.
    $formatoImporte = fn ($monto, string $moneda) => number_format((float) $monto, $moneda === 'CLP' ? 0 : 2, ',', '.');
    $mediosPago = [
        'mercado_pago'  => 'Mercado Pago',
        'stripe'        => 'Stripe',
        'transferencia' => 'Transferencia',
        'otro'          => 'Otro',
    ];
    $hayFiltro = request()->filled('desde') || request()->filled('hasta');
@endphp
<div class="space-y-6">

    {{-- ── Encabezado ── --}}
    <div class="min-w-0">
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Ventas e ingresos</h1>
        <p class="text-sm text-slate-400 mt-1">Pagos aprobados registrados en el panel, por moneda.</p>
    </div>

    @if (! $hayPagos)
        {{-- ── Estado vacío: no hay pagos aprobados en el panel ── --}}
        <div class="panel text-center py-16 px-6" role="status">
            <span class="mx-auto mb-4 w-12 h-12 rounded-xl bg-slate-800 flex items-center justify-center text-slate-400">
                <x-icon name="chart-bar" class="w-6 h-6" />
            </span>
            <p class="font-semibold text-slate-200">Aún no hay pagos aprobados en el panel</p>
        </div>
    @else
        {{-- ── Filtro por fecha ── --}}
        <form method="GET" action="{{ route('ventas.index') }}" id="filter-form" role="search" aria-label="Filtrar pagos por fecha">
            <div class="flex flex-col sm:flex-row sm:items-end gap-2.5">
                <div class="sm:w-48">
                    <label for="filter-desde" class="block text-xs font-medium text-slate-400 mb-1.5">Desde</label>
                    <input type="date" name="desde" id="filter-desde" value="{{ request('desde') }}" class="nm-input-dark">
                </div>
                <div class="sm:w-48">
                    <label for="filter-hasta" class="block text-xs font-medium text-slate-400 mb-1.5">Hasta</label>
                    <input type="date" name="hasta" id="filter-hasta" value="{{ request('hasta') }}" class="nm-input-dark">
                </div>
                @if (request()->filled('moneda'))
                    <input type="hidden" name="moneda" value="{{ request('moneda') }}">
                @endif
                <div class="flex gap-2 shrink-0">
                    <button type="submit" id="filter-submit"
                            class="admin-focus flex-1 sm:flex-none inline-flex items-center justify-center h-10 px-4 rounded-lg
                                   border border-slate-700 text-slate-200 text-sm font-medium hover:bg-slate-800 transition-colors">
                        Filtrar
                    </button>
                    @if ($hayFiltro)
                        <a href="{{ route('ventas.index') }}" id="filter-clear"
                           class="admin-focus inline-flex items-center justify-center w-10 h-10 rounded-lg border border-slate-700 text-slate-400
                                  hover:bg-slate-800 hover:text-white transition-colors"
                           title="Limpiar filtro" aria-label="Limpiar filtro">
                            <x-icon name="x-mark" class="w-4 h-4" />
                        </a>
                    @endif
                </div>
            </div>
            @if ($errors->any())
                <p class="mt-2 text-sm text-rose-300" role="alert">{{ $errors->first() }}</p>
            @endif
        </form>

        @if ($porMoneda->isEmpty())
            <div class="panel text-center py-12 px-6" role="status">
                <p class="font-semibold text-slate-200">Sin pagos aprobados en el período seleccionado</p>
                <a href="{{ route('ventas.index') }}"
                   class="mt-4 inline-flex items-center gap-2 text-sm font-medium text-slate-300 hover:text-white">
                    <x-icon name="x-mark" class="w-4 h-4" /> Limpiar filtro
                </a>
            </div>
        @else
            {{-- ── KPI por moneda (nunca se suman monedas distintas) ── --}}
            <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
                @foreach ($porMoneda as $fila)
                    <div class="stat-card" data-kpi="pagos-{{ $fila->moneda }}">
                        <div class="flex items-start gap-2 min-w-0">
                            <x-icon name="check-circle" class="w-4 h-4 mt-0.5 shrink-0 text-emerald-300" />
                            <p class="text-sm text-slate-400 leading-snug">Pagos aprobados ({{ $fila->moneda }})</p>
                        </div>
                        <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums leading-none">{{ number_format((int) $fila->pagos, 0, ',', '.') }}</p>
                    </div>
                    <div class="stat-card" data-kpi="importe-{{ $fila->moneda }}">
                        <div class="flex items-start gap-2 min-w-0">
                            <x-icon name="chart-bar" class="w-4 h-4 mt-0.5 shrink-0 text-cyan-300" />
                            <p class="text-sm text-slate-400 leading-snug">Importe cobrado ({{ $fila->moneda }})</p>
                        </div>
                        <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums leading-none">
                            {{ $formatoImporte($fila->importe, $fila->moneda) }}<span class="text-lg font-medium text-slate-400"> {{ $fila->moneda }}</span>
                        </p>
                    </div>
                @endforeach
            </div>

            {{-- ── Gráficos por período (una moneda a la vez) ── --}}
            @if ($graficos)
                @php
                    $fmtMes = fn ($d) => ucfirst(['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'][$d->month]) . ' ' . $d->format('Y');
                    $periodoTexto = $graficos['por_defecto']
                        ? 'Últimos 6 meses (' . $fmtMes($graficos['inicio']) . ' – ' . $fmtMes($graficos['fin']) . ')'
                        : 'Del ' . $graficos['inicio']->format('d/m/Y') . ' al ' . $graficos['fin']->format('d/m/Y');
                    $agrupacionTexto = $graficos['agrupacion'] === 'dia' ? 'por día' : 'por mes';
                @endphp
                <section class="space-y-3" aria-label="Gráficos por período">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <p class="text-sm text-slate-400" id="graficos-periodo">
                            <span class="text-slate-200">{{ $periodoTexto }}</span> · {{ $agrupacionTexto }}
                        </p>

                        @if (count($graficos['monedas']) > 1)
                            <form method="GET" action="{{ route('ventas.index') }}" id="moneda-form" class="flex items-center gap-2">
                                @foreach (['desde', 'hasta'] as $campoFecha)
                                    @if (request()->filled($campoFecha))
                                        <input type="hidden" name="{{ $campoFecha }}" value="{{ request($campoFecha) }}">
                                    @endif
                                @endforeach
                                <label for="filter-moneda" class="text-sm text-slate-400">Moneda</label>
                                <select name="moneda" id="filter-moneda" class="nm-input-dark !w-28"
                                        onchange="this.form.submit()">
                                    @foreach ($graficos['monedas'] as $m)
                                        <option value="{{ $m }}" @selected($m === $graficos['moneda'])>{{ $m }}</option>
                                    @endforeach
                                </select>
                                <noscript><button type="submit" class="text-sm text-slate-300">Ver</button></noscript>
                            </form>
                        @else
                            <p class="text-sm text-slate-400">Moneda: <span class="text-slate-200 font-medium" id="grafico-moneda">{{ $graficos['moneda'] }}</span></p>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 sm:gap-4">
                        @if ($graficos['hay_datos'])
                            @include('ventas._grafico_barras', [
                                'id' => 'grafico-importe', 'titulo' => 'Importe cobrado por período (' . $graficos['moneda'] . ')',
                                'tramos' => $graficos['tramos'], 'campo' => 'importe', 'moneda' => $graficos['moneda'],
                            ])
                        @else
                            <div class="panel text-center py-10 px-6 flex items-center justify-center" role="status">
                                <p class="text-sm text-slate-300">Sin pagos aprobados en {{ $graficos['moneda'] }} para este período.</p>
                            </div>
                        @endif
                        @include('ventas._grafico_torta', [
                            'id' => 'grafico-cursos', 'titulo' => 'Ingresos cobrados por curso (' . $graficos['moneda'] . ')',
                            'torta' => $graficos['torta'], 'moneda' => $graficos['moneda'],
                        ])
                    </div>
                </section>
            @endif

            {{-- ── Pagos recientes ── --}}
            <div class="panel overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="nm-table" aria-label="Pagos aprobados recientes">
                        <thead>
                            <tr>
                                <th scope="col">Fecha</th>
                                <th scope="col">Curso</th>
                                <th scope="col" class="text-right">Importe</th>
                                <th scope="col">Medio</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pagos as $pago)
                                @php
                                    $cursos = $pago->venta?->detalles
                                        ->map(fn ($d) => $d->programa?->nombre)
                                        ->filter()->unique()->implode(', ');
                                @endphp
                                <tr>
                                    <td class="tabular-nums whitespace-nowrap">{{ $pago->fecha?->format('d/m/Y H:i') ?? '—' }}</td>
                                    <td class="{{ $cursos ? 'text-slate-100' : 'text-slate-400' }}">{{ $cursos ?: 'Sin curso' }}</td>
                                    <td class="text-right tabular-nums whitespace-nowrap text-slate-100">
                                        {{ $formatoImporte($pago->monto, $pago->moneda) }} <span class="text-slate-400">{{ $pago->moneda }}</span>
                                    </td>
                                    <td>{{ $mediosPago[$pago->medio] ?? $pago->medio }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- ── Paginación ── --}}
                @if ($pagos->hasPages())
                    <nav class="flex flex-col sm:flex-row items-center justify-between gap-3 px-5 py-4 border-t border-slate-800" aria-label="Paginación">
                        <p class="text-xs text-slate-400">
                            Mostrando
                            <span class="text-slate-200 font-medium">{{ $pagos->firstItem() }}</span>–<span class="text-slate-200 font-medium">{{ $pagos->lastItem() }}</span>
                            de <span class="text-slate-200 font-medium">{{ $pagos->total() }}</span> pagos
                        </p>
                        <div class="flex items-center gap-1 flex-wrap">
                            <a href="{{ $pagos->previousPageUrl() ?? '#' }}" aria-label="Página anterior"
                               class="pg-btn {{ $pagos->onFirstPage() ? 'disabled' : '' }}" @if ($pagos->onFirstPage()) aria-disabled="true" tabindex="-1" @endif>
                                <x-icon name="chevron-left" class="w-4 h-4" />
                            </a>
                            @foreach ($pagos->getUrlRange(max(1, $pagos->currentPage() - 2), min($pagos->lastPage(), $pagos->currentPage() + 2)) as $page => $url)
                                <a href="{{ $url }}" class="pg-btn {{ $page == $pagos->currentPage() ? 'active' : '' }}"
                                   @if ($page == $pagos->currentPage()) aria-current="page" @endif>{{ $page }}</a>
                            @endforeach
                            <a href="{{ $pagos->nextPageUrl() ?? '#' }}" aria-label="Página siguiente"
                               class="pg-btn {{ ! $pagos->hasMorePages() ? 'disabled' : '' }}" @if (! $pagos->hasMorePages()) aria-disabled="true" tabindex="-1" @endif>
                                <x-icon name="chevron-right" class="w-4 h-4" />
                            </a>
                        </div>
                    </nav>
                @endif
            </div>
        @endif
    @endif
</div>
@endsection

@section('scripts')
<script>
    // Tooltip de los gráficos: valor y período de la barra bajo el puntero o con foco de teclado.
    document.querySelectorAll('[data-chart]').forEach((chart) => {
        const tip = chart.querySelector('.chart-tip');
        const valor = tip.querySelector('.chart-tip-valor');
        const label = tip.querySelector('.chart-tip-label');

        const mostrar = (slot) => {
            valor.textContent = slot.dataset.tipValor;
            label.textContent = slot.dataset.tipLabel;
            tip.hidden = false;
            const c = chart.getBoundingClientRect();
            const bar = slot.querySelector('.chart-bar').getBoundingClientRect();
            const s = slot.getBoundingClientRect();
            const x = Math.min(Math.max(s.left + s.width / 2 - c.left, tip.offsetWidth / 2), c.width - tip.offsetWidth / 2);
            tip.style.left = x + 'px';
            tip.style.top = (Math.min(bar.top, s.bottom) - c.top - 6) + 'px';
        };
        const ocultar = () => { tip.hidden = true; };

        chart.querySelectorAll('.chart-slot').forEach((slot) => {
            slot.addEventListener('pointerenter', () => mostrar(slot));
            slot.addEventListener('focus', () => mostrar(slot));
            slot.addEventListener('pointerleave', ocultar);
            slot.addEventListener('blur', ocultar);
        });
    });

    // Tooltip del gráfico de torta: curso, importe y porcentaje de la porción bajo el puntero o con foco.
    document.querySelectorAll('[data-torta]').forEach((torta) => {
        const tip = torta.querySelector('.chart-tip');
        const nombre = tip.querySelector('.chart-tip-valor');
        const detalle = tip.querySelector('.chart-tip-label');

        const mostrar = (slice, x, y) => {
            nombre.textContent = slice.dataset.tipLabel;
            detalle.textContent = slice.dataset.tipValor;
            tip.hidden = false;
            const c = torta.getBoundingClientRect();
            const left = Math.min(Math.max(x - c.left, tip.offsetWidth / 2), c.width - tip.offsetWidth / 2);
            tip.style.left = left + 'px';
            tip.style.top = Math.max(y - c.top - 10, tip.offsetHeight) + 'px';
        };
        const ocultar = () => { tip.hidden = true; };

        torta.querySelectorAll('.torta-slice').forEach((slice) => {
            slice.addEventListener('pointermove', (e) => mostrar(slice, e.clientX, e.clientY));
            slice.addEventListener('focus', () => {
                const b = slice.getBoundingClientRect();
                mostrar(slice, b.left + b.width / 2, b.top + b.height / 2);
            });
            slice.addEventListener('pointerleave', ocultar);
            slice.addEventListener('blur', ocultar);
        });
    });
</script>
@endsection
