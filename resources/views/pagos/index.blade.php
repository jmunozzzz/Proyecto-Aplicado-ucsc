@extends('layouts.admin')

@section('title', 'Pagos')
@section('page_title', 'Pagos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Pagos'],
    ]" />
@endsection

@section('styles')
    @include('pagos._estilos')
@endsection

@section('content')
@php
    use App\Support\Dinero;
    $estados = \App\Models\Pago::ESTADOS;
    $origenes = \App\Services\Pagos\ConsultaPagos::ORIGENES;
@endphp
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Pagos</h1>
            <p class="text-sm text-slate-400 mt-1">Pagos de Systeme.io (llegan solos) y pagos de contratos con empresas registrados a mano. Para registrar uno, abre el contrato en <a href="{{ route('pagos.por-cobrar') }}" class="text-nm-cyan hover:text-cyan-300 admin-focus rounded">Por cobrar</a> o en la ficha de la empresa.</p>
        </div>
        <a href="{{ route('pagos.exportar', request()->query()) }}" class="btn-sec admin-focus shrink-0" id="exportar-pagos">
            <x-icon name="arrow-down-tray" class="w-4 h-4" /> Exportar CSV
        </a>
    </div>

    @include('pagos._tabs')

    {{-- ── Filtros ── --}}
    <form method="GET" action="{{ route('pagos.index') }}" id="filtros-pagos" role="search" aria-label="Filtrar los pagos" class="space-y-2.5">
        <div class="flex flex-col sm:flex-row sm:flex-wrap gap-2.5">
            <div class="sm:basis-full xl:basis-auto xl:flex-1 min-w-0">
                <label for="buscar-pagos" class="sr-only">Buscar</label>
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-500" />
                    <input id="buscar-pagos" type="search" name="q" value="{{ $filtros['q'] ?? '' }}" placeholder="Pagador, empresa, comprobante o transacción…" class="nm-input-dark !pl-9" autocomplete="off">
                </div>
            </div>
            <div class="sm:flex-1 xl:flex-none xl:w-40">
                <label for="filtro-estado" class="sr-only">Estado</label>
                <select name="estado" id="filtro-estado" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todos los estados</option>
                    @foreach ($estados as $valor => $label)
                        <option value="{{ $valor }}" @selected(($filtros['estado'] ?? '') === $valor)>{{ $label }}</option>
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
            <div class="sm:flex-1 xl:flex-none xl:w-44">
                <label for="filtro-medio" class="sr-only">Medio</label>
                <select name="medio" id="filtro-medio" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todos los medios</option>
                    @foreach ($medios as $valor => $label)
                        <option value="{{ $valor }}" @selected(($filtros['medio'] ?? '') === $valor)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-2.5">
            <div class="sm:flex-none sm:w-52">
                <label for="filtro-empresa" class="sr-only">Empresa</label>
                <select name="empresa" id="filtro-empresa" class="nm-input-dark" onchange="this.form.submit()">
                    <option value="">Todas las empresas</option>
                    @foreach ($empresas as $empresa)
                        <option value="{{ $empresa->id }}" @selected((string) ($filtros['empresa'] ?? '') === (string) $empresa->id)>{{ $empresa->razon_social }}</option>
                    @endforeach
                </select>
            </div>
            @if ($monedas->count() > 1)
                <div class="sm:flex-none sm:w-32">
                    <label for="filtro-moneda" class="sr-only">Moneda</label>
                    <select name="moneda" id="filtro-moneda" class="nm-input-dark" onchange="this.form.submit()">
                        <option value="">Moneda</option>
                        @foreach ($monedas as $moneda)
                            <option value="{{ $moneda }}" @selected(($filtros['moneda'] ?? '') === $moneda)>{{ $moneda }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="flex items-center gap-2">
                <label for="filtro-desde" class="text-xs text-slate-400">Desde</label>
                <input type="date" id="filtro-desde" name="desde" value="{{ $filtros['desde'] ?? '' }}" class="nm-input-dark !w-auto">
                <label for="filtro-hasta" class="text-xs text-slate-400">hasta</label>
                <input type="date" id="filtro-hasta" name="hasta" value="{{ $filtros['hasta'] ?? '' }}" class="nm-input-dark !w-auto">
            </div>
            <button type="submit" class="btn-sec admin-focus">Filtrar</button>
            @if ($hayFiltros)
                <a href="{{ route('pagos.index') }}" class="text-sm text-slate-400 hover:text-white admin-focus rounded">Limpiar filtros</a>
            @endif
        </div>
    </form>

    {{-- Importe aprobado del filtro, por moneda --}}
    @if ($totales->isNotEmpty())
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3" id="totales-pagos">
            @foreach ($totales as $t)
                <div class="panel p-4" data-total-moneda="{{ $t->moneda }}">
                    <p class="text-xs text-slate-400">Aprobado ({{ $t->pagos }} {{ (int) $t->pagos === 1 ? 'pago' : 'pagos' }})</p>
                    <p class="text-xl font-semibold text-white tabular-nums mt-1">{{ Dinero::formato($t->importe, $t->moneda) }}</p>
                </div>
            @endforeach
        </div>
    @endif

    <div class="panel overflow-hidden">
        <div class="px-5 py-3 border-b border-slate-800 text-xs text-slate-400">
            {{ number_format($pagos->total(), 0, ',', '.') }} {{ $pagos->total() === 1 ? 'pago' : 'pagos' }}
        </div>

        @if ($pagos->isEmpty())
            <div class="text-center py-16 px-6" role="status">
                <p class="font-semibold text-slate-200">{{ $hayFiltros ? 'Sin pagos con esos filtros' : 'Aún no hay pagos' }}</p>
                @unless ($hayFiltros)
                    <p class="text-sm text-slate-400 mt-1">Los de Systeme.io aparecen solos al venderse un curso; los de empresas se registran desde «Por cobrar».</p>
                @endunless
            </div>
        @else
            <div class="relative overflow-x-auto">
                <table class="nm-table" aria-label="Pagos">
                    <thead>
                        <tr>
                            <th scope="col">Fecha</th>
                            <th scope="col">Pagador y concepto</th>
                            <th scope="col" class="hidden md:table-cell">Origen y medio</th>
                            <th scope="col">Estado</th>
                            <th scope="col" class="text-right">Monto</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pagos as $p)
                            <tr data-pago="{{ $p->id }}">
                                <td class="tabular-nums whitespace-nowrap text-slate-300">{{ $p->fecha?->local()->format('d/m/Y') }}</td>
                                <td class="min-w-[14rem]">
                                    <a href="{{ route('pagos.show', $p->id) }}" class="admin-focus rounded text-white hover:text-cyan-200 font-medium">{{ \App\Http\Controllers\PagoController::pagador($p) }}</a>
                                    <p class="text-xs text-slate-400">{{ \App\Http\Controllers\PagoController::concepto($p) }}</p>
                                </td>
                                <td class="hidden md:table-cell text-sm text-slate-300">
                                    {{ $p->esManual() ? 'Contrato (manual)' : 'Systeme.io' }}
                                    <span class="block text-xs text-slate-500">{{ $p->medioLabel() }}@if ($p->manual?->comprobante) · {{ $p->manual->comprobante }}@endif</span>
                                </td>
                                <td class="whitespace-nowrap"><span class="badge badge-pago-{{ $p->estado }}">{{ $p->estadoLabel() }}</span></td>
                                <td class="text-right tabular-nums whitespace-nowrap {{ $p->estado === 'aprobado' ? 'text-white' : 'text-slate-500 line-through' }}">{{ Dinero::formato($p->monto, $p->moneda) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($pagos->hasPages())
            <nav class="px-5 py-4 border-t border-slate-800 flex items-center justify-between gap-3" aria-label="Paginación">
                <p class="text-xs text-slate-400">Página {{ $pagos->currentPage() }} de {{ $pagos->lastPage() }}</p>
                <div class="flex gap-1">
                    <a href="{{ $pagos->previousPageUrl() ?? '#' }}" class="pg-btn {{ $pagos->onFirstPage() ? 'disabled' : '' }}" aria-label="Página anterior"><x-icon name="chevron-left" class="w-4 h-4" /></a>
                    <a href="{{ $pagos->nextPageUrl() ?? '#' }}" class="pg-btn {{ $pagos->hasMorePages() ? '' : 'disabled' }}" aria-label="Página siguiente"><x-icon name="chevron-right" class="w-4 h-4" /></a>
                </div>
            </nav>
        @endif
    </div>
</div>
@endsection
