@extends('layouts.admin')

@section('title', 'Historial de actividad')
@section('page_title', 'Historial de actividad')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Historial de actividad'],
    ]" />
@endsection

@section('styles')
    @include('empresas._estilos')
    <style>
        .tipo-actividad { font-size: .75rem; font-weight: 500; white-space: nowrap; }
        .tipo-sesion       { color: #67e8f9; }
        .tipo-consulta     { color: #94a3b8; }
        .tipo-creacion     { color: #34d399; }
        .tipo-modificacion { color: #fbbf24; }
        .tipo-eliminacion  { color: #f87171; }
        .tipo-exportacion  { color: #c4b5fd; }
    </style>
@endsection

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Historial de actividad</h1>
            <p class="text-sm text-slate-400 mt-1">Quién hizo qué y cuándo: ingresos al panel, cambios, exportaciones y acciones automáticas. De los cambios solo se guardan los nombres de los campos, no sus valores.</p>
        </div>
        <a href="{{ route('actividad.exportar', request()->query()) }}" class="btn-sec admin-focus shrink-0" id="exportar-actividad">
            <x-icon name="arrow-down-tray" class="w-4 h-4" /> Exportar CSV
        </a>
    </div>

    <form method="GET" action="{{ route('actividad.index') }}" id="filtros-actividad" role="search" aria-label="Filtrar la actividad" class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-2.5">
        <div class="sm:flex-none sm:w-52">
            <label for="filtro-usuario" class="sr-only">Quién</label>
            <select name="usuario" id="filtro-usuario" class="nm-input-dark" onchange="this.form.submit()">
                <option value="">Todas las personas</option>
                <option value="sistema" @selected(($filtros['usuario'] ?? '') === 'sistema')>Sistema (automático)</option>
                @foreach ($usuarios as $u)
                    <option value="{{ $u['id'] }}" @selected((string) ($filtros['usuario'] ?? '') === (string) $u['id'])>{{ $u['nombre'] }}</option>
                @endforeach
            </select>
        </div>

        <div class="sm:flex-none sm:w-52">
            <label for="filtro-modulo" class="sr-only">Módulo</label>
            <select name="modulo" id="filtro-modulo" class="nm-input-dark" onchange="this.form.submit()">
                <option value="">Todos los módulos</option>
                @foreach ($modulos as $valor => $label)
                    <option value="{{ $valor }}" @selected(($filtros['modulo'] ?? '') === $valor)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div class="sm:flex-none sm:w-44">
            <label for="filtro-tipo" class="sr-only">Tipo de acción</label>
            <select name="tipo" id="filtro-tipo" class="nm-input-dark" onchange="this.form.submit()">
                <option value="">Todas las acciones</option>
                @foreach ($tipos as $valor => $label)
                    <option value="{{ $valor }}" @selected(($filtros['tipo'] ?? '') === $valor)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div class="sm:flex-none sm:w-52">
            <label for="filtro-empresa" class="sr-only">Empresa</label>
            <select name="empresa" id="filtro-empresa" class="nm-input-dark" onchange="this.form.submit()">
                <option value="">Todas las empresas</option>
                @foreach ($empresas as $empresa)
                    <option value="{{ $empresa->id }}" @selected((string) ($filtros['empresa'] ?? '') === (string) $empresa->id)>{{ $empresa->razon_social }}</option>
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
            <a href="{{ route('actividad.index') }}" class="text-sm text-slate-400 hover:text-white admin-focus rounded">Limpiar filtros</a>
        @endif
    </form>

    <div class="panel overflow-hidden">
        <div class="px-5 py-3 border-b border-slate-800 text-xs text-slate-400">
            {{ number_format($registros->total(), 0, ',', '.') }} {{ $registros->total() === 1 ? 'acción' : 'acciones' }}
        </div>

        @if ($registros->isEmpty())
            <div class="text-center py-16 px-6" role="status">
                <p class="font-semibold text-slate-200">{{ $hayFiltros ? 'Sin actividad con esos filtros' : 'Aún no hay actividad registrada' }}</p>
            </div>
        @else
            <div class="relative overflow-x-auto">
                <table class="nm-table" aria-label="Historial de actividad">
                    <thead>
                        <tr>
                            <th scope="col">Fecha</th>
                            <th scope="col">Quién</th>
                            <th scope="col">Qué hizo</th>
                            <th scope="col" class="hidden md:table-cell">Módulo</th>
                            <th scope="col" class="hidden lg:table-cell">Registro</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($registros as $r)
                            <tr data-actividad="{{ $r->id }}">
                                <td class="tabular-nums whitespace-nowrap text-slate-300">{{ $r->ocurrido_en->local()->format('d/m/Y H:i') }}</td>
                                <td class="whitespace-nowrap {{ $r->es_sistema ? 'text-slate-500' : 'text-white' }}">{{ $r->quien }}</td>
                                <td class="min-w-[16rem]">
                                    <span class="tipo-actividad tipo-{{ $r->tipo }}">{{ $tipos[$r->tipo] ?? $r->tipo }}</span>
                                    <p class="text-sm text-slate-200">{{ $r->texto }}</p>
                                    @foreach ($r->cambios as $cambio)
                                        <p class="text-xs text-slate-500">Cambió {{ $cambio }}</p>
                                    @endforeach
                                </td>
                                <td class="hidden md:table-cell text-sm text-slate-400">
                                    {{ $r->modulo ?? '—' }}
                                    @if ($r->empresa)
                                        <span class="block text-xs text-slate-500">{{ $r->empresa->razon_social }}</span>
                                    @endif
                                </td>
                                <td class="hidden lg:table-cell text-sm whitespace-nowrap">
                                    @if ($r->enlace)
                                        <a href="{{ $r->enlace }}" class="text-nm-cyan hover:text-cyan-300 admin-focus rounded">Abrir{{ $r->registro && ctype_digit($r->registro) ? ' #' . $r->registro : '' }}</a>
                                    @elseif ($r->registro)
                                        <span class="text-slate-500">{{ \Illuminate\Support\Str::limit($r->registro, 24) }}</span>
                                    @else
                                        <span class="text-slate-600">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($registros->hasPages())
            <nav class="px-5 py-4 border-t border-slate-800 flex items-center justify-between gap-3" aria-label="Paginación">
                <p class="text-xs text-slate-400">Página {{ $registros->currentPage() }} de {{ $registros->lastPage() }}</p>
                <div class="flex gap-1">
                    <a href="{{ $registros->previousPageUrl() ?? '#' }}" class="pg-btn {{ $registros->onFirstPage() ? 'disabled' : '' }}" aria-label="Página anterior"><x-icon name="chevron-left" class="w-4 h-4" /></a>
                    <a href="{{ $registros->nextPageUrl() ?? '#' }}" class="pg-btn {{ $registros->hasMorePages() ? '' : 'disabled' }}" aria-label="Página siguiente"><x-icon name="chevron-right" class="w-4 h-4" /></a>
                </div>
            </nav>
        @endif
    </div>
</div>
@endsection
