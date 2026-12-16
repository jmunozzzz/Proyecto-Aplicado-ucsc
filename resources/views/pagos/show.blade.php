@extends('layouts.admin')

@section('title', 'Pago #' . $pago->id)
@section('page_title', 'Pagos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Pagos', 'url' => route('pagos.index')],
        ['label' => 'Pago #' . $pago->id],
    ]" />
@endsection

@section('styles')
    @include('pagos._estilos')
@endsection

@section('content')
@php use App\Support\Dinero; use App\Http\Controllers\PagoController; $manual = $pago->manual; @endphp
<div class="max-w-3xl space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight tabular-nums {{ $pago->estado === 'aprobado' ? '' : 'line-through text-slate-400' }}">{{ Dinero::formato($pago->monto, $pago->moneda) }}</h1>
            <p class="text-sm text-slate-400 mt-1">{{ PagoController::pagador($pago) }} · {{ PagoController::concepto($pago) }}</p>
        </div>
        <span class="badge badge-pago-{{ $pago->estado }} self-start" id="estado-pago">{{ $pago->estadoLabel() }}</span>
    </div>

    @if ($errors->any())
        <div class="panel p-4 text-sm text-rose-100" role="alert" id="errores-pago">
            <ul class="space-y-1">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <dl class="panel p-5 grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
        <div><dt class="text-slate-400">Fecha</dt><dd class="text-white mt-0.5 tabular-nums">{{ $pago->fecha?->local()->format('d/m/Y') }}</dd></div>
        <div><dt class="text-slate-400">Origen</dt><dd class="text-white mt-0.5">{{ $pago->esManual() ? 'Contrato (registrado a mano)' : 'Systeme.io' }}</dd></div>
        <div><dt class="text-slate-400">Medio</dt><dd class="text-white mt-0.5">{{ $pago->medioLabel() }}</dd></div>
        @if ($manual)
            <div><dt class="text-slate-400">Comprobante</dt><dd class="text-white mt-0.5">{{ $manual->comprobante ?? '—' }}</dd></div>
            <div><dt class="text-slate-400">Registrado por</dt><dd class="text-white mt-0.5">{{ $manual->registradoPor?->nombreVisible() ?? '—' }} <span class="block text-xs text-slate-500 tabular-nums">{{ $manual->registrado_en?->local()->format('d/m/Y H:i') }}</span></dd></div>
            @if ($manual->nota)
                <div class="sm:col-span-3"><dt class="text-slate-400">Nota</dt><dd class="text-slate-200 mt-0.5 whitespace-pre-line">{{ $manual->nota }}</dd></div>
            @endif
        @else
            <div class="sm:col-span-2"><dt class="text-slate-400">Transacción</dt><dd class="text-slate-300 mt-0.5 font-mono text-xs break-all">{{ $pago->id_transaccion }}</dd></div>
        @endif
        @if ($pago->venta?->empresaPagadora)
            <div><dt class="text-slate-400">Empresa</dt><dd class="mt-0.5"><a href="{{ route('empresas.show', $pago->venta->empresa_pagadora_id) }}" class="text-nm-cyan hover:text-cyan-300 admin-focus rounded">{{ $pago->venta->empresaPagadora->razon_social }}</a></dd></div>
        @elseif ($pago->venta?->personaPagadora)
            <div><dt class="text-slate-400">Persona</dt><dd class="mt-0.5"><a href="{{ route('personas.show', $pago->venta->persona_pagadora_id) }}" class="text-nm-cyan hover:text-cyan-300 admin-focus rounded">Ver ficha</a></dd></div>
        @endif
    </dl>

    @if ($manual?->anulado_en)
        <div class="panel p-4 text-sm" id="anulacion-pago">
            <p class="text-rose-200 font-medium">Anulado el {{ $manual->anulado_en->local()->format('d/m/Y H:i') }} por {{ $manual->anuladoPor?->nombreVisible() ?? '—' }}</p>
            <p class="text-slate-300 mt-1">Motivo: {{ $manual->motivo_anulacion }}</p>
        </div>
    @endif

    @if ($contrato && $saldo)
        <div class="panel p-5 space-y-3" id="saldo-contrato">
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold text-white">Contrato #{{ $contrato->id }} · {{ $contrato->programa?->nombre }}</h2>
                @if (bccomp($saldo['saldo'], '0', 2) > 0 && $contrato->etapa === \App\Models\Contrato::ETAPA_GANADA)
                    <a href="{{ route('pagos.create', $contrato->id) }}" class="btn-sec admin-focus !h-9 text-xs">Registrar otro pago</a>
                @endif
            </div>
            <div class="barra-cobro" role="img" aria-label="Pagado {{ $saldo['porcentaje'] }} %"><span style="width: {{ $saldo['porcentaje'] }}%"></span></div>
            <p class="text-sm text-slate-300 tabular-nums">
                Pagado {{ Dinero::formato($saldo['pagado'], $contrato->moneda) }} de {{ Dinero::formato($saldo['valor'], $contrato->moneda) }}
                · <span class="text-amber-200">saldo {{ Dinero::formato($saldo['saldo'], $contrato->moneda) }}</span>
                @if (bccomp($saldo['exceso'], '0', 2) > 0) · <span class="text-rose-200">pagado de más {{ Dinero::formato($saldo['exceso'], $contrato->moneda) }}</span>@endif
            </p>
        </div>
    @endif

    @if ($pago->esManual() && $pago->estado === 'aprobado')
        <form method="POST" action="{{ route('pagos.anular', $pago->id) }}" class="panel p-5 space-y-3" id="form-anular"
              onsubmit="return confirm('¿Anular este pago? Dejará de contar en los ingresos y en el saldo del contrato.')">
            @csrf
            <h2 class="font-semibold text-white">Anular el pago</h2>
            <p class="text-sm text-slate-400">Para pagos registrados por error o devueltos. No se borra: queda anulado, con el motivo y quién lo anuló.</p>
            <label for="motivo" class="sr-only">Motivo</label>
            <input type="text" id="motivo" name="motivo" value="{{ old('motivo') }}" maxlength="500" required class="nm-input-dark" placeholder="Motivo de la anulación">
            <button type="submit" class="btn-peligro admin-focus">Anular pago</button>
        </form>
    @elseif (! $pago->esManual())
        <p class="text-xs text-slate-500">Los pagos de Systeme.io se anulan o reembolsan en Systeme.io; el cambio llega aquí solo.</p>
    @endif
</div>
@endsection
