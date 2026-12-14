@extends('layouts.admin')

@section('title', 'Permisos por rol')
@section('page_title', 'Equipo y permisos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Equipo y permisos', 'url' => route('equipo.index')],
        ['label' => 'Permisos'],
    ]" />
@endsection

@section('styles')
    @include('equipo._estilos')
@endsection

@section('content')
<div class="space-y-6">
    <div class="min-w-0">
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Equipo y permisos</h1>
        <p class="text-sm text-slate-400 mt-1">Qué puede hacer cada rol en cada módulo. «Gestiona» incluye consultar y hacer cambios.</p>
    </div>

    @include('equipo._tabs')

    <div class="panel overflow-hidden">
        <div class="relative overflow-x-auto">
            <table class="nm-table" aria-label="Permisos por rol">
                <thead>
                    <tr>
                        <th scope="col">Módulo</th>
                        @foreach ($roles as $label)
                            <th scope="col">{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($matriz as $fila)
                        <tr>
                            <th scope="row" class="text-left font-normal text-white">{{ $fila['modulo'] }}</th>
                            @foreach (array_keys($roles) as $rol)
                                @php $permiso = $fila['roles'][$rol] ?? null; @endphp
                                <td class="text-sm whitespace-nowrap">
                                    @if ($permiso)
                                        <span class="badge {{ $permiso === 'Gestiona' ? 'badge-acc-activo' : 'badge-acc-pendiente' }}">{{ $permiso }}</span>
                                    @else
                                        <span class="text-slate-600">Sin acceso</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
