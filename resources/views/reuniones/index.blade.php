@extends('layouts.admin')

@section('title', 'Reuniones')
@section('page_title', 'Reuniones')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Reuniones'],
    ]" />
@endsection

@section('styles')
    @include('reuniones._estilos')
@endsection

@section('content')
@php
    $tz = config('services.calendly.timezone', 'America/Santiago');
    $hayFiltro = request()->filled('desde') || request()->filled('hasta') || request()->filled('estado');
@endphp
<div class="space-y-6">

    <div class="min-w-0">
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Reuniones</h1>
        <p class="text-sm text-slate-400 mt-1">Solicitudes de la landing y reservas confirmadas por Calendly. Horarios en {{ $tz }}.</p>
    </div>

    {{-- Configuración pendiente de Calendly (sin mostrar valores) --}}
    @if (! $calendly['evento'] || ! $calendly['webhook'] || ! $calendly['token'])
        <div class="panel p-4 border-amber-500/30" role="note" id="calendly-config">
            <p class="text-sm font-semibold text-amber-300 flex items-center gap-2"><x-icon name="exclamation-triangle" class="w-4 h-4" /> Calendly aún no está completamente configurado</p>
            <ul class="mt-2 text-sm text-slate-300 space-y-1">
                @unless ($calendly['evento'])<li>· Falta <code class="text-slate-100">CALENDLY_EVENT_URL</code>: la landing muestra «El calendario de reservas todavía no está disponible».</li>@endunless
                @unless ($calendly['webhook'])<li>· Falta <code class="text-slate-100">CALENDLY_WEBHOOK_SIGNING_KEY</code>: las reservas no se registran en el panel.</li>@endunless
                @unless ($calendly['token'])<li>· Falta <code class="text-slate-100">CALENDLY_PERSONAL_ACCESS_TOKEN</code>: no se puede cancelar desde el panel ni registrar el webhook.</li>@endunless
            </ul>
        </div>
    @endif

    {{-- Totales por estado --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
        @foreach (\App\Models\SolicitudReunion::ESTADOS as $clave => $etiqueta)
            <div class="stat-card" data-kpi="{{ $clave }}">
                <p class="text-sm text-slate-400"><span class="badge badge-{{ $clave }}">{{ $etiqueta }}</span></p>
                <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums leading-none">{{ number_format((int) ($totales[$clave] ?? 0), 0, ',', '.') }}</p>
            </div>
        @endforeach
    </div>

    {{-- Filtros --}}
    <form method="GET" action="{{ route('reuniones.index') }}" role="search" aria-label="Filtrar reuniones">
        <div class="flex flex-col sm:flex-row sm:items-end gap-2.5">
            <div class="sm:w-44">
                <label for="filter-desde" class="block text-xs font-medium text-slate-400 mb-1.5">Desde</label>
                <input type="date" name="desde" id="filter-desde" value="{{ request('desde') }}" class="nm-input-dark">
            </div>
            <div class="sm:w-44">
                <label for="filter-hasta" class="block text-xs font-medium text-slate-400 mb-1.5">Hasta</label>
                <input type="date" name="hasta" id="filter-hasta" value="{{ request('hasta') }}" class="nm-input-dark">
            </div>
            <div class="sm:w-52">
                <label for="filter-estado" class="block text-xs font-medium text-slate-400 mb-1.5">Estado</label>
                <select name="estado" id="filter-estado" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todos</option>
                    @foreach (\App\Models\SolicitudReunion::ESTADOS as $clave => $etiqueta)
                        <option value="{{ $clave }}" @selected(request('estado') === $clave)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex gap-2 shrink-0">
                <button type="submit" class="btn-sec admin-focus">Filtrar</button>
                @if ($hayFiltro)
                    <a href="{{ route('reuniones.index') }}" class="btn-sec admin-focus" aria-label="Limpiar filtros" title="Limpiar filtros"><x-icon name="x-mark" class="w-4 h-4" /></a>
                @endif
            </div>
        </div>
        @if ($errors->any())
            <p class="mt-2 text-sm text-rose-300" role="alert">{{ $errors->first() }}</p>
        @endif
        <p class="mt-2 text-xs text-slate-500">La fecha filtra por el horario de la reunión; si aún no hay reserva, por la fecha de la solicitud.</p>
    </form>

    {{-- Listado --}}
    <div class="panel overflow-hidden">
        @if ($solicitudes->isEmpty())
            <div class="text-center py-14 px-6" role="status">
                <p class="font-semibold text-slate-200">{{ $hayFiltro ? 'Sin reuniones para los filtros seleccionados' : 'Aún no hay solicitudes de reunión' }}</p>
            </div>
        @else
            {{-- relative: contiene el texto sr-only de los encabezados dentro del área desplazable --}}
            <div class="relative overflow-x-auto">
                <table class="nm-table" aria-label="Solicitudes y reuniones">
                    <thead>
                        <tr>
                            <th scope="col">Fecha y hora</th>
                            <th scope="col">Cliente</th>
                            <th scope="col">Empresa</th>
                            <th scope="col">Responsable</th>
                            <th scope="col">Estado</th>
                            <th scope="col"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($solicitudes as $s)
                            @php $r = $s->reunionActual(); @endphp
                            <tr data-solicitud="{{ $s->public_id }}">
                                <td class="tabular-nums whitespace-nowrap">
                                    @if ($r)
                                        <span class="text-slate-100">{{ $r->enZona('inicio')->format('d/m/Y H:i') }}</span>
                                        <span class="block text-xs text-slate-500">45 min · reunión</span>
                                    @else
                                        <span class="text-slate-300">{{ $s->solicitado_en->copy()->setTimezone($tz)->format('d/m/Y H:i') }}</span>
                                        <span class="block text-xs text-slate-500">solicitud, sin horario</span>
                                    @endif
                                </td>
                                <td class="min-w-[12rem]">
                                    <span class="text-slate-100 font-medium">{{ $s->nombre_completo }}</span>
                                    <span class="block text-xs text-slate-400 break-all">{{ $s->email }}</span>
                                </td>
                                <td>{{ $s->empresa }}</td>
                                <td>{{ $r?->responsable_nombre ?? '—' }}</td>
                                <td><span class="badge badge-{{ $s->estado }}">{{ $s->estadoLabel() }}</span></td>
                                <td class="text-right">
                                    <a href="{{ route('reuniones.show', $s) }}" class="text-cyan-300 hover:text-cyan-200 text-sm font-medium whitespace-nowrap">Ver detalle</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($solicitudes->hasPages())
                <nav class="flex flex-col sm:flex-row items-center justify-between gap-3 px-5 py-4 border-t border-slate-800" aria-label="Paginación">
                    <p class="text-xs text-slate-400">Mostrando {{ $solicitudes->firstItem() }}–{{ $solicitudes->lastItem() }} de {{ $solicitudes->total() }}</p>
                    <div class="flex items-center gap-1 flex-wrap">
                        <a href="{{ $solicitudes->previousPageUrl() ?? '#' }}" aria-label="Página anterior" class="pg-btn {{ $solicitudes->onFirstPage() ? 'disabled' : '' }}"><x-icon name="chevron-left" class="w-4 h-4" /></a>
                        @foreach ($solicitudes->getUrlRange(max(1, $solicitudes->currentPage() - 2), min($solicitudes->lastPage(), $solicitudes->currentPage() + 2)) as $page => $url)
                            <a href="{{ $url }}" class="pg-btn {{ $page == $solicitudes->currentPage() ? 'active' : '' }}" @if ($page == $solicitudes->currentPage()) aria-current="page" @endif>{{ $page }}</a>
                        @endforeach
                        <a href="{{ $solicitudes->nextPageUrl() ?? '#' }}" aria-label="Página siguiente" class="pg-btn {{ ! $solicitudes->hasMorePages() ? 'disabled' : '' }}"><x-icon name="chevron-right" class="w-4 h-4" /></a>
                    </div>
                </nav>
            @endif
        @endif
    </div>

    {{-- Reservas sin solicitud asociada (conciliación pendiente) --}}
    @if ($porConciliar->isNotEmpty())
        <section class="panel p-5" aria-labelledby="por-conciliar-titulo" id="por-conciliar">
            <h2 id="por-conciliar-titulo" class="text-sm font-semibold text-white">Reservas por revisar ({{ $porConciliar->count() }})</h2>
            <p class="text-xs text-slate-400 mt-1">Llegaron de Calendly sin una solicitud identificable. Vincúlalas desde la solicitud del mismo correo.</p>
            <ul class="mt-4 divide-y divide-slate-800">
                @foreach ($porConciliar as $r)
                    <li class="py-3 flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-4 text-sm">
                        <span class="tabular-nums text-slate-100 sm:w-36">{{ $r->enZona('inicio')->format('d/m/Y H:i') }}</span>
                        <span class="text-slate-300 flex-1 min-w-0 break-all">{{ $r->invitado_nombre ?? '—' }} · {{ $r->invitado_email ?? '—' }}</span>
                        <span class="badge badge-{{ $r->estado }}">{{ $r->estadoLabel() }}</span>
                        <span class="text-xs text-slate-400">{{ \App\Models\Reunion::CORRELACIONES[$r->correlacion] ?? $r->correlacion }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection
