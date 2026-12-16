@extends('layouts.admin')

@section('title', 'Historial de accesos')
@section('page_title', 'Gestión de accesos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Gestión de accesos', 'url' => route('accesos.index')],
        ['label' => 'Historial'],
    ]" />
@endsection

@section('styles')
    @include('accesos._estilos')
@endsection

@section('content')
@php
    $origenes = \App\Services\Accesos\HistorialAccesos::ORIGENES;
    $sentidos = \App\Services\Accesos\HistorialAccesos::SENTIDOS;
@endphp
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Gestión de accesos</h1>
            <p class="text-sm text-slate-400 mt-1">Cada vez que alguien obtuvo o perdió acceso a un curso: a mano, por licencia de empresa, por una regla automática o directamente en Systeme.io.</p>
        </div>
        <a href="{{ route('accesos.historial.exportar', request()->query()) }}" class="btn-sec admin-focus shrink-0" id="exportar-historial">
            <x-icon name="arrow-down-tray" class="w-4 h-4" /> Exportar CSV
        </a>
    </div>

    @include('accesos._tabs')

    @if ($sinSync)
        <div class="panel px-5 py-3 text-sm text-amber-200" role="status">
            Falta ejecutar la migración <code>acceso_evento_sync</code>: aún no se muestran las altas y bajas hechas directamente en Systeme.io.
        </div>
    @endif

    {{-- ── Filtros ── --}}
    <form method="GET" action="{{ route('accesos.historial') }}" id="filtros-historial" role="search" aria-label="Filtrar el historial" class="space-y-2.5">
        @if ($personaFiltro)
            <input type="hidden" name="persona" value="{{ $personaFiltro->id }}">
        @endif
        <div class="flex flex-col sm:flex-row sm:flex-wrap gap-2.5">
            <div class="sm:basis-full xl:basis-auto xl:flex-1 min-w-0">
                <label for="buscar-historial" class="sr-only">Buscar por persona</label>
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-500" />
                    <input id="buscar-historial" type="search" name="q" value="{{ $filtros['q'] ?? '' }}" placeholder="Buscar nombre o correo…" class="nm-input-dark !pl-9" autocomplete="off">
                </div>
            </div>

            <div class="sm:flex-1 xl:flex-none xl:w-52">
                <label for="filtro-programa" class="sr-only">Curso</label>
                <select name="programa" id="filtro-programa" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todos los cursos</option>
                    @foreach ($programas as $programa)
                        <option value="{{ $programa->id }}" @selected((string) ($filtros['programa'] ?? '') === (string) $programa->id)>{{ $programa->nombre }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:flex-1 xl:flex-none xl:w-48">
                <label for="filtro-empresa" class="sr-only">Empresa</label>
                <select name="empresa" id="filtro-empresa" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todas las empresas</option>
                    @foreach ($empresas as $empresa)
                        <option value="{{ $empresa->id }}" @selected((string) ($filtros['empresa'] ?? '') === (string) $empresa->id)>{{ $empresa->razon_social }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:flex-1 xl:flex-none xl:w-48">
                <label for="filtro-origen" class="sr-only">Origen</label>
                <select name="origen" id="filtro-origen" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todos los orígenes</option>
                    @foreach ($origenes as $valor => $label)
                        <option value="{{ $valor }}" @selected(($filtros['origen'] ?? '') === $valor)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-2.5">
            <div class="sm:flex-none sm:w-44">
                <label for="filtro-sentido" class="sr-only">Resultado</label>
                <select name="sentido" id="filtro-sentido" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Obtuvo o perdió</option>
                    @foreach ($sentidos as $valor => $label)
                        <option value="{{ $valor }}" @selected(($filtros['sentido'] ?? '') === $valor)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:flex-none sm:w-48">
                <label for="filtro-responsable" class="sr-only">Responsable</label>
                <select name="responsable" id="filtro-responsable" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Cualquier responsable</option>
                    <option value="sistema" @selected(($filtros['responsable'] ?? '') === 'sistema')>Sistema (automático)</option>
                    @foreach ($responsables as $r)
                        <option value="{{ $r['id'] }}" @selected((string) ($filtros['responsable'] ?? '') === (string) $r['id'])>{{ $r['nombre'] }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-2">
                <label for="filtro-desde" class="text-xs text-slate-400">Desde</label>
                <input type="date" id="filtro-desde" name="desde" value="{{ $filtros['desde'] ?? '' }}" class="nm-input-dark !w-auto">
                <label for="filtro-hasta" class="text-xs text-slate-400">hasta</label>
                <input type="date" id="filtro-hasta" name="hasta" value="{{ $filtros['hasta'] ?? '' }}" class="nm-input-dark !w-auto">
            </div>

            <button type="submit" class="btn-sec admin-focus">Filtrar</button>
            @if ($hayFiltros)
                <a href="{{ route('accesos.historial') }}" class="text-sm text-slate-400 hover:text-white admin-focus rounded">Limpiar filtros</a>
            @endif
        </div>

        @if ($personaFiltro)
            <p class="text-sm text-slate-300" id="filtro-persona">
                Historial de <a href="{{ route('personas.show', $personaFiltro->id) }}" class="text-white hover:text-cyan-200 admin-focus rounded font-medium">{{ $personaFiltro->nombre_completo }}</a>
                · <a href="{{ route('accesos.historial', collect($filtros)->except('persona')->filter()->all()) }}" class="text-slate-400 hover:text-white admin-focus rounded">ver de todas las personas</a>
            </p>
        @endif
    </form>

    <div class="panel overflow-hidden">
        <div class="px-5 py-3 border-b border-slate-800 text-xs text-slate-400">
            {{ number_format($movimientos->total(), 0, ',', '.') }} {{ $movimientos->total() === 1 ? 'movimiento' : 'movimientos' }}
        </div>

        @if ($movimientos->isEmpty())
            <div class="text-center py-16 px-6" role="status">
                <p class="font-semibold text-slate-200">{{ $hayFiltros ? 'Sin movimientos con esos filtros' : 'Aún no hay movimientos de acceso' }}</p>
            </div>
        @else
            <div class="relative overflow-x-auto">
                <table class="nm-table" aria-label="Historial de accesos">
                    <thead>
                        <tr>
                            <th scope="col">Fecha</th>
                            <th scope="col">Persona y curso</th>
                            <th scope="col">Qué pasó</th>
                            <th scope="col" class="hidden md:table-cell">Origen</th>
                            <th scope="col">Motivo</th>
                            <th scope="col" class="hidden lg:table-cell">Por</th>
                            <th scope="col">Systeme.io</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($movimientos as $m)
                            <tr data-movimiento="{{ $m->clave }}">
                                <td class="tabular-nums whitespace-nowrap text-slate-300">
                                    {{ $m->ocurrido_en?->local()->format('d/m/Y H:i') }}
                                    @if ($m->fecha_aproximada)
                                        <span class="block text-xs text-slate-500" title="Systeme.io no informa la fecha: es la de la sincronización que detectó el cambio">detectado</span>
                                    @endif
                                </td>
                                <td class="min-w-[12rem]">
                                    @if ($m->persona)
                                        <a href="{{ route('personas.show', $m->persona_id) }}" class="admin-focus rounded text-white hover:text-cyan-200">{{ $m->persona->nombre_completo }}</a>
                                        @unless ($personaFiltro)
                                            <a href="{{ route('accesos.historial', ['persona' => $m->persona_id]) }}" class="admin-focus rounded text-xs text-slate-500 hover:text-cyan-200 ml-1" title="Ver solo el historial de esta persona" aria-label="Ver el historial de {{ $m->persona->nombre_completo }}"><x-icon name="clock" class="w-3.5 h-3.5 inline" /></a>
                                        @endunless
                                    @else
                                        <span class="text-slate-400">Sin persona vinculada</span>
                                    @endif
                                    <p class="text-xs text-slate-400">{{ $m->programa?->nombre ?? 'Curso sin vincular' }}</p>
                                </td>
                                <td class="whitespace-nowrap">
                                    <span class="badge {{ $m->sentido === 'otorgar' ? 'badge-acc-activo' : 'badge-acc-revocado' }}">{{ $m->sentido_label }}</span>
                                    <span class="block text-xs text-slate-400 mt-0.5">{{ $m->accion_label }}</span>
                                </td>
                                <td class="hidden md:table-cell text-sm text-slate-300">
                                    {{ $m->origen }}
                                    @if ($m->via)
                                        <span class="block text-xs text-slate-500">{{ $m->via }}</span>
                                    @endif
                                    @if ($m->empresa)
                                        <span class="block text-xs text-slate-500">{{ $m->empresa->razon_social }}</span>
                                    @endif
                                </td>
                                <td class="text-sm text-slate-300 min-w-[12rem] max-w-md">{{ $m->motivo ?? '—' }}</td>
                                <td class="hidden lg:table-cell text-sm {{ $m->es_sistema ? 'text-slate-500' : 'text-slate-400' }}">{{ $m->responsable }}</td>
                                <td class="whitespace-nowrap">
                                    @if ($m->operacion)
                                        <span class="badge badge-op-{{ $m->operacion->estado }}" @if ($m->operacion->ultimo_error && $m->operacion->estado === 'fallida') title="{{ $m->operacion->ultimo_error }}" @endif>{{ $m->operacion->estadoLabel() }}</span>
                                    @elseif ($m->fuente === 'systeme')
                                        <span class="badge badge-op-completada">Hecho allí</span>
                                    @else
                                        <span class="text-slate-500">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($movimientos->hasPages())
            <nav class="px-5 py-4 border-t border-slate-800 flex items-center justify-between gap-3" aria-label="Paginación">
                <p class="text-xs text-slate-400">Página {{ $movimientos->currentPage() }} de {{ $movimientos->lastPage() }}</p>
                <div class="flex gap-1">
                    <a href="{{ $movimientos->previousPageUrl() ?? '#' }}" class="pg-btn {{ $movimientos->onFirstPage() ? 'disabled' : '' }}" aria-label="Página anterior"><x-icon name="chevron-left" class="w-4 h-4" /></a>
                    <a href="{{ $movimientos->nextPageUrl() ?? '#' }}" class="pg-btn {{ $movimientos->hasMorePages() ? '' : 'disabled' }}" aria-label="Página siguiente"><x-icon name="chevron-right" class="w-4 h-4" /></a>
                </div>
            </nav>
        @endif
    </div>
</div>
@endsection
