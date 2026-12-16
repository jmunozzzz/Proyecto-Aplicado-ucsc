@extends('layouts.admin')

@section('title', $cuenta->nombre . ' · Equipo')
@section('page_title', 'Equipo y permisos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Equipo y permisos', 'url' => route('equipo.index')],
        ['label' => $cuenta->nombre],
    ]" />
@endsection

@section('styles')
    @include('equipo._estilos')
@endsection

@section('content')
@php $estados = \App\Services\Equipo\GestionEquipo::ESTADOS; @endphp
<div class="max-w-3xl space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">{{ $cuenta->nombre }} @if ($esYo)<span class="text-base text-slate-500">(tú)</span>@endif</h1>
            <p class="text-sm text-slate-400 mt-1">{{ $cuenta->email }}</p>
        </div>
        <span class="badge badge-cuenta-{{ $cuenta->estado }} self-start" id="estado-cuenta">{{ $estados[$cuenta->estado] }}</span>
    </div>

    @if ($errors->any())
        <div class="panel p-4 text-sm text-rose-100" role="alert" id="errores-equipo">
            <ul class="space-y-1">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @include('equipo._enlace')

    <dl class="panel p-5 grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
        <div><dt class="text-slate-400">Rol</dt><dd class="text-white mt-0.5">{{ $cuenta->rol_label }}</dd></div>
        <div><dt class="text-slate-400">Último ingreso</dt><dd class="text-white mt-0.5 tabular-nums">{{ $cuenta->ultimo_ingreso?->local()->format('d/m/Y H:i') ?? 'Nunca' }}</dd></div>
        <div><dt class="text-slate-400">Actividad</dt><dd class="mt-0.5"><a href="{{ route('actividad.index', ['usuario' => $cuenta->id]) }}" class="text-nm-cyan hover:text-cyan-300 admin-focus rounded" id="ver-actividad">Ver su actividad</a></dd></div>
    </dl>

    @if ($esYo)
        <p class="panel p-4 text-sm text-slate-300">Esta es tu cuenta: otro administrador debe cambiar tu rol o desactivarla.</p>
    @else
        {{-- Rol --}}
        @if ($cuenta->estado !== 'desactivada')
            <form method="POST" action="{{ route('equipo.rol', $cuenta->id) }}" class="panel p-5 space-y-3" id="form-rol">
                @csrf @method('PATCH')
                <h2 class="font-semibold text-white">Cambiar el rol</h2>
                <div class="flex flex-col sm:flex-row gap-3">
                    <label for="rol" class="sr-only">Rol</label>
                    <select id="rol" name="rol" class="nm-input-dark sm:w-56">
                        @foreach ($roles as $valor => $label)
                            <option value="{{ $valor }}" @selected($cuenta->rol === $valor)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn-sec admin-focus">Guardar rol</button>
                </div>
                <a href="{{ route('equipo.permisos') }}" class="text-xs text-nm-cyan hover:text-cyan-300 admin-focus rounded">Ver qué puede hacer cada rol</a>
            </form>
        @endif

        {{-- Acciones según el estado --}}
        <div class="panel p-5 space-y-4">
            <h2 class="font-semibold text-white">Acceso</h2>

            @if ($cuenta->estado === 'invitada')
                <form method="POST" action="{{ route('equipo.reenviar', $cuenta->id) }}" class="flex flex-col sm:flex-row sm:items-center gap-3">
                    @csrf
                    <p class="text-sm text-slate-400 flex-1">Aún no ha creado su contraseña. Reenviar la invitación invalida el enlace anterior.</p>
                    <button type="submit" class="btn-sec admin-focus shrink-0" id="reenviar">Reenviar invitación</button>
                </form>
            @endif

            @if ($cuenta->estado === 'activa')
                <form method="POST" action="{{ route('equipo.restablecer', $cuenta->id) }}" class="flex flex-col sm:flex-row sm:items-center gap-3">
                    @csrf
                    <p class="text-sm text-slate-400 flex-1">Envía a su correo un enlace para elegir una contraseña nueva (vence en {{ \App\Services\Equipo\GestionEquipo::MINUTOS_RESTABLECER }} minutos). Tú no la conocerás.</p>
                    <button type="submit" class="btn-sec admin-focus shrink-0" id="restablecer">Enviar enlace de contraseña</button>
                </form>
            @endif

            @if ($cuenta->estado === 'desactivada')
                <form method="POST" action="{{ route('equipo.reactivar', $cuenta->id) }}" class="flex flex-col sm:flex-row sm:items-center gap-3">
                    @csrf
                    <p class="text-sm text-slate-400 flex-1">Vuelve a entrar con su contraseña. Si nunca aceptó la invitación, quedará pendiente y habrá que reenviarla.</p>
                    <button type="submit" class="btn-sec admin-focus shrink-0" id="reactivar">Reactivar cuenta</button>
                </form>
            @else
                <form method="POST" action="{{ route('equipo.desactivar', $cuenta->id) }}" class="flex flex-col sm:flex-row sm:items-center gap-3 border-t border-slate-800 pt-4"
                      onsubmit="return confirm('¿Desactivar la cuenta de {{ addslashes($cuenta->nombre) }}? No podrá entrar al panel.')">
                    @csrf
                    <p class="text-sm text-slate-400 flex-1">No podrá entrar al panel. No se borra nada: su historial se conserva y se puede reactivar.</p>
                    <button type="submit" class="btn-peligro admin-focus shrink-0" id="desactivar">Desactivar cuenta</button>
                </form>
            @endif
        </div>
    @endif
</div>
@endsection
