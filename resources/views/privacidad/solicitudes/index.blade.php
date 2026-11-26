@extends('layouts.admin')

@section('title', 'Privacidad y datos')
@section('page_title', 'Privacidad y datos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Privacidad y datos'],
    ]" />
@endsection

@section('styles')
    @include('privacidad._estilos')
@endsection

@section('content')
@php
    $estadoFiltro = request('estado', 'abiertas');
    $hayFiltro = request()->filled('q') || request()->filled('tipo') || request()->filled('plazo') || $estadoFiltro !== 'abiertas';
    $kpis = [
        ['clave' => 'abiertas',        'label' => 'Abiertas',         'icon' => 'clipboard-list',       'color' => 'text-cyan-300',  'url' => route('privacidad.solicitudes.index')],
        ['clave' => 'vencidas',        'label' => 'Vencidas',         'icon' => 'exclamation-triangle', 'color' => 'text-rose-300',  'url' => route('privacidad.solicitudes.index', ['plazo' => 'vencida'])],
        ['clave' => 'por_vencer',      'label' => 'Por vencer',       'icon' => 'clock',                'color' => 'text-amber-300', 'url' => route('privacidad.solicitudes.index', ['plazo' => 'por_vencer'])],
        ['clave' => 'sin_responsable', 'label' => 'Sin responsable',  'icon' => 'user-plus',            'color' => 'text-slate-300', 'url' => null],
    ];
@endphp
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Solicitudes de derechos</h1>
            <p class="text-sm text-slate-400 mt-1">
                Ley 21.719: acceso, rectificación, supresión, oposición, portabilidad y bloqueo.
                Plazo: {{ config('privacidad.plazos.respuesta_dias') }} días {{ config('privacidad.plazos.tipo_dias') }}, prorrogable una vez.
            </p>
        </div>
        <a href="{{ route('privacidad.solicitudes.create') }}" class="btn-pri admin-focus shrink-0" id="solicitud-nueva">
            <span aria-hidden="true" class="text-base leading-none">+</span> Registrar solicitud
        </a>
    </div>

    @if ($hayBorradores)
        <div class="panel aviso-borrador p-4 flex items-start gap-3 text-sm text-amber-100" role="note" id="aviso-borrador">
            <x-icon name="exclamation-triangle" class="w-5 h-5 text-amber-300 shrink-0" />
            <span>Los plazos y textos legales de <code class="text-amber-200">config/privacidad.php</code> son borradores pendientes de validación por el área legal.</span>
        </div>
    @endif

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
        @foreach ($kpis as $k)
            <div class="stat-card" data-kpi="{{ $k['clave'] }}">
                <div class="flex items-start gap-2 min-w-0">
                    <x-icon :name="$k['icon']" class="w-4 h-4 mt-0.5 shrink-0 {{ $k['color'] }}" />
                    <p class="text-sm text-slate-400 leading-snug">
                        @if ($k['url'])<a href="{{ $k['url'] }}" class="hover:text-white admin-focus rounded">{{ $k['label'] }}</a>@else{{ $k['label'] }}@endif
                    </p>
                </div>
                <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums leading-none">{{ $totales[$k['clave']] }}</p>
            </div>
        @endforeach
    </div>

    <form method="GET" action="{{ route('privacidad.solicitudes.index') }}" id="filter-form" role="search" aria-label="Filtrar solicitudes">
        <div class="flex flex-col sm:flex-row sm:flex-wrap xl:flex-nowrap gap-2.5">
            <div class="sm:basis-full xl:basis-auto xl:flex-1 min-w-0">
                <label for="search-input" class="sr-only">Buscar por nombre o correo del titular</label>
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-500" />
                    <input id="search-input" type="search" name="q" value="{{ request('q') }}" placeholder="Buscar titular por nombre o correo…" class="nm-input-dark !pl-9" autocomplete="off">
                </div>
            </div>
            <div class="sm:flex-1 xl:flex-none xl:w-44">
                <label for="filter-estado" class="sr-only">Estado</label>
                <select name="estado" id="filter-estado" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="abiertas" @selected($estadoFiltro === 'abiertas')>Abiertas</option>
                    <option value="todas" @selected($estadoFiltro === 'todas')>Todas</option>
                    @foreach (\App\Models\SolicitudDatos::ESTADOS as $clave => $etiqueta)
                        <option value="{{ $clave }}" @selected($estadoFiltro === $clave)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:flex-1 xl:flex-none xl:w-44">
                <label for="filter-plazo" class="sr-only">Plazo</label>
                <select name="plazo" id="filter-plazo" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Cualquier plazo</option>
                    <option value="vencida" @selected(request('plazo') === 'vencida')>Vencidas</option>
                    <option value="por_vencer" @selected(request('plazo') === 'por_vencer')>Por vencer</option>
                </select>
            </div>
            <div class="sm:flex-1 xl:flex-none xl:w-44">
                <label for="filter-tipo" class="sr-only">Tipo de derecho</label>
                <select name="tipo" id="filter-tipo" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todos los derechos</option>
                    @foreach (config('privacidad.tipos_solicitud') as $clave => $t)
                        <option value="{{ $clave }}" @selected(request('tipo') === $clave)>{{ $t['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex gap-2 shrink-0">
                <button type="submit" class="btn-sec admin-focus flex-1 sm:flex-none">Buscar</button>
                @if ($hayFiltro)
                    <a href="{{ route('privacidad.solicitudes.index') }}" class="btn-sec admin-focus !px-0 w-10" title="Limpiar filtros" aria-label="Limpiar filtros">
                        <x-icon name="x-mark" class="w-4 h-4" />
                    </a>
                @endif
            </div>
        </div>
    </form>

    <div class="panel overflow-hidden">
        @if ($solicitudes->isEmpty())
            <div class="text-center py-16 px-6" role="status">
                <span class="mx-auto mb-4 w-12 h-12 rounded-xl bg-slate-800 flex items-center justify-center text-slate-400">
                    <x-icon :name="$hayFiltro ? 'search' : 'lock'" class="w-6 h-6" />
                </span>
                @if ($hayFiltro)
                    <p class="font-semibold text-slate-200">Sin solicitudes para los filtros seleccionados</p>
                    <a href="{{ route('privacidad.solicitudes.index') }}" class="mt-4 inline-flex items-center gap-2 text-sm font-medium text-slate-300 hover:text-white">
                        <x-icon name="x-mark" class="w-4 h-4" /> Limpiar filtros
                    </a>
                @else
                    <p class="font-semibold text-slate-200">No hay solicitudes abiertas</p>
                    <p class="text-sm text-slate-400 mt-1">Cuando un titular ejerza un derecho (por correo, formulario o a través de su empresa), regístralo aquí para controlar el plazo.</p>
                @endif
            </div>
        @else
            <div class="relative overflow-x-auto">
                <table class="nm-table" aria-label="Solicitudes de derechos">
                    <thead>
                        <tr>
                            <th scope="col">Titular</th>
                            <th scope="col">Derecho</th>
                            <th scope="col" class="hidden lg:table-cell">Recibida</th>
                            <th scope="col">Plazo</th>
                            <th scope="col">Estado</th>
                            <th scope="col" class="hidden xl:table-cell">Responsable</th>
                            <th scope="col" class="text-right"><span class="sr-only">Acción</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($solicitudes as $s)
                            <tr data-solicitud="{{ $s->id }}">
                                <td class="min-w-[11rem]">
                                    <a href="{{ route('privacidad.solicitudes.show', $s) }}" class="admin-focus block rounded text-[0.9375rem] font-semibold leading-snug text-white hover:text-cyan-200">
                                        {{ $s->persona?->nombre_completo ?? 'Persona no disponible' }}
                                    </a>
                                    <p class="text-xs text-slate-400 mt-0.5 break-all">{{ $s->persona?->email }}</p>
                                </td>
                                <td>{{ $s->tipoLabel() }}</td>
                                <td class="hidden lg:table-cell tabular-nums whitespace-nowrap text-slate-400">{{ $s->fecha->timezone('America/Santiago')->format('d/m/Y') }}</td>
                                <td>@include('privacidad.solicitudes._plazo', ['solicitud' => $s])</td>
                                <td><span class="badge badge-{{ $s->estado }}">{{ $s->estadoLabel() }}</span></td>
                                <td class="hidden xl:table-cell">{{ $s->responsable?->nombreVisible() ?? '—' }}</td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="{{ route('privacidad.solicitudes.show', $s) }}" class="admin-focus inline-flex items-center gap-1 rounded text-sm font-medium text-slate-300 hover:text-white"
                                       aria-label="Gestionar solicitud de {{ $s->persona?->nombre_completo }}">
                                        Gestionar <x-icon name="chevron-right" class="w-4 h-4" />
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($solicitudes->hasPages())
            <nav class="flex items-center justify-between gap-3 px-5 py-4 border-t border-slate-800" aria-label="Paginación">
                <p class="text-xs text-slate-400">{{ $solicitudes->firstItem() }}–{{ $solicitudes->lastItem() }} de {{ $solicitudes->total() }}</p>
                <div class="flex gap-1">
                    <a href="{{ $solicitudes->previousPageUrl() ?? '#' }}" class="pg-btn {{ $solicitudes->onFirstPage() ? 'disabled' : '' }}" aria-label="Página anterior"><x-icon name="chevron-left" class="w-4 h-4" /></a>
                    <a href="{{ $solicitudes->nextPageUrl() ?? '#' }}" class="pg-btn {{ $solicitudes->hasMorePages() ? '' : 'disabled' }}" aria-label="Página siguiente"><x-icon name="chevron-right" class="w-4 h-4" /></a>
                </div>
            </nav>
        @endif
    </div>
</div>
@endsection
