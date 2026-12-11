@extends('layouts.admin')

@section('title', 'Quitar acceso')
@section('page_title', 'Gestión de accesos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Gestión de accesos', 'url' => route('accesos.index')],
        ['label' => 'Quitar acceso'],
    ]" />
@endsection

@section('styles')
    @include('accesos._estilos')
@endsection

@section('content')
@php
    $persona = $inscripcion->persona;
    $programa = $inscripcion->programa;
@endphp
<div class="max-w-3xl space-y-6">

    <div>
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Quitar acceso a un curso</h1>
        <p class="text-sm text-slate-400 mt-1">Da de baja la matrícula en Systeme.io y quita las etiquetas de acceso del curso que elijas.</p>
    </div>

    <section class="panel p-5 grid sm:grid-cols-2 gap-4" aria-label="Acceso a quitar">
        <div>
            <p class="text-xs text-slate-500">Persona</p>
            <p class="font-semibold text-white">{{ $persona?->nombre_completo ?? 'Sin persona vinculada' }}</p>
            <p class="text-sm text-slate-400">{{ $persona?->email ?? $inscripcion->email_contacto }}</p>
        </div>
        <div>
            <p class="text-xs text-slate-500">Curso</p>
            <p class="font-semibold text-white">{{ $programa?->nombre ?? $inscripcion->curso_nombre_systeme }}</p>
            <p class="text-sm text-slate-400 tabular-nums">Matrícula #{{ $inscripcion->id_systeme_inscripcion }}</p>
        </div>
    </section>

    @if ($bloqueo)
        <div class="panel p-4 border-amber-500/30 text-sm text-amber-100" role="alert" id="bloqueo-retirar">{{ $bloqueo }}</div>
        <a href="{{ route('accesos.index') }}" class="btn-sec admin-focus">Volver</a>
    @else
        @if ($errors->any())
            <div class="panel p-4 border-rose-500/30 text-sm text-rose-100" role="alert">
                <ul class="space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('accesos.retirar.store', $inscripcion) }}" class="panel p-5 space-y-5" id="form-retirar">
            <fieldset>
                <legend class="block text-xs font-medium text-slate-300 mb-2">Etiquetas de acceso que se quitarán</legend>
                @if (empty($etiquetas))
                    <p class="text-sm text-slate-400" id="sin-etiquetas">
                        Este curso no tiene etiquetas de acceso configuradas: solo se dará de baja la matrícula.
                        @can('manage-programas')
                            <a href="{{ route('programas.show', $programa) }}" class="enlace-accion admin-focus">Configurarlas en el programa</a>
                        @endcan
                    </p>
                @else
                    <div class="space-y-2">
                        @foreach ($etiquetas as $etiqueta)
                            <label class="flex items-center gap-2 text-sm text-slate-200">
                                <input type="checkbox" name="etiquetas[]" value="{{ $etiqueta }}"
                                       @checked(in_array($etiqueta, old('etiquetas', $errors->any() ? [] : $etiquetas), true))>
                                <span class="tag">{{ $etiqueta }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="text-xs text-slate-500 mt-2">Quitar las etiquetas evita que una automatización de Systeme.io vuelva a dar el acceso.</p>
                @endif
            </fieldset>

            <div>
                <label for="motivo" class="block text-xs font-medium text-slate-300 mb-1.5">Motivo</label>
                <textarea id="motivo" name="motivo" rows="3" maxlength="1000" required class="nm-input-dark !h-auto py-2"
                          placeholder="Ej.: reembolso solicitado el 01/12, acceso dado por error…">{{ old('motivo') }}</textarea>
            </div>

            <label class="flex items-start gap-3 text-sm text-amber-100 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3">
                <input type="checkbox" name="confirmar" value="1" class="mt-0.5" required>
                <span>Entiendo que esto da de baja la matrícula en la <strong>cuenta real</strong> de Systeme.io y la persona perderá el acceso al curso.</span>
            </label>

            <div class="flex justify-end gap-2 pt-2 border-t border-slate-800/80">
                <a href="{{ route('accesos.index') }}" class="btn-sec admin-focus">Volver</a>
                <button type="submit" class="btn-peligro admin-focus">Quitar acceso</button>
            </div>
            @csrf
        </form>
    @endif
</div>
@endsection
