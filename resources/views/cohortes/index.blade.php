@extends('layouts.admin')

@section('title', 'Cohortes')
@section('page_title', 'Cohortes')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Cohortes'],
    ]" />
@endsection

@section('styles')
    @include('cohortes._estilos')
@endsection

@section('content')
@php
    $hayFiltro = request()->filled('q') || request()->filled('programa') || request()->filled('empresa') || request()->filled('estado') || request()->filled('sence');
    $kpis = [
        ['clave' => 'total',        'label' => 'Total cohortes',     'icon' => 'user-group',           'color' => 'text-cyan-300'],
        ['clave' => 'planificada',  'label' => 'Planificadas',       'icon' => 'calendar',             'color' => 'text-cyan-300'],
        ['clave' => 'activa',       'label' => 'Activas',            'icon' => 'check-circle',         'color' => 'text-emerald-300'],
        ['clave' => 'alerta_sence', 'label' => 'Con pendientes SENCE', 'icon' => 'exclamation-triangle', 'color' => 'text-amber-300'],
    ];
@endphp
<div class="space-y-6">

    {{-- ── Encabezado ── --}}
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Cohortes</h1>
            <p class="text-sm text-slate-400 mt-1">Ediciones de cada programa: fechas, cupos, participantes y datos SENCE.</p>
        </div>
        @can('create', \App\Models\Cohorte::class)
            <a href="{{ route('cohortes.create') }}" class="btn-pri admin-focus shrink-0" id="cohorte-nueva">
                <span aria-hidden="true" class="text-base leading-none">+</span> Nueva cohorte
            </a>
        @endcan
    </div>

    {{-- ── Totales ── --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
        @foreach ($kpis as $k)
            <div class="stat-card" data-kpi="{{ $k['clave'] }}">
                <div class="flex items-start gap-2 min-w-0">
                    <x-icon :name="$k['icon']" class="w-4 h-4 mt-0.5 shrink-0 {{ $k['color'] }}" />
                    <p class="text-sm text-slate-400 leading-snug">{{ $k['label'] }}</p>
                </div>
                <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums leading-none">
                    {{ number_format($totales[$k['clave']] ?? 0, 0, ',', '.') }}
                </p>
            </div>
        @endforeach
    </div>

    {{-- ── Búsqueda y filtros ── --}}
    <form method="GET" action="{{ route('cohortes.index') }}" id="filter-form" role="search" aria-label="Filtrar cohortes">
        <div class="flex flex-col sm:flex-row sm:flex-wrap xl:flex-nowrap gap-2.5">
            <div class="sm:basis-full xl:basis-auto xl:flex-1 min-w-0">
                <label for="search-input" class="sr-only">Buscar por nombre, código, código SENCE o folio</label>
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-500" />
                    <input id="search-input" type="search" name="q" value="{{ request('q') }}"
                           placeholder="Buscar nombre, código o folio SENCE…" class="nm-input-dark !pl-9" autocomplete="off">
                </div>
            </div>

            <div class="sm:flex-1 xl:flex-none xl:w-52">
                <label for="filter-programa" class="sr-only">Programa</label>
                <select name="programa" id="filter-programa" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todos los programas</option>
                    @foreach ($programas as $programa)
                        <option value="{{ $programa->id }}" @selected((string) request('programa') === (string) $programa->id)>{{ $programa->nombre }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:flex-1 xl:flex-none xl:w-52">
                <label for="filter-empresa" class="sr-only">Empresa</label>
                <select name="empresa" id="filter-empresa" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todas las empresas</option>
                    <option value="abierta" @selected(request('empresa') === 'abierta')>Abiertas (sin empresa)</option>
                    @foreach ($empresas as $empresa)
                        <option value="{{ $empresa->id }}" @selected((string) request('empresa') === (string) $empresa->id)>{{ $empresa->razon_social }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:flex-1 xl:flex-none xl:w-44">
                <label for="filter-estado" class="sr-only">Estado</label>
                <select name="estado" id="filter-estado" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todos los estados</option>
                    @foreach (\App\Models\Cohorte::ESTADOS as $clave => $etiqueta)
                        <option value="{{ $clave }}" @selected(request('estado') === $clave)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:flex-1 xl:flex-none xl:w-48">
                <label for="filter-sence" class="sr-only">SENCE</label>
                <select name="sence" id="filter-sence" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">SENCE: todas</option>
                    <option value="alerta" @selected(request('sence') === 'alerta')>Con pendientes SENCE</option>
                </select>
            </div>

            <div class="flex gap-2 shrink-0">
                <button type="submit" class="btn-sec admin-focus flex-1 sm:flex-none">Buscar</button>
                @if ($hayFiltro)
                    <a href="{{ route('cohortes.index') }}" class="btn-sec admin-focus !px-0 w-10" title="Limpiar filtros" aria-label="Limpiar filtros">
                        <x-icon name="x-mark" class="w-4 h-4" />
                    </a>
                @endif
            </div>
        </div>
        <input type="hidden" name="sort" value="{{ request('sort', 'fecha_inicio') }}">
        <input type="hidden" name="dir" value="{{ request('dir', request('sort', 'fecha_inicio') === 'fecha_inicio' ? 'desc' : 'asc') }}">
    </form>

    {{-- ── Listado ── --}}
    <div class="panel overflow-hidden">
        @if ($cohortes->isEmpty())
            <div class="text-center py-16 px-6" role="status">
                <span class="mx-auto mb-4 w-12 h-12 rounded-xl bg-slate-800 flex items-center justify-center text-slate-400">
                    <x-icon :name="$hayFiltro ? 'search' : 'user-group'" class="w-6 h-6" />
                </span>
                @if ($hayFiltro)
                    <p class="font-semibold text-slate-200">Sin cohortes para los filtros seleccionados</p>
                    <p class="text-sm text-slate-400 mt-1">Prueba con otros filtros o términos de búsqueda.</p>
                    <a href="{{ route('cohortes.index') }}" class="mt-4 inline-flex items-center gap-2 text-sm font-medium text-slate-300 hover:text-white">
                        <x-icon name="x-mark" class="w-4 h-4" /> Limpiar filtros
                    </a>
                @else
                    <p class="font-semibold text-slate-200">Aún no hay cohortes</p>
                    <p class="text-sm text-slate-400 mt-1">Crea la primera edición de un programa para inscribir participantes y asignarla a los cupos de contrato.</p>
                    @can('create', \App\Models\Cohorte::class)
                        <a href="{{ route('cohortes.create') }}" class="btn-pri admin-focus mt-5">
                            <span aria-hidden="true" class="text-base leading-none">+</span> Nueva cohorte
                        </a>
                    @endcan
                @endif
            </div>
        @else
            <div class="relative overflow-x-auto">
                <table class="nm-table" aria-label="Listado de cohortes">
                    <thead>
                        <tr>
                            <th scope="col">@include('cohortes._sort_th', ['col' => 'nombre', 'label' => 'Cohorte'])</th>
                            <th scope="col" class="hidden lg:table-cell">Empresa</th>
                            <th scope="col">@include('cohortes._sort_th', ['col' => 'fecha_inicio', 'label' => 'Fechas'])</th>
                            <th scope="col">Cupos</th>
                            <th scope="col">@include('cohortes._sort_th', ['col' => 'estado', 'label' => 'Estado'])</th>
                            <th scope="col" class="hidden xl:table-cell">SENCE</th>
                            <th scope="col" class="text-right"><span class="sr-only">Acción</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($cohortes as $cohorte)
                            @php
                                $o = $ocupacion[$cohorte->id] ?? ['ocupados' => 0];
                                $pct = $cohorte->cupos ? min(100, round($o['ocupados'] / $cohorte->cupos * 100)) : 0;
                                $faltan = $cohorte->faltantesSence();
                            @endphp
                            <tr data-cohorte="{{ $cohorte->id }}">
                                <td class="min-w-[12rem]">
                                    <a href="{{ route('cohortes.show', $cohorte) }}"
                                       class="admin-focus block rounded text-[0.9375rem] font-semibold leading-snug text-white hover:text-cyan-200">{{ $cohorte->nombre }}</a>
                                    <p class="text-xs text-slate-400 mt-0.5">
                                        @if ($cohorte->codigo)<span class="tabular-nums">{{ $cohorte->codigo }}</span> · @endif{{ $cohorte->programa?->nombre ?? 'Programa no disponible' }}
                                    </p>
                                </td>
                                <td class="hidden lg:table-cell">
                                    {{ $cohorte->empresa?->razon_social ?? '' }}
                                    @unless ($cohorte->empresa)<span class="text-slate-500">Abierta</span>@endunless
                                </td>
                                <td class="tabular-nums whitespace-nowrap text-slate-300">
                                    {{ $cohorte->fecha_inicio?->format('d/m/Y') ?? '—' }}
                                    <span class="block text-xs text-slate-500">al {{ $cohorte->fecha_fin?->format('d/m/Y') ?? '—' }}</span>
                                </td>
                                <td class="min-w-[7rem]" data-ocupacion="{{ $o['ocupados'] }}/{{ $cohorte->cupos }}">
                                    <span class="tabular-nums">{{ $o['ocupados'] }} / {{ $cohorte->cupos ?? '—' }}</span>
                                    @if ($cohorte->cupos)
                                        <div class="barra mt-1.5 {{ $o['ocupados'] >= $cohorte->cupos ? 'llena' : '' }}" aria-hidden="true"><span style="width: {{ $pct }}%"></span></div>
                                    @endif
                                </td>
                                <td><span class="badge badge-{{ $cohorte->estado }}">{{ $cohorte->estadoLabel() }}</span></td>
                                <td class="hidden xl:table-cell">
                                    @if ($cohorte->tieneAlertaSence())
                                        <span class="sence-alerta" data-sence="alerta" title="Falta {{ implode(' y ', $faltan) }}">
                                            <x-icon name="exclamation-triangle" class="w-4 h-4" /> Falta {{ implode(' y ', $faltan) }}
                                        </span>
                                    @elseif ($cohorte->requiereSence())
                                        <span class="sence-ok" data-sence="ok"><x-icon name="check-circle" class="w-4 h-4" /> Completo</span>
                                    @else
                                        <span class="text-xs text-slate-500">No aplica</span>
                                    @endif
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="{{ route('cohortes.show', $cohorte) }}"
                                       class="admin-focus inline-flex items-center gap-1 rounded text-sm font-medium text-slate-300 hover:text-white transition-colors"
                                       aria-label="Ver detalle de {{ $cohorte->nombre }}">
                                        Ver detalle <x-icon name="chevron-right" class="w-4 h-4" />
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        {{-- ── Paginación ── --}}
        @if ($cohortes->hasPages())
            <nav class="flex flex-col sm:flex-row items-center justify-between gap-3 px-5 py-4 border-t border-slate-800" aria-label="Paginación">
                <p class="text-xs text-slate-400">
                    Mostrando <span class="text-slate-200 font-medium">{{ $cohortes->firstItem() }}</span>–<span class="text-slate-200 font-medium">{{ $cohortes->lastItem() }}</span>
                    de <span class="text-slate-200 font-medium">{{ $cohortes->total() }}</span> cohortes
                </p>
                <div class="flex items-center gap-1 flex-wrap">
                    <a href="{{ $cohortes->previousPageUrl() ?? '#' }}" aria-label="Página anterior"
                       class="pg-btn {{ $cohortes->onFirstPage() ? 'disabled' : '' }}" @if ($cohortes->onFirstPage()) aria-disabled="true" tabindex="-1" @endif>
                        <x-icon name="chevron-left" class="w-4 h-4" />
                    </a>
                    @foreach ($cohortes->getUrlRange(max(1, $cohortes->currentPage() - 2), min($cohortes->lastPage(), $cohortes->currentPage() + 2)) as $page => $url)
                        <a href="{{ $url }}" class="pg-btn {{ $page == $cohortes->currentPage() ? 'active' : '' }}"
                           @if ($page == $cohortes->currentPage()) aria-current="page" @endif>{{ $page }}</a>
                    @endforeach
                    <a href="{{ $cohortes->nextPageUrl() ?? '#' }}" aria-label="Página siguiente"
                       class="pg-btn {{ ! $cohortes->hasMorePages() ? 'disabled' : '' }}" @if (! $cohortes->hasMorePages()) aria-disabled="true" tabindex="-1" @endif>
                        <x-icon name="chevron-right" class="w-4 h-4" />
                    </a>
                </div>
            </nav>
        @endif
    </div>
</div>
@endsection

@section('scripts')
<script>
    // Búsqueda con espera: envía al dejar de escribir
    (function () {
        const campo = document.getElementById('search-input');
        let espera;
        campo?.addEventListener('input', () => {
            clearTimeout(espera);
            espera = setTimeout(() => document.getElementById('filter-form').submit(), 600);
        });
    })();
</script>
@endsection
