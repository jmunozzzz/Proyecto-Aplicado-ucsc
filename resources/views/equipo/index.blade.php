@extends('layouts.admin')

@section('title', 'Equipo y permisos')
@section('page_title', 'Equipo y permisos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Equipo y permisos'],
    ]" />
@endsection

@section('styles')
    @include('equipo._estilos')
@endsection

@section('content')
@php $estados = \App\Services\Equipo\GestionEquipo::ESTADOS; $roles = \App\Services\Equipo\GestionEquipo::ROLES; @endphp
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Equipo y permisos</h1>
            <p class="text-sm text-slate-400 mt-1">Cuentas del equipo interno con acceso al panel. Las cuentas del Portal de RRHH se gestionan desde la ficha de su empresa.</p>
        </div>
        <a href="{{ route('equipo.create') }}" class="btn-pri admin-focus shrink-0" id="invitar-equipo">
            <x-icon name="user-plus" class="w-4 h-4" /> Invitar a alguien
        </a>
    </div>

    @include('equipo._tabs')

    <form method="GET" action="{{ route('equipo.index') }}" class="flex flex-col sm:flex-row gap-2.5" aria-label="Filtrar el equipo">
        <div class="sm:w-48">
            <label for="filtro-rol" class="sr-only">Rol</label>
            <select name="rol" id="filtro-rol" class="nm-input-dark" onchange="this.form.submit()">
                <option value="">Todos los roles</option>
                @foreach ($roles as $valor => $label)
                    <option value="{{ $valor }}" @selected(request('rol') === $valor)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="sm:w-56">
            <label for="filtro-estado" class="sr-only">Estado</label>
            <select name="estado" id="filtro-estado" class="nm-input-dark" onchange="this.form.submit()">
                <option value="">Todos los estados</option>
                @foreach ($estados as $valor => $label)
                    <option value="{{ $valor }}" @selected(request('estado') === $valor)>{{ $label }} ({{ $totales[$valor] ?? 0 }})</option>
                @endforeach
            </select>
        </div>
        <noscript><button type="submit" class="btn-sec">Filtrar</button></noscript>
    </form>

    <div class="panel overflow-hidden">
        @if ($cuentas->isEmpty())
            <div class="text-center py-16 px-6" role="status">
                <p class="font-semibold text-slate-200">Sin cuentas con esos filtros</p>
            </div>
        @else
            <div class="relative overflow-x-auto">
                <table class="nm-table" aria-label="Cuentas del equipo interno">
                    <thead>
                        <tr>
                            <th scope="col">Persona</th>
                            <th scope="col">Rol</th>
                            <th scope="col">Estado</th>
                            <th scope="col" class="hidden md:table-cell">Último ingreso</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($cuentas as $c)
                            <tr data-cuenta="{{ $c->id }}">
                                <td class="min-w-[14rem]">
                                    <a href="{{ route('equipo.show', $c->id) }}" class="admin-focus rounded text-white hover:text-cyan-200 font-medium">{{ $c->nombre }}</a>
                                    @if ($c->id === $yo)<span class="text-xs text-slate-500">(tú)</span>@endif
                                    <p class="text-xs text-slate-400">{{ $c->email }}</p>
                                </td>
                                <td class="whitespace-nowrap text-sm text-slate-300">{{ $c->rol_label }}</td>
                                <td class="whitespace-nowrap"><span class="badge badge-cuenta-{{ $c->estado }}">{{ $estados[$c->estado] }}</span></td>
                                <td class="hidden md:table-cell tabular-nums text-sm text-slate-400">{{ $c->ultimo_ingreso?->local()->format('d/m/Y H:i') ?? 'Nunca' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Cuentas del Portal de RRHH: solo consulta --}}
    <div class="panel overflow-hidden" id="cuentas-portal">
        <div class="px-5 py-4 border-b border-slate-800">
            <h2 class="font-semibold text-white">Cuentas del Portal de RRHH</h2>
            <p class="text-xs text-slate-400 mt-0.5">Solo consulta: se invitan y se retiran desde los contactos de cada empresa.</p>
        </div>
        @if ($portal->isEmpty())
            <p class="px-5 py-8 text-sm text-slate-400 text-center">Ninguna empresa tiene cuentas en el portal.</p>
        @else
            <div class="relative overflow-x-auto">
                <table class="nm-table" aria-label="Cuentas del Portal de RRHH">
                    <thead>
                        <tr><th scope="col">Persona</th><th scope="col">Empresa</th><th scope="col">Estado</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($portal as $p)
                            <tr>
                                <td class="min-w-[14rem]"><span class="text-white">{{ $p->nombre }}</span><p class="text-xs text-slate-400">{{ $p->email }}</p></td>
                                <td class="text-sm">
                                    @foreach ($p->empresas as $empresa)
                                        <a href="{{ route('empresas.show', $empresa) }}#contactos-empresa" class="admin-focus rounded text-nm-cyan hover:text-cyan-300 block">{{ $empresa->razon_social }}</a>
                                    @endforeach
                                </td>
                                <td class="whitespace-nowrap"><span class="badge badge-cuenta-{{ $p->estado }}">{{ $estados[$p->estado] }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
