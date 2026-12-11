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
<div class="space-y-6">

    <div class="min-w-0">
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Gestión de accesos</h1>
        <p class="text-sm text-slate-400 mt-1">Accesos directos dados o quitados a mano: quién, cuándo, por qué y cómo terminó en Systeme.io. Los cambios de licencias quedan en la ficha de cada empresa.</p>
    </div>

    @include('accesos._tabs')

    <form method="GET" action="{{ route('accesos.historial') }}" role="search" aria-label="Buscar en el historial" class="flex gap-2 max-w-xl">
        <label for="buscar-historial" class="sr-only">Buscar por persona</label>
        <input id="buscar-historial" type="search" name="q" value="{{ request('q') }}" placeholder="Buscar por nombre o correo…" class="nm-input-dark flex-1" autocomplete="off">
        <button type="submit" class="btn-sec admin-focus">Buscar</button>
    </form>

    <div class="panel overflow-hidden">
        @if ($movimientos->isEmpty())
            <div class="text-center py-16 px-6" role="status">
                <p class="font-semibold text-slate-200">{{ request()->filled('q') ? 'Sin movimientos para esa búsqueda' : 'Aún no hay accesos dados o quitados a mano' }}</p>
            </div>
        @else
            <div class="relative overflow-x-auto">
                <table class="nm-table" aria-label="Historial de accesos directos">
                    <thead>
                        <tr>
                            <th scope="col">Fecha</th>
                            <th scope="col">Persona</th>
                            <th scope="col">Acción</th>
                            <th scope="col">Motivo</th>
                            <th scope="col" class="hidden lg:table-cell">Por</th>
                            <th scope="col">Systeme.io</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($movimientos as $m)
                            <tr data-movimiento="{{ $m->id }}">
                                <td class="tabular-nums whitespace-nowrap text-slate-300">{{ $m->ocurrido_en?->format('d/m/Y H:i') }}</td>
                                <td class="min-w-[12rem]">
                                    <a href="{{ route('personas.show', $m->persona_id) }}" class="admin-focus rounded text-white hover:text-cyan-200">{{ $m->persona?->nombre_completo }}</a>
                                    <p class="text-xs text-slate-400">{{ $m->programa?->nombre }}</p>
                                </td>
                                <td class="whitespace-nowrap">
                                    {{ $m->accionLabel() }}
                                    @if (! empty($m->etiquetas))
                                        <span class="block text-xs text-slate-500">y {{ count($m->etiquetas) === 1 ? '1 etiqueta' : count($m->etiquetas) . ' etiquetas' }}</span>
                                    @endif
                                </td>
                                <td class="text-sm text-slate-300 min-w-[14rem] max-w-md">{{ $m->motivo }}</td>
                                <td class="hidden lg:table-cell text-sm text-slate-400">{{ $m->usuario?->nombreVisible() ?? '—' }}</td>
                                <td class="whitespace-nowrap">
                                    @if ($m->operacion)
                                        <span class="badge badge-op-{{ $m->operacion->estado }}">{{ $m->operacion->estadoLabel() }}</span>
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
