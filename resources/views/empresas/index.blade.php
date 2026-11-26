@extends('layouts.admin')

@section('title', 'Empresas')
@section('page_title', 'Empresas')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Empresas'],
    ]" />
@endsection

@section('styles')
    @include('empresas._estilos')
@endsection

@section('content')
@php
    $hayFiltro = request()->filled('q') || request()->filled('estado') || request()->filled('rubro') || request()->filled('tamano');
    $kpis = [
        ['clave' => 'total',                                    'label' => 'Total empresas',  'icon' => 'building-office', 'color' => 'text-cyan-300'],
        ['clave' => \App\Models\Empresa::ESTADO_CLIENTE_ACTIVO, 'label' => 'Clientes activos', 'icon' => 'check-circle',   'color' => 'text-emerald-300'],
        ['clave' => \App\Models\Empresa::ESTADO_PROSPECTO,      'label' => 'Prospectos',       'icon' => 'user-plus',      'color' => 'text-amber-300'],
        ['clave' => \App\Models\Empresa::ESTADO_EX_CLIENTE,     'label' => 'Ex clientes',      'icon' => 'pause-circle',   'color' => 'text-slate-400'],
    ];
@endphp
<div class="space-y-6">

    {{-- ── Encabezado ── --}}
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Empresas</h1>
            <p class="text-sm text-slate-400 mt-1">Clientes y prospectos de NeuroManagement.</p>
        </div>
        <div class="flex gap-2 shrink-0">
            {{-- Exporta lo que se ve: mismos filtros y orden --}}
            <a href="{{ route('empresas.exportar', request()->only(['q', 'estado', 'rubro', 'tamano', 'sort', 'dir'])) }}"
               class="btn-sec admin-focus" id="empresas-exportar" title="Descargar el listado filtrado en CSV para Excel">
                <x-icon name="arrow-down-tray" class="w-4 h-4" /> Exportar CSV
            </a>
            <a href="{{ route('empresas.create') }}" class="btn-pri admin-focus" id="empresa-nueva">
                <span aria-hidden="true" class="text-base leading-none">+</span> Nueva empresa
            </a>
        </div>
    </div>

    {{-- ── Totales por estado ── --}}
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

    {{-- ── Embudo comercial de todas las empresas, por moneda (sin mezclar monedas) ── --}}
    @if ($embudoGlobal->isNotEmpty())
        <section class="panel p-5" aria-labelledby="embudo-titulo" id="embudo-global">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="embudo-titulo" class="text-sm font-semibold text-white">Embudo comercial</h2>
                <p class="text-xs text-slate-400">Todas las empresas · cada moneda por separado</p>
            </div>
            <div class="mt-4 grid sm:grid-cols-2 xl:grid-cols-3 gap-3">
                @foreach ($embudoGlobal as $fila)
                    @php $decimales = $fila->moneda === 'CLP' ? 0 : 2; @endphp
                    <div class="rounded-lg border border-slate-800 px-4 py-3" data-embudo-global="{{ $fila->moneda }}">
                        <p class="text-xs font-medium text-slate-300">{{ $fila->moneda }}</p>
                        <div class="mt-2 grid grid-cols-2 gap-3">
                            <div>
                                <p class="text-xs text-slate-400">En curso ({{ (int) $fila->abiertas }})</p>
                                <p class="mt-0.5 text-base font-semibold text-white tabular-nums">{{ number_format((float) $fila->abierto, $decimales, ',', '.') }}</p>
                            </div>
                            <div>
                                <p class="text-xs text-slate-400">Ganado ({{ (int) $fila->ganadas }})</p>
                                <p class="mt-0.5 text-base font-semibold text-emerald-300 tabular-nums">{{ number_format((float) $fila->ganado, $decimales, ',', '.') }}</p>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ── Búsqueda y filtros ── --}}
    <form method="GET" action="{{ route('empresas.index') }}" id="filter-form" role="search" aria-label="Filtrar empresas">
        <div class="flex flex-col sm:flex-row sm:flex-wrap xl:flex-nowrap gap-2.5">
            <div class="sm:basis-full xl:basis-auto xl:flex-1 min-w-0">
                <label for="search-input" class="sr-only">Buscar por razón social, nombre de fantasía o RUT</label>
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-500" />
                    <input id="search-input" type="search" name="q" value="{{ request('q') }}"
                           placeholder="Buscar razón social, nombre o RUT…" class="nm-input-dark !pl-9" autocomplete="off">
                </div>
            </div>

            <div class="sm:flex-1 xl:flex-none xl:w-44">
                <label for="filter-estado" class="sr-only">Estado</label>
                <select name="estado" id="filter-estado" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todos los estados</option>
                    @foreach (\App\Models\Empresa::ESTADOS as $clave => $etiqueta)
                        <option value="{{ $clave }}" @selected(request('estado') === $clave)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:flex-1 xl:flex-none xl:w-48">
                <label for="filter-rubro" class="sr-only">Rubro</label>
                <select name="rubro" id="filter-rubro" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todos los rubros</option>
                    @foreach ($rubros as $rubro)
                        <option value="{{ $rubro->id }}" @selected((string) request('rubro') === (string) $rubro->id)>{{ $rubro->nombre }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:flex-1 xl:flex-none xl:w-48">
                <label for="filter-tamano" class="sr-only">Tamaño</label>
                <select name="tamano" id="filter-tamano" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todos los tamaños</option>
                    @foreach (\App\Models\Empresa::TAMANOS as $clave => $etiqueta)
                        <option value="{{ $clave }}" @selected(request('tamano') === $clave)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex gap-2 shrink-0">
                <button type="submit" class="btn-sec admin-focus flex-1 sm:flex-none">Buscar</button>
                @if ($hayFiltro)
                    <a href="{{ route('empresas.index') }}" class="btn-sec admin-focus !px-0 w-10" title="Limpiar filtros" aria-label="Limpiar filtros">
                        <x-icon name="x-mark" class="w-4 h-4" />
                    </a>
                @endif
            </div>
        </div>
        <input type="hidden" name="sort" value="{{ request('sort', 'razon_social') }}">
        <input type="hidden" name="dir" value="{{ request('dir', 'asc') }}">
    </form>

    {{-- ── Listado ── --}}
    <div class="panel overflow-hidden">
        @if ($empresas->isEmpty())
            <div class="text-center py-16 px-6" role="status">
                <span class="mx-auto mb-4 w-12 h-12 rounded-xl bg-slate-800 flex items-center justify-center text-slate-400">
                    <x-icon :name="$hayFiltro ? 'search' : 'building-office'" class="w-6 h-6" />
                </span>
                @if ($hayFiltro)
                    <p class="font-semibold text-slate-200">Sin empresas para los filtros seleccionados</p>
                    <p class="text-sm text-slate-400 mt-1">Prueba con otros filtros o términos de búsqueda.</p>
                    <a href="{{ route('empresas.index') }}" class="mt-4 inline-flex items-center gap-2 text-sm font-medium text-slate-300 hover:text-white">
                        <x-icon name="x-mark" class="w-4 h-4" /> Limpiar filtros
                    </a>
                @else
                    <p class="font-semibold text-slate-200">Aún no hay empresas registradas</p>
                    <p class="text-sm text-slate-400 mt-1">Registra la primera para comenzar el directorio de clientes y prospectos.</p>
                    <a href="{{ route('empresas.create') }}" class="btn-pri admin-focus mt-5">
                        <span aria-hidden="true" class="text-base leading-none">+</span> Nueva empresa
                    </a>
                @endif
            </div>
        @else
            {{-- relative: contiene el texto sr-only de los encabezados dentro del área desplazable --}}
            <div class="relative overflow-x-auto">
                <table class="nm-table" aria-label="Listado de empresas">
                    <thead>
                        <tr>
                            <th scope="col">@include('empresas._sort_th', ['col' => 'razon_social', 'label' => 'Empresa'])</th>
                            <th scope="col">Rubro</th>
                            <th scope="col" class="hidden xl:table-cell">@include('empresas._sort_th', ['col' => 'tamano', 'label' => 'Tamaño'])</th>
                            <th scope="col" class="hidden lg:table-cell">Ubicación</th>
                            <th scope="col">@include('empresas._sort_th', ['col' => 'estado', 'label' => 'Estado'])</th>
                            <th scope="col" class="hidden 2xl:table-cell">@include('empresas._sort_th', ['col' => 'fecha_alta', 'label' => 'Alta'])</th>
                            <th scope="col" class="text-right"><span class="sr-only">Acción</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($empresas as $empresa)
                            <tr data-empresa="{{ $empresa->id }}">
                                <td class="min-w-[11rem]">
                                    <a href="{{ route('empresas.show', $empresa) }}"
                                       class="admin-focus block rounded text-[0.9375rem] font-semibold leading-snug text-white hover:text-cyan-200">{{ $empresa->razon_social }}</a>
                                    <p class="text-xs text-slate-400 mt-0.5 tabular-nums">
                                        RUT {{ $empresa->rutFormateado() }}@if ($empresa->nombre_fantasia) · {{ $empresa->nombre_fantasia }}@endif
                                    </p>
                                </td>
                                <td>{{ $empresa->rubro?->nombre ?? '—' }}</td>
                                <td class="hidden xl:table-cell whitespace-nowrap">{{ $empresa->tamano }} <span class="text-slate-500">colab.</span></td>
                                <td class="hidden lg:table-cell">{{ $empresa->ciudad }}<span class="text-slate-500">, {{ $empresa->region }}</span></td>
                                <td><span class="badge badge-{{ $empresa->estado }}">{{ $empresa->estadoLabel() }}</span></td>
                                <td class="hidden 2xl:table-cell text-slate-400 tabular-nums whitespace-nowrap">{{ $empresa->fecha_alta?->format('d/m/Y') ?? '—' }}</td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="{{ route('empresas.show', $empresa) }}"
                                       class="admin-focus inline-flex items-center gap-1 rounded text-sm font-medium text-slate-300 hover:text-white transition-colors"
                                       aria-label="Ver detalle de {{ $empresa->razon_social }}">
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
        @if ($empresas->hasPages())
            <nav class="flex flex-col sm:flex-row items-center justify-between gap-3 px-5 py-4 border-t border-slate-800" aria-label="Paginación">
                <p class="text-xs text-slate-400">
                    Mostrando <span class="text-slate-200 font-medium">{{ $empresas->firstItem() }}</span>–<span class="text-slate-200 font-medium">{{ $empresas->lastItem() }}</span>
                    de <span class="text-slate-200 font-medium">{{ $empresas->total() }}</span> empresas
                </p>
                <div class="flex items-center gap-1 flex-wrap">
                    <a href="{{ $empresas->previousPageUrl() ?? '#' }}" aria-label="Página anterior"
                       class="pg-btn {{ $empresas->onFirstPage() ? 'disabled' : '' }}" @if ($empresas->onFirstPage()) aria-disabled="true" tabindex="-1" @endif>
                        <x-icon name="chevron-left" class="w-4 h-4" />
                    </a>
                    @foreach ($empresas->getUrlRange(max(1, $empresas->currentPage() - 2), min($empresas->lastPage(), $empresas->currentPage() + 2)) as $page => $url)
                        <a href="{{ $url }}" class="pg-btn {{ $page == $empresas->currentPage() ? 'active' : '' }}"
                           @if ($page == $empresas->currentPage()) aria-current="page" @endif>{{ $page }}</a>
                    @endforeach
                    <a href="{{ $empresas->nextPageUrl() ?? '#' }}" aria-label="Página siguiente"
                       class="pg-btn {{ ! $empresas->hasMorePages() ? 'disabled' : '' }}" @if (! $empresas->hasMorePages()) aria-disabled="true" tabindex="-1" @endif>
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
