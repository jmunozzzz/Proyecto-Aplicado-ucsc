@extends('layouts.admin')

@php
    $editando = $indicador->exists;
    $titulo = $editando ? 'Editar indicador' : 'Nuevo indicador';
    // Valores visibles con coma decimal y sin ceros sobrantes
    $num = function ($v) {
        if ($v === null || $v === '') return '';
        $t = number_format((float) $v, 4, ',', '.');
        return rtrim(rtrim($t, '0'), ',');
    };
    $invalido = fn (string $c) => $errors->has($c) ? 'aria-invalid=true aria-describedby=error-' . $c : '';
@endphp

@section('title', $titulo . ' · ' . $empresa->razon_social)
@section('page_title', $titulo)

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Empresas', 'url' => route('empresas.index')],
        ['label' => $empresa->razon_social, 'url' => route('empresas.show', $empresa)],
        ['label' => $editando ? 'Indicador' : 'Nuevo indicador'],
    ]" />
@endsection

@section('styles')
    @include('empresas._estilos')
@endsection

@section('content')
<div class="space-y-6 max-w-3xl">
    <div class="min-w-0">
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">{{ $titulo }}</h1>
        <p class="text-sm text-slate-400 mt-1">{{ $empresa->razon_social }} · mide el antes y el después de la intervención.</p>
    </div>

    @if ($errors->any())
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-300" role="alert">
            Revisa {{ $errors->count() === 1 ? 'el campo marcado' : 'los ' . $errors->count() . ' campos marcados' }} antes de guardar.
        </div>
    @endif

    <form method="POST" action="{{ $editando ? route('empresas.indicadores.update', [$empresa, $indicador]) : route('empresas.indicadores.store', $empresa) }}"
          class="space-y-6" novalidate id="indicador-form">
        @csrf
        @if ($editando) @method('PATCH') @endif

        <section class="panel p-5" aria-labelledby="indicador-titulo">
            <h2 id="indicador-titulo" class="text-sm font-semibold text-white">Indicador</h2>
            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="indicador" class="block text-xs font-medium text-slate-400 mb-1.5">Nombre <span class="text-rose-300">*</span></label>
                    <input type="text" name="indicador" id="indicador" maxlength="255" class="nm-input-dark" required
                           value="{{ old('indicador', $indicador->indicador) }}" placeholder="Ej: Rotación de jefaturas" {!! $invalido('indicador') !!}>
                    @error('indicador')<p class="campo-error" id="error-indicador">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="unidad" class="block text-xs font-medium text-slate-400 mb-1.5">Unidad <span class="text-rose-300">*</span></label>
                    <input type="text" name="unidad" id="unidad" maxlength="255" class="nm-input-dark" required list="unidades" autocomplete="off"
                           value="{{ old('unidad', $indicador->unidad) }}" {!! $invalido('unidad') !!}>
                    <datalist id="unidades"><option value="%"><option value="puntos"><option value="días"><option value="personas"><option value="CLP"></datalist>
                    @error('unidad')<p class="campo-error" id="error-unidad">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="cohorte_id" class="block text-xs font-medium text-slate-400 mb-1.5">Cohorte asociada</label>
                    <select name="cohorte_id" id="cohorte_id" class="nm-input-dark" {!! $invalido('cohorte_id') !!}>
                        <option value="">{{ $cohortes->isEmpty() ? 'Aún no hay cohortes registradas' : 'Sin cohorte' }}</option>
                        @foreach ($cohortes as $cohorte)
                            <option value="{{ $cohorte->id }}" @selected((string) old('cohorte_id', $indicador->cohorte_id) === (string) $cohorte->id)>
                                {{ $cohorte->programa?->nombre }} · {{ $cohorte->nombre }}
                            </option>
                        @endforeach
                    </select>
                    @error('cohorte_id')<p class="campo-error" id="error-cohorte_id">{{ $message }}</p>@else<p class="campo-ayuda">Opcional: la cohorte cuya intervención se mide.</p>@enderror
                </div>
            </div>
        </section>

        <section class="panel p-5" aria-labelledby="mediciones-titulo">
            <h2 id="mediciones-titulo" class="text-sm font-semibold text-white">Mediciones</h2>
            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="valor_antes" class="block text-xs font-medium text-slate-400 mb-1.5">Valor inicial <span class="text-rose-300">*</span></label>
                    <input type="text" name="valor_antes" id="valor_antes" inputmode="decimal" class="nm-input-dark tabular-nums" required
                           value="{{ old('valor_antes', $num($indicador->valor_antes)) }}" {!! $invalido('valor_antes') !!}>
                    @error('valor_antes')<p class="campo-error" id="error-valor_antes">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="fecha_antes" class="block text-xs font-medium text-slate-400 mb-1.5">Fecha inicial <span class="text-rose-300">*</span></label>
                    <input type="date" name="fecha_antes" id="fecha_antes" class="nm-input-dark" required
                           value="{{ old('fecha_antes', $indicador->fecha_antes?->format('Y-m-d')) }}" {!! $invalido('fecha_antes') !!}>
                    @error('fecha_antes')<p class="campo-error" id="error-fecha_antes">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="valor_despues" class="block text-xs font-medium text-slate-400 mb-1.5">Valor final</label>
                    <input type="text" name="valor_despues" id="valor_despues" inputmode="decimal" class="nm-input-dark tabular-nums"
                           value="{{ old('valor_despues', $num($indicador->valor_despues)) }}" {!! $invalido('valor_despues') !!}>
                    @error('valor_despues')<p class="campo-error" id="error-valor_despues">{{ $message }}</p>@else<p class="campo-ayuda">Déjalo vacío hasta tener la medición final.</p>@enderror
                </div>
                <div>
                    <label for="fecha_despues" class="block text-xs font-medium text-slate-400 mb-1.5">Fecha final</label>
                    <input type="date" name="fecha_despues" id="fecha_despues" class="nm-input-dark"
                           value="{{ old('fecha_despues', $indicador->fecha_despues?->format('Y-m-d')) }}" {!! $invalido('fecha_despues') !!}>
                    @error('fecha_despues')<p class="campo-error" id="error-fecha_despues">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="panel p-5" aria-labelledby="retorno-titulo">
            <h2 id="retorno-titulo" class="text-sm font-semibold text-white">Retorno económico <span class="text-slate-500 font-normal">(opcional)</span></h2>
            <div class="mt-4 grid sm:grid-cols-3 gap-4">
                <div>
                    <label for="beneficio_monetario" class="block text-xs font-medium text-slate-400 mb-1.5">Beneficio</label>
                    <input type="text" name="beneficio_monetario" id="beneficio_monetario" inputmode="decimal" class="nm-input-dark tabular-nums"
                           value="{{ old('beneficio_monetario', $num($indicador->beneficio_monetario)) }}" {!! $invalido('beneficio_monetario') !!}>
                    @error('beneficio_monetario')<p class="campo-error" id="error-beneficio_monetario">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="costo_intervencion" class="block text-xs font-medium text-slate-400 mb-1.5">Costo de la intervención</label>
                    <input type="text" name="costo_intervencion" id="costo_intervencion" inputmode="decimal" class="nm-input-dark tabular-nums"
                           value="{{ old('costo_intervencion', $num($indicador->costo_intervencion)) }}" {!! $invalido('costo_intervencion') !!}>
                    @error('costo_intervencion')<p class="campo-error" id="error-costo_intervencion">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="moneda" class="block text-xs font-medium text-slate-400 mb-1.5">Moneda</label>
                    <input type="text" name="moneda" id="moneda" maxlength="3" list="monedas" class="nm-input-dark uppercase" autocomplete="off"
                           value="{{ old('moneda', $indicador->moneda) }}" {!! $invalido('moneda') !!}>
                    <datalist id="monedas"><option value="CLP"><option value="CLF"><option value="USD"></datalist>
                    @error('moneda')<p class="campo-error" id="error-moneda">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-3">
                    <label for="metodologia" class="block text-xs font-medium text-slate-400 mb-1.5">Metodología</label>
                    <textarea name="metodologia" id="metodologia" rows="4" maxlength="5000" class="nm-input-dark"
                              placeholder="Cómo se midió y cómo se estimó el beneficio" {!! $invalido('metodologia') !!}>{{ old('metodologia', $indicador->metodologia) }}</textarea>
                    @error('metodologia')<p class="campo-error" id="error-metodologia">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <a href="{{ route('empresas.show', $empresa) }}#indicadores-empresa" class="btn-sec admin-focus">Cancelar</a>
            <button type="submit" class="btn-pri admin-focus">{{ $editando ? 'Guardar cambios' : 'Registrar indicador' }}</button>
        </div>
    </form>

    @if ($editando)
        <form method="POST" action="{{ route('empresas.indicadores.destroy', [$empresa, $indicador]) }}" class="panel p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
              onsubmit="return confirm('Se eliminará este indicador de forma permanente. ¿Continuar?')">
            @csrf
            @method('DELETE')
            <p class="text-sm text-slate-400">¿Lo registraste por error? Puedes eliminarlo. No se puede deshacer.</p>
            <button type="submit" class="btn-peligro admin-focus">Eliminar indicador</button>
        </form>
    @endif
</div>
@endsection
