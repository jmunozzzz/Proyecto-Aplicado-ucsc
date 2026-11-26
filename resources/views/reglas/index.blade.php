@extends('layouts.admin')

@section('title', 'Reglas automáticas')
@section('page_title', 'Reglas automáticas')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Reglas automáticas'],
    ]" />
@endsection

@section('styles')
    @include('empresas._estilos')
@endsection

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Reglas automáticas</h1>
            <p class="text-sm text-slate-400 mt-1">Cuando Systeme.io agrega o quita una etiqueta a un contacto, el panel ejecuta la acción de la regla. Cada ejecución queda registrada.</p>
        </div>
        <a href="{{ route('reglas.create') }}" class="btn-pri admin-focus shrink-0" id="regla-nueva">
            <span aria-hidden="true" class="text-base leading-none">+</span> Nueva regla
        </a>
    </div>

    @if (blank(config('services.systeme.eventos_secret')))
        <div class="panel p-4 border-amber-500/30 text-sm text-amber-100" role="note">Falta SYSTEME_WEBHOOK_SECRET: sin él, Systeme.io no puede enviar los eventos de etiquetas.</div>
    @endif

    <div class="panel overflow-hidden">
        @if ($reglas->isEmpty())
            <div class="text-center py-16 px-6" role="status">
                <p class="font-semibold text-slate-200">Aún no hay reglas</p>
                <p class="text-sm text-slate-400 mt-1">Por ejemplo: cuando un contacto reciba la etiqueta «pago-liderazgo», habilitar su licencia en el cupo de su empresa.</p>
            </div>
        @else
            <div class="relative overflow-x-auto">
                <table class="nm-table" aria-label="Reglas automáticas">
                    <thead>
                        <tr>
                            <th scope="col">Regla</th>
                            <th scope="col">Cuando</th>
                            <th scope="col">Acción</th>
                            <th scope="col" class="hidden lg:table-cell">Ejecuciones</th>
                            <th scope="col">Estado</th>
                            <th scope="col" class="text-right"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($reglas as $r)
                            <tr data-regla="{{ $r->id }}">
                                <td class="min-w-[12rem]">
                                    <a href="{{ route('reglas.edit', $r) }}" class="font-semibold text-white hover:text-cyan-200">{{ $r->nombre }}</a>
                                    <p class="text-xs text-slate-400">v{{ $r->version }}@if ($r->empresa) · solo {{ $r->empresa->razon_social }}@endif</p>
                                </td>
                                <td class="text-sm min-w-[10rem]">
                                    <span class="block">{{ \Illuminate\Support\Str::ucfirst($r->condicionTexto()) }}</span>
                                    <span class="text-xs text-slate-400">{{ $r->evento === 'CONTACT_TAG_ADDED' ? 'se agrega' : 'se quita' }}</span>
                                </td>
                                <td class="text-sm">{{ $r->accionLabel() }}</td>
                                <td class="hidden lg:table-cell text-sm tabular-nums">{{ $r->ejecutadas }}@if ($r->con_error) · <span class="text-rose-300">{{ $r->con_error }} con error</span>@endif</td>
                                <td><span class="badge badge-{{ $r->activa ? 'activo' : 'inactivo' }}">{{ $r->activa ? 'Activa' : 'Inactiva' }}</span></td>
                                <td class="text-right whitespace-nowrap">
                                    <form method="POST" action="{{ route('reglas.alternar', $r) }}" class="inline">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="enlace-accion admin-focus">{{ $r->activa ? 'Desactivar' : 'Activar' }}</button>
                                    </form>
                                    <a href="{{ route('reglas.edit', $r) }}" class="enlace-accion admin-focus ml-3">Editar</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
