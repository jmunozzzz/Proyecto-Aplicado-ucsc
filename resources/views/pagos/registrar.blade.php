@extends('layouts.admin')

@section('title', 'Registrar pago')
@section('page_title', 'Pagos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Pagos', 'url' => route('pagos.index')],
        ['label' => 'Registrar pago'],
    ]" />
@endsection

@section('styles')
    @include('pagos._estilos')
@endsection

@section('content')
@php use App\Support\Dinero; $sinDecimales = Dinero::sinDecimales($contrato->moneda); @endphp
<div class="max-w-2xl space-y-6">
    <div>
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Registrar un pago</h1>
        <p class="text-sm text-slate-400 mt-1">
            <a href="{{ route('empresas.show', $contrato->empresa_id) }}#oportunidades-empresa" class="text-white hover:text-cyan-200 admin-focus rounded">{{ $contrato->empresa?->razon_social }}</a>
            · Contrato #{{ $contrato->id }} · {{ $contrato->programa?->nombre ?? 'Programa no disponible' }}
        </p>
    </div>

    <dl class="panel p-5 grid grid-cols-3 gap-4 text-sm" id="saldo-contrato">
        <div><dt class="text-slate-400">Valor</dt><dd class="text-white mt-0.5 tabular-nums">{{ Dinero::formato($saldo['valor'], $contrato->moneda) }}</dd></div>
        <div><dt class="text-slate-400">Pagado</dt><dd class="text-emerald-300 mt-0.5 tabular-nums">{{ Dinero::formato($saldo['pagado'], $contrato->moneda) }}</dd></div>
        <div><dt class="text-slate-400">Saldo</dt><dd class="text-amber-200 font-semibold mt-0.5 tabular-nums">{{ Dinero::formato($saldo['saldo'], $contrato->moneda) }}</dd></div>
    </dl>

    @if ($errors->any())
        <div class="panel p-4 text-sm text-rose-100" role="alert" id="errores-pago">
            <ul class="space-y-1">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('pagos.store', $contrato->id) }}" class="panel p-5 sm:p-6 space-y-5">
        @csrf
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label for="monto" class="block text-sm font-medium text-slate-300 mb-1.5">Monto ({{ $contrato->moneda }})</label>
                <input type="text" id="monto" name="monto" inputmode="{{ $sinDecimales ? 'numeric' : 'decimal' }}" value="{{ old('monto', bccomp($saldo['saldo'], '0', 2) > 0 ? number_format((float) $saldo['saldo'], $sinDecimales ? 0 : 2, ',', '.') : '') }}"
                       class="nm-input-dark tabular-nums" required maxlength="30" autocomplete="off" aria-describedby="ayuda-monto">
                <p id="ayuda-monto" class="text-xs text-slate-500 mt-1">{{ $sinDecimales ? 'Sin decimales, por ejemplo 1.500.000.' : 'Por ejemplo 1.250,50.' }} La moneda es la del contrato.</p>
            </div>
            <div>
                <label for="fecha" class="block text-sm font-medium text-slate-300 mb-1.5">Fecha del pago</label>
                <input type="date" id="fecha" name="fecha" value="{{ old('fecha', now()->local()->format('Y-m-d')) }}" max="{{ now()->local()->format('Y-m-d') }}" class="nm-input-dark" required>
            </div>
            <div>
                <label for="medio" class="block text-sm font-medium text-slate-300 mb-1.5">Medio</label>
                <select id="medio" name="medio" class="nm-input-dark">
                    @foreach ($medios as $valor => $label)
                        <option value="{{ $valor }}" @selected(old('medio', 'transferencia') === $valor)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="comprobante" class="block text-sm font-medium text-slate-300 mb-1.5">N.º de factura o comprobante <span class="text-slate-500 font-normal">(opcional)</span></label>
                <input type="text" id="comprobante" name="comprobante" value="{{ old('comprobante') }}" class="nm-input-dark" maxlength="100" autocomplete="off">
            </div>
        </div>
        <div>
            <label for="nota" class="block text-sm font-medium text-slate-300 mb-1.5">Nota <span class="text-slate-500 font-normal">(opcional)</span></label>
            <textarea id="nota" name="nota" rows="2" maxlength="500" class="nm-input-dark">{{ old('nota') }}</textarea>
        </div>

        @if (session('exceso'))
            <label class="flex items-start gap-3 text-sm text-amber-100 panel p-3" id="confirmar-exceso">
                <input type="checkbox" name="confirmar_exceso" value="1" class="mt-1">
                <span>Sí, el monto supera el saldo y quiero registrarlo igual (por ejemplo, el contrato se amplió).</span>
            </label>
        @endif

        <div class="flex gap-3">
            <button type="submit" class="btn-pri admin-focus">Registrar pago</button>
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('pagos.por-cobrar') }}" class="btn-sec admin-focus">Cancelar</a>
        </div>
    </form>
</div>
@endsection
