@extends('layouts.admin')

@section('title', 'Rectificar datos · ' . $persona->nombre_completo)
@section('page_title', 'Rectificar datos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Privacidad y datos', 'url' => route('privacidad.solicitudes.index')],
        ['label' => 'Solicitud #' . $solicitud->id, 'url' => route('privacidad.solicitudes.show', $solicitud)],
        ['label' => 'Rectificar'],
    ]" />
@endsection

@section('styles')
    @include('privacidad._estilos')
@endsection

@section('content')
@php
    $invalido = fn (string $c) => $errors->has($c) ? 'aria-invalid=true aria-describedby=error-' . $c : '';
    $campos = [
        ['nombres', 'Nombres', 'text', true, 'given-name'],
        ['apellidos', 'Apellidos', 'text', true, 'family-name'],
        ['email', 'Correo', 'email', true, 'email'],
        ['telefono', 'Teléfono', 'tel', false, 'tel'],
        ['pais', 'País (código de 2 letras)', 'text', false, 'country'],
        ['region', 'Región', 'text', false, 'address-level1'],
        ['ciudad', 'Ciudad', 'text', false, 'address-level2'],
        ['fecha_nacimiento', 'Fecha de nacimiento', 'date', false, 'bday'],
        ['nivel_educacional', 'Nivel educacional', 'text', false, 'off'],
        ['linkedin', 'Perfil de LinkedIn', 'url', false, 'url'],
    ];
    $valor = fn (string $c) => old($c, $c === 'fecha_nacimiento' ? $persona->fecha_nacimiento?->format('Y-m-d') : $persona->{$c});
@endphp
<div class="space-y-6 max-w-3xl">
    <div>
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Rectificar datos</h1>
        <p class="text-sm text-slate-400 mt-1">{{ $persona->nombre_completo }} · solicitud #{{ $solicitud->id }}</p>
    </div>

    <div class="panel p-4 text-sm text-slate-300">
        <p class="text-xs font-medium text-slate-400">Lo que pide el titular</p>
        <p class="mt-1 whitespace-pre-line">{{ $solicitud->detalle }}</p>
    </div>

    @if ($errors->any())
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-300" role="alert">Revisa los campos marcados.</div>
    @endif

    <form method="POST" action="{{ route('privacidad.solicitudes.rectificar', $solicitud) }}" class="space-y-6" novalidate id="rectificar-form">
        @csrf
        @method('PATCH')
        <section class="panel p-5" aria-label="Datos personales">
            <div class="grid sm:grid-cols-2 gap-4">
                @foreach ($campos as [$c, $etiqueta, $tipo, $req, $auto])
                    <div>
                        <label for="{{ $c }}" class="block text-xs font-medium text-slate-400 mb-1.5">{{ $etiqueta }} @if ($req)<span class="text-rose-300">*</span>@endif</label>
                        <input type="{{ $tipo }}" name="{{ $c }}" id="{{ $c }}" class="nm-input-dark" autocomplete="{{ $auto }}" value="{{ $valor($c) }}" {!! $invalido($c) !!}>
                        @error($c)<p class="campo-error" id="error-{{ $c }}">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <fieldset class="sm:col-span-2 grid sm:grid-cols-3 gap-4 pt-2">
                    <legend class="text-xs font-medium text-slate-400 mb-2">Documento de identidad</legend>
                    <div>
                        <label for="tipo_documento" class="block text-xs text-slate-500 mb-1.5">Tipo</label>
                        <select name="tipo_documento" id="tipo_documento" class="nm-input-dark">
                            <option value="">Sin documento</option>
                            @foreach (['rut' => 'RUT', 'pasaporte' => 'Pasaporte', 'otro' => 'Otro'] as $k => $e)
                                <option value="{{ $k }}" @selected(old('tipo_documento', $persona->tipo_documento) === $k)>{{ $e }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="numero_documento" class="block text-xs text-slate-500 mb-1.5">Número</label>
                        <input type="text" name="numero_documento" id="numero_documento" class="nm-input-dark" value="{{ old('numero_documento', $persona->numero_documento) }}" {!! $invalido('numero_documento') !!}>
                        @error('numero_documento')<p class="campo-error" id="error-numero_documento">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="pais_documento" class="block text-xs text-slate-500 mb-1.5">País</label>
                        <input type="text" name="pais_documento" id="pais_documento" class="nm-input-dark" maxlength="2" value="{{ old('pais_documento', $persona->pais_documento) }}" {!! $invalido('pais_documento') !!}>
                        @error('pais_documento')<p class="campo-error" id="error-pais_documento">{{ $message }}</p>@enderror
                    </div>
                </fieldset>
            </div>
            @if ($persona->id_systeme_contacto)
                <p class="mt-4 text-xs text-slate-500">Nombre, apellido, correo, teléfono y país también se actualizarán en su contacto de Systeme.io (por la cola).</p>
            @endif
        </section>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <a href="{{ route('privacidad.solicitudes.show', $solicitud) }}" class="btn-sec admin-focus">Cancelar</a>
            <button type="submit" class="btn-pri admin-focus">Guardar rectificación</button>
        </div>
    </form>
</div>
@endsection
