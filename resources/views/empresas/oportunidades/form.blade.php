@extends('layouts.admin')

@php
    $editando = $oportunidad->exists;
    $titulo = $editando ? 'Editar oportunidad' : 'Nueva oportunidad';
    // Valor visible: sin decimales en CLP; en otras monedas, con coma decimal
    $valorActual = old('valor', $oportunidad->valor !== null
        ? number_format((float) $oportunidad->valor, $oportunidad->moneda === 'CLP' ? 0 : 2, ',', '.')
        : '');
    $invalido = fn (string $c) => $errors->has($c) ? 'aria-invalid=true aria-describedby=error-' . $c : '';
@endphp

@section('title', $titulo . ' · ' . $empresa->razon_social)
@section('page_title', $titulo)

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Empresas', 'url' => route('empresas.index')],
        ['label' => $empresa->razon_social, 'url' => route('empresas.show', $empresa)],
        ['label' => $editando ? 'Oportunidad' : 'Nueva oportunidad'],
    ]" />
@endsection

@section('styles')
    @include('empresas._estilos')
@endsection

@section('content')
<div class="space-y-6 max-w-3xl">
    <div class="min-w-0">
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">{{ $titulo }}</h1>
        <p class="text-sm text-slate-400 mt-1">{{ $empresa->razon_social }}</p>
    </div>

    @if ($errors->any())
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-300" role="alert">
            Revisa {{ $errors->count() === 1 ? 'el campo marcado' : 'los ' . $errors->count() . ' campos marcados' }} antes de guardar.
        </div>
    @endif

    @if ($programas->isEmpty())
        <div class="panel p-5 text-sm text-slate-300" role="note">
            Aún no hay programas en el catálogo. Sincronízalos desde
            <a href="{{ route('programas.index') }}" class="text-cyan-300 hover:text-cyan-200 font-medium">Programas / Cursos</a> para registrar oportunidades.
        </div>
    @endif

    <form method="POST" action="{{ $editando ? route('empresas.oportunidades.update', [$empresa, $oportunidad]) : route('empresas.oportunidades.store', $empresa) }}"
          class="space-y-6" novalidate id="oportunidad-form">
        @csrf
        @if ($editando) @method('PATCH') @endif

        <section class="panel p-5" aria-labelledby="propuesta-titulo">
            <h2 id="propuesta-titulo" class="text-sm font-semibold text-white">Propuesta</h2>
            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label for="programa_id" class="block text-xs font-medium text-slate-400 mb-1.5">Programa <span class="text-rose-300">*</span></label>
                    <select name="programa_id" id="programa_id" class="nm-input-dark" required {!! $invalido('programa_id') !!}>
                        <option value="">Selecciona un programa…</option>
                        @foreach ($programas as $programa)
                            <option value="{{ $programa->id }}" @selected((string) old('programa_id', $oportunidad->programa_id) === (string) $programa->id)
                                    @if (blank($programa->codigo_sence)) data-sin-sence @endif>
                                {{ $programa->nombre }}{{ $programa->activo ? '' : ' (inactivo)' }}
                            </option>
                        @endforeach
                    </select>
                    @error('programa_id')<p class="campo-error" id="error-programa_id">{{ $message }}</p>@enderror
                    @if ($empresa->usa_franquicia_sence)
                        {{-- Aviso (no bloquea): la empresa usa la franquicia y el programa no tiene código SENCE --}}
                        <p class="mt-2 flex items-start gap-1.5 text-xs text-amber-200" id="aviso-sence" role="status" hidden>
                            <x-icon name="exclamation-triangle" class="w-4 h-4 shrink-0" />
                            <span>Esta empresa usa la franquicia SENCE y el programa elegido no tiene código SENCE. Puedes registrar la oportunidad, pero el curso necesitará código para usar la franquicia.</span>
                        </p>
                    @endif
                </div>
                <div>
                    <label for="participantes" class="block text-xs font-medium text-slate-400 mb-1.5">Participantes <span class="text-rose-300">*</span></label>
                    <input type="number" name="participantes" id="participantes" min="1" step="1" class="nm-input-dark tabular-nums" required
                           value="{{ old('participantes', $oportunidad->participantes) }}" {!! $invalido('participantes') !!}>
                    @error('participantes')<p class="campo-error" id="error-participantes">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="fecha_propuesta" class="block text-xs font-medium text-slate-400 mb-1.5">Fecha de la propuesta <span class="text-rose-300">*</span></label>
                    <input type="date" name="fecha_propuesta" id="fecha_propuesta" class="nm-input-dark" required
                           value="{{ old('fecha_propuesta', $oportunidad->fecha_propuesta?->format('Y-m-d')) }}" {!! $invalido('fecha_propuesta') !!}>
                    @error('fecha_propuesta')<p class="campo-error" id="error-fecha_propuesta">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="valor" class="block text-xs font-medium text-slate-400 mb-1.5">Valor <span class="text-rose-300">*</span></label>
                    <input type="text" name="valor" id="valor" inputmode="decimal" class="nm-input-dark tabular-nums" required
                           value="{{ $valorActual }}" placeholder="Ej: 4.500.000" {!! $invalido('valor') !!}>
                    @error('valor')<p class="campo-error" id="error-valor">{{ $message }}</p>@else<p class="campo-ayuda">Monto total de la propuesta.</p>@enderror
                </div>
                <div>
                    <label for="moneda" class="block text-xs font-medium text-slate-400 mb-1.5">Moneda <span class="text-rose-300">*</span></label>
                    <input type="text" name="moneda" id="moneda" list="monedas" maxlength="3" class="nm-input-dark uppercase" required autocomplete="off"
                           value="{{ old('moneda', $oportunidad->moneda) }}" {!! $invalido('moneda') !!}>
                    <datalist id="monedas"><option value="CLP"><option value="CLF"><option value="USD"><option value="EUR"></datalist>
                    @error('moneda')<p class="campo-error" id="error-moneda">{{ $message }}</p>@else<p class="campo-ayuda">Código de 3 letras: CLP, USD, CLF (UF)…</p>@enderror
                </div>
            </div>
        </section>

        <section class="panel p-5" aria-labelledby="etapa-titulo">
            <h2 id="etapa-titulo" class="text-sm font-semibold text-white">Etapa y cierre</h2>
            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="etapa" class="block text-xs font-medium text-slate-400 mb-1.5">Etapa <span class="text-rose-300">*</span></label>
                    <select name="etapa" id="etapa" class="nm-input-dark" required {!! $invalido('etapa') !!}>
                        @foreach (\App\Models\Contrato::ETAPAS as $clave => $etiqueta)
                            <option value="{{ $clave }}" @selected(old('etapa', $oportunidad->etapa) === $clave)>{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                    @error('etapa')<p class="campo-error" id="error-etapa">{{ $message }}</p>@enderror
                </div>
                <div data-solo-cierre>
                    <label for="fecha_cierre" class="block text-xs font-medium text-slate-400 mb-1.5">Fecha de cierre <span class="text-rose-300">*</span></label>
                    <input type="date" name="fecha_cierre" id="fecha_cierre" class="nm-input-dark"
                           value="{{ old('fecha_cierre', $oportunidad->fecha_cierre?->format('Y-m-d')) }}" {!! $invalido('fecha_cierre') !!}>
                    @error('fecha_cierre')<p class="campo-error" id="error-fecha_cierre">{{ $message }}</p>@else<p class="campo-ayuda">Solo para oportunidades ganadas o perdidas.</p>@enderror
                </div>
                <div class="sm:col-span-2" data-solo-perdida>
                    <label for="motivo_perdida" class="block text-xs font-medium text-slate-400 mb-1.5">Motivo de la pérdida <span class="text-rose-300">*</span></label>
                    <input type="text" name="motivo_perdida" id="motivo_perdida" maxlength="255" class="nm-input-dark"
                           value="{{ old('motivo_perdida', $oportunidad->motivo_perdida) }}" placeholder="Ej: presupuesto congelado hasta 2027" {!! $invalido('motivo_perdida') !!}>
                    @error('motivo_perdida')<p class="campo-error" id="error-motivo_perdida">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <a href="{{ route('empresas.show', $empresa) }}#oportunidades-empresa" class="btn-sec admin-focus">Cancelar</a>
            <button type="submit" class="btn-pri admin-focus" @disabled($programas->isEmpty())>{{ $editando ? 'Guardar cambios' : 'Registrar oportunidad' }}</button>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script>
    // Muestra la fecha de cierre y el motivo solo cuando la etapa los usa (el servidor valida igual)
    (function () {
        const etapa = document.getElementById('etapa');
        const cierre = document.querySelector('[data-solo-cierre]');
        const perdida = document.querySelector('[data-solo-perdida]');
        const actualizar = () => {
            cierre.hidden = !['ganada', 'perdida'].includes(etapa.value);
            perdida.hidden = etapa.value !== 'perdida';
        };
        etapa.addEventListener('change', actualizar);
        actualizar();

        // Aviso SENCE según el programa elegido
        const programa = document.getElementById('programa_id');
        const aviso = document.getElementById('aviso-sence');
        if (aviso) {
            const revisar = () => { aviso.hidden = !programa.selectedOptions[0]?.hasAttribute('data-sin-sence'); };
            programa.addEventListener('change', revisar);
            revisar();
        }
    })();
</script>
@endsection
