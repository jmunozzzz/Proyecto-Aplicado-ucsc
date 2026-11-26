@extends('layouts.admin')

@php
    $editando = $reporte->exists;
    $titulo = $editando ? 'Editar reporte' : 'Nuevo reporte';
    $invalido = fn (string $c) => $errors->has($c) ? 'aria-invalid=true aria-describedby=error-' . $c : '';
    $zonaActual = old('zona_horaria', $reporte->zona_horaria ?? 'America/Santiago');
    // La próxima ejecución se muestra en la zona horaria del reporte
    $proxima = old('proxima_ejecucion', $reporte->proxima_ejecucion?->timezone($zonaActual)->format('Y-m-d\TH:i'));
    $elegidos = array_map('intval', (array) old('destinatarios', $seleccionados));
    $zonas = ['America/Santiago', 'America/Punta_Arenas', 'Pacific/Easter', 'America/Lima', 'America/Bogota', 'America/Mexico_City', 'America/Argentina/Buenos_Aires', 'Europe/Madrid', 'UTC'];
    if (! in_array($zonaActual, $zonas, true)) { $zonas[] = $zonaActual; }
@endphp

@section('title', $titulo . ' · ' . $empresa->razon_social)
@section('page_title', $titulo)

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Empresas', 'url' => route('empresas.index')],
        ['label' => $empresa->razon_social, 'url' => route('empresas.show', $empresa)],
        ['label' => $editando ? 'Reporte' : 'Nuevo reporte'],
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

    <form method="POST" action="{{ $editando ? route('empresas.reportes.update', [$empresa, $reporte]) : route('empresas.reportes.store', $empresa) }}"
          class="space-y-6" novalidate id="reporte-form">
        @csrf
        @if ($editando) @method('PATCH') @endif

        <section class="panel p-5" aria-labelledby="contenido-titulo">
            <h2 id="contenido-titulo" class="text-sm font-semibold text-white">Contenido y frecuencia</h2>
            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label for="nombre" class="block text-xs font-medium text-slate-400 mb-1.5">Nombre <span class="text-rose-300">*</span></label>
                    <input type="text" name="nombre" id="nombre" class="nm-input-dark" maxlength="255" required
                           placeholder="Ej: Avance mensual para Gerencia de Personas" value="{{ old('nombre', $reporte->nombre) }}" {!! $invalido('nombre') !!}>
                    @error('nombre')<p class="campo-error" id="error-nombre">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="tipo" class="block text-xs font-medium text-slate-400 mb-1.5">Contenido <span class="text-rose-300">*</span></label>
                    <select name="tipo" id="tipo" class="nm-input-dark" required {!! $invalido('tipo') !!}>
                        @foreach (\App\Models\ReporteProgramado::TIPOS as $clave => $etiqueta)
                            <option value="{{ $clave }}" @selected(old('tipo', $reporte->tipo) === $clave)>{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                    @error('tipo')<p class="campo-error" id="error-tipo">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="frecuencia" class="block text-xs font-medium text-slate-400 mb-1.5">Frecuencia <span class="text-rose-300">*</span></label>
                    <select name="frecuencia" id="frecuencia" class="nm-input-dark" required {!! $invalido('frecuencia') !!}>
                        @foreach (\App\Models\ReporteProgramado::FRECUENCIAS as $clave => $etiqueta)
                            <option value="{{ $clave }}" @selected(old('frecuencia', $reporte->frecuencia) === $clave)>{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                    @error('frecuencia')<p class="campo-error" id="error-frecuencia">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="proxima_ejecucion" class="block text-xs font-medium text-slate-400 mb-1.5">Primer envío</label>
                    <input type="datetime-local" name="proxima_ejecucion" id="proxima_ejecucion" class="nm-input-dark tabular-nums"
                           value="{{ $proxima }}" {!! $invalido('proxima_ejecucion') !!}>
                    @error('proxima_ejecucion')<p class="campo-error" id="error-proxima_ejecucion">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="zona_horaria" class="block text-xs font-medium text-slate-400 mb-1.5">Zona horaria <span class="text-rose-300">*</span></label>
                    <select name="zona_horaria" id="zona_horaria" class="nm-input-dark" required {!! $invalido('zona_horaria') !!}>
                        @foreach ($zonas as $zona)
                            <option value="{{ $zona }}" @selected($zonaActual === $zona)>{{ str_replace(['_', '/'], [' ', ' / '], $zona) }}</option>
                        @endforeach
                    </select>
                    @error('zona_horaria')<p class="campo-error" id="error-zona_horaria">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="panel p-5" aria-labelledby="destinatarios-titulo">
            <h2 id="destinatarios-titulo" class="text-sm font-semibold text-white">Destinatarios</h2>
            <p class="text-xs text-slate-400 mt-0.5">Contactos activos de la empresa que recibirán el reporte.</p>

            @if ($contactos->isEmpty())
                <p class="mt-3 text-sm text-slate-400">
                    La empresa aún no tiene contactos.
                    <a href="{{ route('empresas.show', $empresa) }}#contactos-empresa" class="text-cyan-300 hover:text-cyan-200 font-medium">Agrega uno en la ficha</a>.
                </p>
            @else
                <ul class="mt-3 divide-y divide-slate-800" @if ($errors->has('destinatarios')) aria-describedby="error-destinatarios" @endif>
                    @foreach ($contactos as $contacto)
                        <li class="py-2.5 {{ $contacto->activo ? '' : 'opacity-60' }}">
                            <label class="flex items-start gap-3 {{ $contacto->activo ? 'cursor-pointer' : 'cursor-not-allowed' }}">
                                <input type="checkbox" name="destinatarios[]" value="{{ $contacto->id }}" class="mt-0.5 w-4 h-4 accent-cyan-500"
                                       @checked(in_array($contacto->id, $elegidos, true)) @disabled(! $contacto->activo && ! in_array($contacto->id, $elegidos, true))>
                                <span class="min-w-0">
                                    <span class="block text-sm text-slate-200">{{ $contacto->nombre }} <span class="text-slate-400">· {{ $contacto->cargo }}</span>@unless ($contacto->activo) <span class="text-slate-500">(inactivo)</span>@endunless</span>
                                    <span class="block text-xs text-slate-500 break-all">{{ $contacto->email }}
                                        @foreach ($rolesContactos[$contacto->id] ?? [] as $rol) · {{ \App\Models\ContactoEmpresa::ROLES[$rol] }}@endforeach
                                    </span>
                                </span>
                            </label>
                        </li>
                    @endforeach
                </ul>
            @endif
            @error('destinatarios')<p class="campo-error" id="error-destinatarios">{{ $message }}</p>@enderror
            @error('destinatarios.*')<p class="campo-error">{{ $message }}</p>@enderror

            <div class="mt-4 pt-4 border-t border-slate-800">
                <input type="hidden" name="activo" value="0">
                <label for="activo" class="inline-flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="activo" id="activo" value="1" class="mt-0.5 w-4 h-4 accent-cyan-500"
                           @checked((bool) old('activo', $reporte->activo))>
                    <span>
                        <span class="block text-sm text-slate-200">Reporte activo</span>
                        <span class="block text-xs text-slate-500 mt-0.5">Requiere al menos un destinatario y la fecha del primer envío. Mientras esté pausado no se enviará.</span>
                    </span>
                </label>
            </div>
        </section>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <a href="{{ route('empresas.show', $empresa) }}#reportes-empresa" class="btn-sec admin-focus">Cancelar</a>
            <button type="submit" class="btn-pri admin-focus">{{ $editando ? 'Guardar cambios' : 'Registrar reporte' }}</button>
        </div>
    </form>

    @if ($editando)
        <section class="panel p-5 border-rose-500/20" aria-labelledby="eliminar-reporte-titulo">
            <h2 id="eliminar-reporte-titulo" class="text-sm font-semibold text-white">Eliminar reporte</h2>
            <div class="mt-2 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <p class="text-sm text-slate-400">Se borran la configuración y la lista de destinatarios. No afecta a los contactos.</p>
                <form method="POST" action="{{ route('empresas.reportes.destroy', [$empresa, $reporte]) }}"
                      onsubmit="return confirm('Se eliminará el reporte «{{ addslashes($reporte->nombre) }}». ¿Continuar?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-peligro admin-focus w-full sm:w-auto">Eliminar reporte</button>
                </form>
            </div>
        </section>
    @endif
</div>
@endsection
