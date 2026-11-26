@extends('layouts.admin')

@section('title', 'Registrar solicitud de derechos')
@section('page_title', 'Registrar solicitud')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Privacidad y datos', 'url' => route('privacidad.solicitudes.index')],
        ['label' => 'Registrar solicitud'],
    ]" />
@endsection

@section('styles')
    @include('privacidad._estilos')
@endsection

@section('content')
@php
    $invalido = fn (string $c) => $errors->has($c) ? 'aria-invalid=true aria-describedby=error-' . $c : '';
    $ahora = now()->timezone('America/Santiago')->format('Y-m-d\TH:i');
@endphp
<div class="space-y-6 max-w-3xl">
    <div>
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Registrar solicitud de derechos</h1>
        <p class="text-sm text-slate-400 mt-1">El plazo legal de {{ config('privacidad.plazos.respuesta_dias') }} días {{ config('privacidad.plazos.tipo_dias') }} se cuenta desde la fecha de recepción.</p>
    </div>

    {{-- Paso 1: titular --}}
    <section class="panel p-5" aria-labelledby="titular-titulo">
        <h2 id="titular-titulo" class="text-sm font-semibold text-white">1. Titular de los datos</h2>
        @if ($persona)
            <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-medium text-white">{{ $persona->nombre_completo }}</p>
                    <p class="text-xs text-slate-400 break-all">{{ $persona->email }}</p>
                </div>
                <a href="{{ route('privacidad.solicitudes.create') }}" class="enlace-accion admin-focus">Cambiar</a>
            </div>
        @else
            <form method="GET" action="{{ route('privacidad.solicitudes.create') }}" class="mt-3 flex gap-2" role="search">
                <label for="buscar-persona" class="sr-only">Buscar persona por nombre o correo</label>
                <input type="search" name="q" id="buscar-persona" value="{{ $busqueda }}" class="nm-input-dark" placeholder="Nombre, apellido o correo…" autocomplete="off" autofocus>
                <button type="submit" class="btn-sec admin-focus shrink-0">Buscar</button>
            </form>
            @if ($busqueda !== '')
                @if ($resultados->isEmpty())
                    <p class="mt-3 text-sm text-slate-400">Sin coincidencias. Si el titular no está registrado, primero créalo en Personas (o confirma con él la dirección de correo que usó).</p>
                @else
                    <ul class="mt-3 divide-y divide-slate-800">
                        @foreach ($resultados as $r)
                            <li class="py-2.5 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm text-white">{{ $r->nombre_completo }}</p>
                                    <p class="text-xs text-slate-400 break-all">{{ $r->email }}</p>
                                </div>
                                <a href="{{ route('privacidad.solicitudes.create', ['persona' => $r->id]) }}" class="btn-sec admin-focus !h-8 text-xs shrink-0">Elegir</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endif
        @endif
    </section>

    {{-- Paso 2: solicitud --}}
    @if ($persona)
        <form method="POST" action="{{ route('privacidad.solicitudes.store') }}" class="space-y-6" novalidate id="solicitud-form">
            @csrf
            <input type="hidden" name="persona_id" value="{{ $persona->id }}">
            <section class="panel p-5" aria-labelledby="solicitud-titulo">
                <h2 id="solicitud-titulo" class="text-sm font-semibold text-white">2. Solicitud</h2>
                <div class="mt-4 grid sm:grid-cols-2 gap-4">
                    <fieldset class="sm:col-span-2">
                        <legend class="text-xs font-medium text-slate-400 mb-2">Derecho que ejerce <span class="text-rose-300">*</span></legend>
                        <div class="grid sm:grid-cols-2 gap-2">
                            @foreach (config('privacidad.tipos_solicitud') as $clave => $t)
                                <label class="flex items-start gap-2.5 rounded-lg border border-slate-800 px-3 py-2.5 cursor-pointer hover:border-slate-600">
                                    <input type="radio" name="tipo" value="{{ $clave }}" class="mt-1 accent-cyan-500" @checked(old('tipo') === $clave) required>
                                    <span>
                                        <span class="block text-sm text-slate-200">{{ $t['label'] }}</span>
                                        <span class="block text-xs text-slate-500">{{ $t['descripcion'] }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error('tipo')<p class="campo-error">{{ $message }}</p>@enderror
                    </fieldset>
                    <div>
                        <label for="canal" class="block text-xs font-medium text-slate-400 mb-1.5">Canal <span class="text-rose-300">*</span></label>
                        <select name="canal" id="canal" class="nm-input-dark" {!! $invalido('canal') !!}>
                            @foreach (config('privacidad.canales') as $clave => $etiqueta)
                                <option value="{{ $clave }}" @selected(old('canal', 'correo') === $clave)>{{ $etiqueta }}</option>
                            @endforeach
                        </select>
                        @error('canal')<p class="campo-error" id="error-canal">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="fecha" class="block text-xs font-medium text-slate-400 mb-1.5">Recibida el (hora de Chile) <span class="text-rose-300">*</span></label>
                        <input type="datetime-local" name="fecha" id="fecha" class="nm-input-dark tabular-nums" max="{{ $ahora }}" value="{{ old('fecha', $ahora) }}" {!! $invalido('fecha') !!}>
                        @error('fecha')<p class="campo-error" id="error-fecha">{{ $message }}</p>@enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="detalle" class="block text-xs font-medium text-slate-400 mb-1.5">Qué pide el titular <span class="text-rose-300">*</span></label>
                        <textarea name="detalle" id="detalle" rows="5" maxlength="5000" class="nm-input-dark" placeholder="Copia o resume la solicitud tal como llegó." {!! $invalido('detalle') !!}>{{ old('detalle') }}</textarea>
                        @error('detalle')<p class="campo-error" id="error-detalle">{{ $message }}</p>@enderror
                    </div>
                </div>
            </section>
            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                <a href="{{ route('privacidad.solicitudes.index') }}" class="btn-sec admin-focus">Cancelar</a>
                <button type="submit" class="btn-pri admin-focus">Registrar solicitud</button>
            </div>
        </form>
    @endif
</div>
@endsection
