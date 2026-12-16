@extends('layouts.admin')

@section('title', 'Por cobrar · Pagos')
@section('page_title', 'Pagos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Pagos', 'url' => route('pagos.index')],
        ['label' => 'Por cobrar'],
    ]" />
@endsection

@section('styles')
    @include('pagos._estilos')
@endsection

@section('content')
@php use App\Support\Dinero; @endphp
<div class="space-y-6">
    <div class="min-w-0">
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Pagos</h1>
        <p class="text-sm text-slate-400 mt-1">Contratos ganados con saldo pendiente, los cerrados hace más tiempo primero. El saldo es el valor del contrato menos los pagos aprobados.</p>
    </div>

    @include('pagos._tabs', ['porCobrar' => $filas->count()])

    @if ($totales->isNotEmpty())
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3" id="totales-por-cobrar">
            @foreach ($totales as $moneda => $t)
                <div class="panel p-4" data-saldo-moneda="{{ $moneda }}">
                    <p class="text-xs text-slate-400">Por cobrar ({{ $t['contratos'] }} {{ $t['contratos'] === 1 ? 'contrato' : 'contratos' }})</p>
                    <p class="text-xl font-semibold text-amber-200 tabular-nums mt-1">{{ Dinero::formato($t['saldo'], $moneda) }}</p>
                </div>
            @endforeach
        </div>
    @endif

    <div class="panel overflow-hidden">
        @if ($filas->isEmpty())
            <div class="text-center py-16 px-6" role="status">
                <p class="font-semibold text-slate-200">No hay saldos por cobrar</p>
                <p class="text-sm text-slate-400 mt-1">Todos los contratos ganados con valor están pagados.</p>
            </div>
        @else
            <div class="relative overflow-x-auto">
                <table class="nm-table" aria-label="Contratos por cobrar">
                    <thead>
                        <tr>
                            <th scope="col">Empresa y programa</th>
                            <th scope="col" class="text-right hidden 2xl:table-cell">Valor</th>
                            <th scope="col" class="text-right">Pagado</th>
                            <th scope="col" class="text-right">Saldo</th>
                            <th scope="col"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($filas as $f)
                            @php $c = $f->contrato; @endphp
                            <tr data-contrato="{{ $c->id }}">
                                <td class="min-w-[14rem]">
                                    <a href="{{ route('empresas.show', $c->empresa_id) }}#oportunidades-empresa" class="admin-focus rounded text-white hover:text-cyan-200 font-medium">{{ $c->empresa?->razon_social }}</a>
                                    <p class="text-xs text-slate-400">Contrato #{{ $c->id }} · {{ $c->programa?->nombre ?? 'Programa no disponible' }}</p>
                                    @if ($c->fecha_cierre)
                                        <p class="text-xs text-slate-500 tabular-nums">Cerrado el {{ $c->fecha_cierre->format('d/m/Y') }} · hace {{ (int) $c->fecha_cierre->diffInDays(today()) }} días</p>
                                    @endif
                                    <div class="barra-cobro mt-1.5 max-w-[12rem]" role="img" aria-label="Pagado {{ $f->porcentaje }} %"><span style="width: {{ $f->porcentaje }}%"></span></div>
                                </td>
                                <td class="text-right tabular-nums whitespace-nowrap text-slate-300 hidden 2xl:table-cell">{{ Dinero::formato($f->valor, $c->moneda) }}</td>
                                <td class="text-right tabular-nums whitespace-nowrap text-emerald-300">{{ Dinero::formato($f->pagado, $c->moneda) }}</td>
                                <td class="text-right tabular-nums whitespace-nowrap font-semibold text-amber-200">{{ Dinero::formato($f->saldo, $c->moneda) }}</td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="{{ route('pagos.create', $c->id) }}" class="btn-sec admin-focus !h-9 text-xs" aria-label="Registrar un pago del contrato #{{ $c->id }}">Registrar pago</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
