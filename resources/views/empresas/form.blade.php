@extends('layouts.admin')

@php
    $editando = $empresa->exists;
    $titulo = $editando ? 'Editar empresa' : 'Nueva empresa';
    $etiquetasActuales = old('etiquetas', implode(', ', $empresa->etiquetas ?? []));
    $campo = fn (string $nombre) => $errors->has($nombre) ? 'aria-invalid=true aria-describedby=error-' . $nombre : '';
@endphp

@section('title', $titulo)
@section('page_title', $titulo)

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="array_values(array_filter([
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Empresas', 'url' => route('empresas.index')],
        $editando ? ['label' => $empresa->razon_social, 'url' => route('empresas.show', $empresa)] : null,
        ['label' => $editando ? 'Editar' : 'Nueva'],
    ]))" />
@endsection

@section('styles')
    @include('empresas._estilos')
@endsection

@section('content')
<div class="space-y-6 max-w-4xl">

    <div class="min-w-0">
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">{{ $titulo }}</h1>
        <p class="text-sm text-slate-400 mt-1">Los campos marcados con <span class="text-rose-300">*</span> son obligatorios.</p>
    </div>

    @if ($errors->any())
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-300" role="alert" id="errores-formulario">
            Revisa {{ $errors->count() === 1 ? 'el campo marcado' : 'los ' . $errors->count() . ' campos marcados' }} antes de guardar.
        </div>
    @endif

    <form method="POST" action="{{ $editando ? route('empresas.update', $empresa) : route('empresas.store') }}" class="space-y-6" novalidate id="empresa-form">
        @csrf
        @if ($editando) @method('PATCH') @endif

        {{-- ── Identificación ── --}}
        <section class="panel p-5" aria-labelledby="identificacion-titulo">
            <h2 id="identificacion-titulo" class="text-sm font-semibold text-white">Identificación</h2>
            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="rut" class="block text-xs font-medium text-slate-400 mb-1.5">RUT <span class="text-rose-300">*</span></label>
                    <input type="text" name="rut" id="rut" value="{{ old('rut', $empresa->rutFormateado()) }}" class="nm-input-dark tabular-nums"
                           placeholder="76.123.456-7" maxlength="12" autocomplete="off" required {!! $campo('rut') !!}>
                    @error('rut')<p class="campo-error" id="error-rut">{{ $message }}</p>@else<p class="campo-ayuda">Con o sin puntos, con guion y dígito verificador.</p>@enderror
                </div>
                <div>
                    <label for="razon_social" class="block text-xs font-medium text-slate-400 mb-1.5">Razón social <span class="text-rose-300">*</span></label>
                    <input type="text" name="razon_social" id="razon_social" value="{{ old('razon_social', $empresa->razon_social) }}" class="nm-input-dark"
                           maxlength="255" required {!! $campo('razon_social') !!}>
                    @error('razon_social')<p class="campo-error" id="error-razon_social">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="nombre_fantasia" class="block text-xs font-medium text-slate-400 mb-1.5">Nombre de fantasía</label>
                    <input type="text" name="nombre_fantasia" id="nombre_fantasia" value="{{ old('nombre_fantasia', $empresa->nombre_fantasia) }}" class="nm-input-dark"
                           maxlength="255" {!! $campo('nombre_fantasia') !!}>
                    @error('nombre_fantasia')<p class="campo-error" id="error-nombre_fantasia">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        {{-- ── Perfil ── --}}
        <section class="panel p-5" aria-labelledby="perfil-titulo">
            <h2 id="perfil-titulo" class="text-sm font-semibold text-white">Perfil</h2>
            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="rubro_id" class="block text-xs font-medium text-slate-400 mb-1.5">Rubro <span class="text-rose-300">*</span></label>
                    <select name="rubro_id" id="rubro_id" class="nm-input-dark" {!! $campo('rubro_id') !!}>
                        <option value="">{{ $rubros->isEmpty() ? 'Aún no hay rubros: escribe uno abajo' : 'Selecciona un rubro…' }}</option>
                        @foreach ($rubros as $rubro)
                            <option value="{{ $rubro->id }}" @selected((string) old('rubro_id', $empresa->rubro_id) === (string) $rubro->id)>{{ $rubro->nombre }}</option>
                        @endforeach
                    </select>
                    @error('rubro_id')<p class="campo-error" id="error-rubro_id">{{ $message }}</p>@enderror
                    <label for="rubro_nuevo" class="block text-xs font-medium text-slate-400 mt-3 mb-1.5">o crea un rubro nuevo</label>
                    <input type="text" name="rubro_nuevo" id="rubro_nuevo" value="{{ old('rubro_nuevo') }}" class="nm-input-dark"
                           maxlength="255" placeholder="Ej: Retail y consumo masivo" {!! $campo('rubro_nuevo') !!}>
                    @error('rubro_nuevo')<p class="campo-error" id="error-rubro_nuevo">{{ $message }}</p>@else<p class="campo-ayuda">Si escribes uno, se usa en lugar del seleccionado.</p>@enderror
                </div>
                <div class="space-y-4">
                    <div>
                        <label for="tamano" class="block text-xs font-medium text-slate-400 mb-1.5">Tamaño <span class="text-rose-300">*</span></label>
                        <select name="tamano" id="tamano" class="nm-input-dark" required {!! $campo('tamano') !!}>
                            <option value="">Selecciona un tramo…</option>
                            @foreach (\App\Models\Empresa::TAMANOS as $clave => $etiqueta)
                                <option value="{{ $clave }}" @selected(old('tamano', $empresa->tamano) === $clave)>{{ $etiqueta }}</option>
                            @endforeach
                        </select>
                        @error('tamano')<p class="campo-error" id="error-tamano">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="estado" class="block text-xs font-medium text-slate-400 mb-1.5">Estado <span class="text-rose-300">*</span></label>
                        <select name="estado" id="estado" class="nm-input-dark" required {!! $campo('estado') !!}>
                            @foreach (\App\Models\Empresa::ESTADOS as $clave => $etiqueta)
                                <option value="{{ $clave }}" @selected(old('estado', $empresa->estado) === $clave)>{{ $etiqueta }}</option>
                            @endforeach
                        </select>
                        @error('estado')<p class="campo-error" id="error-estado">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div>
                    <label for="region" class="block text-xs font-medium text-slate-400 mb-1.5">Región <span class="text-rose-300">*</span></label>
                    <input type="text" name="region" id="region" value="{{ old('region', $empresa->region) }}" class="nm-input-dark"
                           list="regiones-chile" maxlength="255" required autocomplete="off" {!! $campo('region') !!}>
                    <datalist id="regiones-chile">
                        @foreach (\App\Models\Empresa::REGIONES_CHILE as $region)<option value="{{ $region }}">@endforeach
                    </datalist>
                    @error('region')<p class="campo-error" id="error-region">{{ $message }}</p>@else<p class="campo-ayuda">Elige una región de Chile o escribe otra.</p>@enderror
                </div>
                <div>
                    <label for="ciudad" class="block text-xs font-medium text-slate-400 mb-1.5">Ciudad <span class="text-rose-300">*</span></label>
                    <input type="text" name="ciudad" id="ciudad" value="{{ old('ciudad', $empresa->ciudad) }}" class="nm-input-dark"
                           maxlength="255" required {!! $campo('ciudad') !!}>
                    @error('ciudad')<p class="campo-error" id="error-ciudad">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        {{-- ── Contexto comercial ── --}}
        <section class="panel p-5" aria-labelledby="comercial-titulo">
            <h2 id="comercial-titulo" class="text-sm font-semibold text-white">Contexto comercial</h2>
            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="origen" class="block text-xs font-medium text-slate-400 mb-1.5">Origen</label>
                    <input type="text" name="origen" id="origen" value="{{ old('origen', $empresa->origen) }}" class="nm-input-dark"
                           list="origenes" maxlength="255" autocomplete="off" placeholder="¿Cómo llegó la empresa?" {!! $campo('origen') !!}>
                    <datalist id="origenes">
                        @foreach (\App\Models\Empresa::ORIGENES_SUGERIDOS as $origen)<option value="{{ $origen }}">@endforeach
                    </datalist>
                    @error('origen')<p class="campo-error" id="error-origen">{{ $message }}</p>@enderror
                </div>
                <div class="flex items-start sm:pt-6">
                    <input type="hidden" name="usa_franquicia_sence" value="0">
                    <label for="usa_franquicia_sence" class="flex items-start gap-3 cursor-pointer">
                        <input type="checkbox" name="usa_franquicia_sence" id="usa_franquicia_sence" value="1"
                               class="mt-0.5 w-4 h-4 rounded border-slate-600 bg-slate-900 accent-cyan-500"
                               @checked((bool) old('usa_franquicia_sence', $empresa->usa_franquicia_sence))>
                        <span>
                            <span class="block text-sm text-slate-200">Utiliza franquicia tributaria SENCE</span>
                            <span class="block text-xs text-slate-500 mt-0.5">Para capacitaciones financiadas con la franquicia.</span>
                        </span>
                    </label>
                </div>
                <div class="sm:col-span-2">
                    <label for="objetivos_y_dolores" class="block text-xs font-medium text-slate-400 mb-1.5">Objetivos y dolores</label>
                    <textarea name="objetivos_y_dolores" id="objetivos_y_dolores" rows="5" maxlength="5000" class="nm-input-dark"
                              placeholder="Qué busca la empresa y qué problemas quiere resolver" {!! $campo('objetivos_y_dolores') !!}>{{ old('objetivos_y_dolores', $empresa->objetivos_y_dolores) }}</textarea>
                    @error('objetivos_y_dolores')<p class="campo-error" id="error-objetivos_y_dolores">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="etiquetas" class="block text-xs font-medium text-slate-400 mb-1.5">Etiquetas</label>
                    <input type="text" name="etiquetas" id="etiquetas" value="{{ $etiquetasActuales }}" class="nm-input-dark"
                           maxlength="1000" placeholder="Ej: liderazgo, mandos medios, 2027" {!! $campo('etiquetas') !!}>
                    @error('etiquetas')<p class="campo-error" id="error-etiquetas">{{ $message }}</p>@else<p class="campo-ayuda">Sepáralas con comas.</p>@enderror
                </div>
            </div>
        </section>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <a href="{{ $editando ? route('empresas.show', $empresa) : route('empresas.index') }}" class="btn-sec admin-focus">Cancelar</a>
            <button type="submit" class="btn-pri admin-focus" id="empresa-guardar">{{ $editando ? 'Guardar cambios' : 'Registrar empresa' }}</button>
        </div>
    </form>
</div>
@endsection
