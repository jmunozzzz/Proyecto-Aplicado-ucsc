@extends('layouts.admin')

@section('title', 'Invitar al equipo')
@section('page_title', 'Equipo y permisos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Equipo y permisos', 'url' => route('equipo.index')],
        ['label' => 'Invitar'],
    ]" />
@endsection

@section('styles')
    @include('equipo._estilos')
@endsection

@section('content')
<div class="max-w-2xl space-y-6">
    <div>
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Invitar a alguien al equipo</h1>
        <p class="text-sm text-slate-400 mt-1">Le llegará un correo con un enlace para crear su contraseña. El enlace vence a las {{ \App\Services\Equipo\GestionEquipo::HORAS_INVITACION }} horas y sirve una sola vez.</p>
    </div>

    @if ($errors->any())
        <div class="panel p-4 text-sm text-rose-100" role="alert" id="errores-invitar">
            <ul class="space-y-1">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('equipo.store') }}" class="panel p-5 sm:p-6 space-y-5">
        @csrf
        <div>
            <label for="nombre" class="block text-sm font-medium text-slate-300 mb-1.5">Nombre</label>
            <input type="text" id="nombre" name="nombre" value="{{ old('nombre') }}" class="nm-input-dark" required maxlength="255" autocomplete="off">
        </div>
        <div>
            <label for="email" class="block text-sm font-medium text-slate-300 mb-1.5">Correo</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" class="nm-input-dark" required maxlength="255" autocomplete="off">
        </div>
        <fieldset>
            <legend class="block text-sm font-medium text-slate-300 mb-2">Rol</legend>
            <div class="space-y-2">
                <label class="flex items-start gap-3 text-sm text-slate-200">
                    <input type="radio" name="rol" value="facilitador" @checked(old('rol', 'facilitador') === 'facilitador') class="mt-1">
                    <span><span class="font-medium">Facilitador</span><span class="block text-xs text-slate-400">Consulta el catálogo de programas y cursos. No ve datos personales ni puede cambiar nada.</span></span>
                </label>
                <label class="flex items-start gap-3 text-sm text-slate-200">
                    <input type="radio" name="rol" value="administrador_nm" @checked(old('rol') === 'administrador_nm') class="mt-1">
                    <span><span class="font-medium">Administrador</span><span class="block text-xs text-slate-400">Acceso completo al panel, incluidos los datos personales y este módulo.</span></span>
                </label>
            </div>
            <a href="{{ route('equipo.permisos') }}" class="inline-block mt-2 text-xs text-nm-cyan hover:text-cyan-300 admin-focus rounded">Ver qué puede hacer cada rol</a>
        </fieldset>
        <div class="flex gap-3">
            <button type="submit" class="btn-pri admin-focus">Enviar invitación</button>
            <a href="{{ route('equipo.index') }}" class="btn-sec admin-focus">Cancelar</a>
        </div>
    </form>
</div>
@endsection
