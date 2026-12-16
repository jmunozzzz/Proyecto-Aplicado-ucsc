@extends('layouts.admin')

@section('title', 'Gestión de accesos')
@section('page_title', 'Gestión de accesos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Gestión de accesos'],
    ]" />
@endsection

@section('styles')
    @include('accesos._estilos')
@endsection

@use('App\Services\Accesos\ConsultaAccesos')
@use('Illuminate\Support\Carbon')

@section('content')
@php
    $hayFiltro = collect(['q', 'programa', 'cohorte', 'empresa', 'origen', 'estado'])->contains(fn ($f) => request()->filled($f));
    $kpis = [
        ['clave' => ConsultaAccesos::ESTADO_ACTIVO,    'label' => 'Con acceso activo',       'icon' => 'check-circle',         'color' => 'text-emerald-300'],
        ['clave' => ConsultaAccesos::ESTADO_PENDIENTE, 'label' => 'Pendientes en Systeme',   'icon' => 'clock',                'color' => 'text-cyan-300'],
        ['clave' => 'sin_acceso',                      'label' => 'Suspendidos o revocados', 'icon' => 'pause-circle',         'color' => 'text-amber-300'],
        ['clave' => 'problemas',                       'label' => 'Requieren atención',      'icon' => 'exclamation-triangle', 'color' => 'text-orange-300'],
    ];
    $totales['sin_acceso'] = ($totales[ConsultaAccesos::ESTADO_SUSPENDIDO] ?? 0) + ($totales[ConsultaAccesos::ESTADO_REVOCADO] ?? 0);
    $fecha = fn ($valor) => $valor ? \App\Support\Fecha::local($valor)->format('d/m/Y') : '—';
@endphp
<div class="space-y-6">

    {{-- ── Encabezado ── --}}
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Gestión de accesos</h1>
            <p class="text-sm text-slate-400 mt-1">Quién tiene acceso a cada curso y por qué vía: matrícula directa en Systeme.io o licencia de empresa.</p>
        </div>
        @unless ($migracionPendiente)
            <a href="{{ route('accesos.otorgar') }}" class="btn-pri admin-focus shrink-0" id="acceso-dar">
                <span aria-hidden="true" class="text-base leading-none">+</span> Dar acceso
            </a>
        @endunless
    </div>

    @if ($migracionPendiente)
        <div class="panel p-4 border-amber-500/30 text-sm text-amber-100" role="note">Faltan tablas del módulo (inscripciones, licencias u operaciones de Systeme.io). Ejecuta las migraciones pendientes.</div>
    @endif

    @include('accesos._tabs')

    {{-- ── Totales ── --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
        @foreach ($kpis as $k)
            @if ($k['clave'] === 'problemas')
                <a href="{{ route('accesos.problemas') }}" class="stat-card admin-focus block hover:border-slate-600" data-kpi="{{ $k['clave'] }}">
            @else
                <div class="stat-card" data-kpi="{{ $k['clave'] }}">
            @endif
                <div class="flex items-start gap-2 min-w-0">
                    <x-icon :name="$k['icon']" class="w-4 h-4 mt-0.5 shrink-0 {{ $k['color'] }}" />
                    <p class="text-sm text-slate-400 leading-snug">{{ $k['label'] }}</p>
                </div>
                <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums leading-none">
                    {{ number_format($totales[$k['clave']] ?? 0, 0, ',', '.') }}
                </p>
            @if ($k['clave'] === 'problemas')
                </a>
            @else
                </div>
            @endif
        @endforeach
    </div>

    {{-- ── Búsqueda y filtros ── --}}
    <form method="GET" action="{{ route('accesos.index') }}" id="filter-form" role="search" aria-label="Filtrar accesos">
        <div class="flex flex-col sm:flex-row sm:flex-wrap gap-2.5">
            <div class="sm:basis-full xl:basis-auto xl:flex-1 min-w-0">
                <label for="search-input" class="sr-only">Buscar por nombre o correo</label>
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-500" />
                    <input id="search-input" type="search" name="q" value="{{ request('q') }}"
                           placeholder="Buscar nombre o correo…" class="nm-input-dark !pl-9" autocomplete="off">
                </div>
            </div>

            <div class="sm:flex-1 xl:flex-none xl:w-52">
                <label for="filter-programa" class="sr-only">Curso</label>
                <select name="programa" id="filter-programa" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todos los cursos</option>
                    @foreach ($programas as $programa)
                        <option value="{{ $programa->id }}" @selected((string) request('programa') === (string) $programa->id)>{{ $programa->nombre }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:flex-1 xl:flex-none xl:w-48">
                <label for="filter-cohorte" class="sr-only">Cohorte</label>
                <select name="cohorte" id="filter-cohorte" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todas las cohortes</option>
                    @foreach ($cohortes as $cohorte)
                        <option value="{{ $cohorte->id }}" @selected((string) request('cohorte') === (string) $cohorte->id)>{{ $cohorte->nombre }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:flex-1 xl:flex-none xl:w-48">
                <label for="filter-empresa" class="sr-only">Empresa</label>
                <select name="empresa" id="filter-empresa" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todas las empresas</option>
                    <option value="sin_empresa" @selected(request('empresa') === 'sin_empresa')>Sin empresa</option>
                    @foreach ($empresas as $empresa)
                        <option value="{{ $empresa->id }}" @selected((string) request('empresa') === (string) $empresa->id)>{{ $empresa->razon_social }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:flex-1 xl:flex-none xl:w-44">
                <label for="filter-origen" class="sr-only">Origen</label>
                <select name="origen" id="filter-origen" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todos los orígenes</option>
                    @foreach (ConsultaAccesos::ORIGENES as $clave => $etiqueta)
                        <option value="{{ $clave }}" @selected(request('origen') === $clave)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:flex-1 xl:flex-none xl:w-44">
                <label for="filter-estado" class="sr-only">Estado</label>
                <select name="estado" id="filter-estado" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todos los estados</option>
                    @foreach (ConsultaAccesos::ESTADOS as $clave => $etiqueta)
                        <option value="{{ $clave }}" @selected(request('estado') === $clave)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex gap-2 shrink-0">
                <button type="submit" class="btn-sec admin-focus flex-1 sm:flex-none">Buscar</button>
                @if ($hayFiltro)
                    <a href="{{ route('accesos.index') }}" class="btn-sec admin-focus !px-0 w-10" title="Limpiar filtros" aria-label="Limpiar filtros">
                        <x-icon name="x-mark" class="w-4 h-4" />
                    </a>
                @endif
            </div>
        </div>
        <input type="hidden" name="sort" value="{{ request('sort', 'fecha') }}">
        <input type="hidden" name="dir" value="{{ request('dir', 'desc') }}">
    </form>

    {{-- ── Listado ── --}}
    <div class="panel overflow-hidden">
        @if ($filas->isEmpty())
            <div class="text-center py-16 px-6" role="status">
                <span class="mx-auto mb-4 w-12 h-12 rounded-xl bg-slate-800 flex items-center justify-center text-slate-400">
                    <x-icon :name="$hayFiltro ? 'search' : 'key'" class="w-6 h-6" />
                </span>
                @if ($hayFiltro)
                    <p class="font-semibold text-slate-200">Sin accesos para los filtros seleccionados</p>
                    <p class="text-sm text-slate-400 mt-1">Prueba con otros filtros o términos de búsqueda.</p>
                    <a href="{{ route('accesos.index') }}" class="mt-4 inline-flex items-center gap-2 text-sm font-medium text-slate-300 hover:text-white">
                        <x-icon name="x-mark" class="w-4 h-4" /> Limpiar filtros
                    </a>
                @else
                    <p class="font-semibold text-slate-200">Aún no hay accesos registrados</p>
                    <p class="text-sm text-slate-400 mt-1">Aparecerán al sincronizar las inscripciones de Systeme.io o al habilitar licencias de empresa.</p>
                @endif
            </div>
        @else
            <div class="relative overflow-x-auto">
                <table class="nm-table" aria-label="Accesos a cursos">
                    <thead>
                        <tr>
                            <th scope="col">@include('accesos._sort_th', ['col' => 'persona', 'label' => 'Persona'])</th>
                            <th scope="col">@include('accesos._sort_th', ['col' => 'curso', 'label' => 'Curso'])</th>
                            <th scope="col" class="hidden lg:table-cell">Empresa</th>
                            <th scope="col">@include('accesos._sort_th', ['col' => 'estado', 'label' => 'Estado'])</th>
                            <th scope="col" class="hidden md:table-cell" title="Matrícula directa: primera sincronización desde Systeme.io. Licencia: fecha en que se habilitó.">@include('accesos._sort_th', ['col' => 'fecha', 'label' => 'Desde'])</th>
                            <th scope="col" class="hidden xl:table-cell">@include('accesos._sort_th', ['col' => 'sincronizado', 'label' => 'Sincronizado'])</th>
                            <th scope="col" class="text-right"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($filas as $fila)
                            @php
                                $nombre = trim(($fila->nombres ?? '') . ' ' . ($fila->apellidos ?? ''));
                                $bajaPendiente = (bool) $fila->baja_en_curso;
                                $puedeQuitar = $fila->tipo_fila === 'matricula' && $fila->estado === ConsultaAccesos::ESTADO_ACTIVO
                                    && ! $bajaPendiente && $fila->persona_id && $fila->programa_id;
                            @endphp
                            <tr data-acceso="{{ $fila->tipo_fila }}-{{ $fila->fuente_id }}" data-estado="{{ $fila->estado }}">
                                <td class="min-w-[12rem]">
                                    @if ($fila->persona_id && $nombre !== '')
                                        <a href="{{ route('personas.show', $fila->persona_id) }}" class="admin-focus rounded font-semibold text-white hover:text-cyan-200">{{ $nombre }}</a>
                                    @else
                                        <span class="font-semibold text-slate-300">Sin persona vinculada</span>
                                    @endif
                                    <p class="text-xs text-slate-400 mt-0.5">{{ $fila->email ?? '—' }}</p>
                                </td>
                                <td class="min-w-[11rem]">
                                    <span class="block text-slate-200">{{ $fila->programa_nombre ?? $fila->curso_systeme ?? 'Curso no sincronizado' }}</span>
                                    <span class="text-xs text-slate-500">
                                        {{ $fila->cohorte_nombre ?? 'Sin cohorte' }} ·
                                        <span class="origen">{{ ConsultaAccesos::ORIGENES[$fila->origen] }}</span>
                                    </span>
                                </td>
                                <td class="hidden lg:table-cell">
                                    @if ($fila->empresa_id)
                                        <a href="{{ route('empresas.show', $fila->empresa_id) }}" class="admin-focus rounded hover:text-cyan-200">{{ $fila->empresa_nombre }}</a>
                                    @else
                                        <span class="text-slate-500">—</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">
                                    <span class="badge badge-acc-{{ $fila->estado }}">{{ ConsultaAccesos::ESTADOS[$fila->estado] ?? $fila->estado }}</span>
                                    @if ($bajaPendiente)
                                        <span class="block text-xs text-amber-200/80 mt-0.5">Baja en Systeme pendiente</span>
                                    @elseif ($fila->tipo_fila === 'otorgamiento')
                                        <span class="block text-xs text-cyan-200/80 mt-0.5">Dado a mano</span>
                                    @endif
                                </td>
                                <td class="hidden md:table-cell tabular-nums whitespace-nowrap text-slate-300">{{ $fecha($fila->fecha_matricula) }}</td>
                                <td class="hidden xl:table-cell tabular-nums whitespace-nowrap text-slate-400">{{ $fecha($fila->sincronizado_en) }}</td>
                                <td class="text-right whitespace-nowrap">
                                    @if ($puedeQuitar)
                                        <a href="{{ route('accesos.retirar', $fila->inscripcion_systeme_id) }}" class="enlace-accion admin-focus">Quitar acceso</a>
                                    @elseif ($fila->tipo_fila === 'matricula' && $fila->estado === ConsultaAccesos::ESTADO_INACTIVO && $fila->persona_id && $fila->programa_id)
                                        <a href="{{ route('accesos.otorgar', ['persona' => $fila->persona_id, 'programa' => $fila->programa_id]) }}" class="enlace-accion admin-focus">Dar acceso</a>
                                    @elseif ($fila->tipo_fila === 'licencia' && $fila->empresa_id)
                                        <a href="{{ route('empresas.show', $fila->empresa_id) }}" class="enlace-accion admin-focus">Ver licencia</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        {{-- ── Paginación ── --}}
        @if ($filas->hasPages())
            <nav class="flex flex-col sm:flex-row items-center justify-between gap-3 px-5 py-4 border-t border-slate-800" aria-label="Paginación">
                <p class="text-xs text-slate-400">
                    Mostrando <span class="text-slate-200 font-medium">{{ $filas->firstItem() }}</span>–<span class="text-slate-200 font-medium">{{ $filas->lastItem() }}</span>
                    de <span class="text-slate-200 font-medium">{{ $filas->total() }}</span> accesos
                </p>
                <div class="flex items-center gap-1 flex-wrap">
                    <a href="{{ $filas->previousPageUrl() ?? '#' }}" aria-label="Página anterior"
                       class="pg-btn {{ $filas->onFirstPage() ? 'disabled' : '' }}" @if ($filas->onFirstPage()) aria-disabled="true" tabindex="-1" @endif>
                        <x-icon name="chevron-left" class="w-4 h-4" />
                    </a>
                    @foreach ($filas->getUrlRange(max(1, $filas->currentPage() - 2), min($filas->lastPage(), $filas->currentPage() + 2)) as $page => $url)
                        <a href="{{ $url }}" class="pg-btn {{ $page == $filas->currentPage() ? 'active' : '' }}"
                           @if ($page == $filas->currentPage()) aria-current="page" @endif>{{ $page }}</a>
                    @endforeach
                    <a href="{{ $filas->nextPageUrl() ?? '#' }}" aria-label="Página siguiente"
                       class="pg-btn {{ ! $filas->hasMorePages() ? 'disabled' : '' }}" @if (! $filas->hasMorePages()) aria-disabled="true" tabindex="-1" @endif>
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
