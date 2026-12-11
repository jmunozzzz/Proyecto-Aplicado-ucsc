@extends('layouts.admin')

@section('title', 'Accesos que requieren atención')
@section('page_title', 'Gestión de accesos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Gestión de accesos', 'url' => route('accesos.index')],
        ['label' => 'Requiere atención'],
    ]" />
@endsection

@section('styles')
    @include('accesos._estilos')
@endsection

@use('App\Models\OperacionSysteme')
@use('App\Services\Accesos\ConsultaAccesos')

@section('content')
@php
    $fechaHora = fn ($valor) => $valor ? \Illuminate\Support\Carbon::parse($valor)->format('d/m/Y H:i') : '—';
@endphp
<div class="space-y-6">

    <div class="min-w-0">
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Gestión de accesos</h1>
        <p class="text-sm text-slate-400 mt-1">Accesos que no quedaron como se esperaba y operaciones con Systeme.io que necesitan revisión.</p>
    </div>

    @include('accesos._tabs')

    @if ($errors->has('operacion'))
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-100" role="alert">{{ $errors->first('operacion') }}</div>
    @endif

    @if ($totales['problemas'] === 0)
        <div class="panel text-center py-16 px-6" role="status">
            <span class="mx-auto mb-4 w-12 h-12 rounded-xl bg-slate-800 flex items-center justify-center text-emerald-300">
                <x-icon name="check-circle" class="w-6 h-6" />
            </span>
            <p class="font-semibold text-slate-200">Todo en orden</p>
            <p class="text-sm text-slate-400 mt-1">No hay operaciones fallidas ni atascadas, inconsistencias ni accesos sin persona vinculada.</p>
        </div>
    @endif

    {{-- ── Operaciones con Systeme.io ── --}}
    @if ($operaciones->isNotEmpty())
        <section class="space-y-3" aria-labelledby="titulo-operaciones" id="seccion-operaciones">
            <div>
                <h2 id="titulo-operaciones" class="text-base font-semibold text-white">Operaciones con Systeme.io <span class="text-slate-400 font-normal tabular-nums">({{ $operaciones->count() }})</span></h2>
                <p class="text-sm text-slate-400">Fallidas, o pendientes desde hace más de {{ ConsultaAccesos::MINUTOS_ATASCO }} minutos. Reintentar vuelve a enviar la misma operación.</p>
            </div>
            <div class="panel overflow-hidden">
                <div class="relative overflow-x-auto">
                    <table class="nm-table" aria-label="Operaciones de acceso con problemas">
                        <thead>
                            <tr>
                                <th scope="col">Operación</th>
                                <th scope="col">Persona</th>
                                <th scope="col" class="hidden lg:table-cell">Empresa</th>
                                <th scope="col">Estado</th>
                                <th scope="col" class="hidden md:table-cell">Intentos</th>
                                <th scope="col" class="text-right"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($operaciones as $op)
                                <tr data-operacion="{{ $op->id }}">
                                    <td class="min-w-[12rem]">
                                        <span class="block text-slate-200">{{ $op->tipoLabel() }}</span>
                                        <span class="text-xs text-slate-500 tabular-nums">#{{ $op->id }} · creada {{ $fechaHora($op->creada_en) }}</span>
                                        @if ($op->ultimo_error)
                                            <p class="error-op mt-1">{{ $op->ultimo_error }}</p>
                                        @endif
                                    </td>
                                    <td class="min-w-[10rem]">
                                        @if ($op->persona)
                                            <a href="{{ route('personas.show', $op->persona) }}" class="admin-focus rounded text-white hover:text-cyan-200">{{ $op->persona->nombre_completo }}</a>
                                            <p class="text-xs text-slate-400">{{ $op->persona->email }}</p>
                                        @else
                                            <span class="text-slate-500">—</span>
                                        @endif
                                    </td>
                                    <td class="hidden lg:table-cell">
                                        @if ($op->empresa)
                                            <a href="{{ route('empresas.show', $op->empresa) }}" class="admin-focus rounded hover:text-cyan-200">{{ $op->empresa->razon_social }}</a>
                                        @else
                                            <span class="text-slate-500">—</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap">
                                        <span class="badge badge-op-{{ $op->estado }}">{{ $op->estadoLabel() }}</span>
                                        @if ($op->estado !== OperacionSysteme::ESTADO_FALLIDA)
                                            <span class="block text-xs text-slate-500 mt-0.5">Próximo intento {{ $fechaHora($op->disponible_en) }}</span>
                                        @endif
                                    </td>
                                    <td class="hidden md:table-cell tabular-nums text-slate-300">{{ $op->intentos }} / {{ $op->max_intentos }}</td>
                                    <td class="text-right whitespace-nowrap">
                                        @if ($op->estado === OperacionSysteme::ESTADO_FALLIDA)
                                            <form method="POST" action="{{ route('accesos.operaciones.reintentar', $op) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="enlace-accion admin-focus inline-flex items-center gap-1">
                                                    <x-icon name="arrow-path" class="w-4 h-4" /> Reintentar
                                                </button>
                                            </form>
                                        @else
                                            <span class="text-xs text-slate-500">En cola</span>
                                        @endif
                                        @if (in_array($op->id, $cancelables, true))
                                            <form method="POST" action="{{ route('accesos.operaciones.cancelar', $op) }}" class="inline ml-3"
                                                  onsubmit="return confirm('¿Cancelar esta operación? No se enviará a Systeme.io.')">
                                                @csrf
                                                <button type="submit" class="enlace-accion admin-focus">Cancelar</button>
                                            </form>
                                        @elseif ($op->referencia_tipo === 'licencia' && $op->empresa)
                                            <a href="{{ route('empresas.show', $op->empresa) }}" class="enlace-accion admin-focus ml-3">Ver licencia</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif

    {{-- ── Inconsistencias licencia ↔ Systeme ── --}}
    @if ($inconsistentes->isNotEmpty())
        <section class="space-y-3" aria-labelledby="titulo-inconsistentes" id="seccion-inconsistentes">
            <div>
                <h2 id="titulo-inconsistentes" class="text-base font-semibold text-white">Licencias activas sin acceso en Systeme.io <span class="text-slate-400 font-normal tabular-nums">({{ $inconsistentes->count() }})</span></h2>
                <p class="text-sm text-slate-400">La licencia está activa, pero Systeme.io informa su matrícula como inactiva. Revisa la licencia en la ficha de la empresa.</p>
            </div>
            <div class="panel overflow-hidden">
                <div class="relative overflow-x-auto">
                    <table class="nm-table" aria-label="Accesos inconsistentes">
                        <thead>
                            <tr>
                                <th scope="col">Persona</th>
                                <th scope="col">Curso</th>
                                <th scope="col">Empresa</th>
                                <th scope="col" class="hidden md:table-cell">Sincronizado</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($inconsistentes as $fila)
                                <tr data-acceso="{{ $fila->tipo_fila }}-{{ $fila->fuente_id }}">
                                    <td class="min-w-[12rem]">
                                        <a href="{{ route('personas.show', $fila->persona_id) }}" class="admin-focus rounded font-semibold text-white hover:text-cyan-200">{{ trim($fila->nombres . ' ' . $fila->apellidos) }}</a>
                                        <p class="text-xs text-slate-400">{{ $fila->email }}</p>
                                    </td>
                                    <td>{{ $fila->programa_nombre ?? $fila->curso_systeme ?? '—' }}</td>
                                    <td>
                                        @if ($fila->empresa_id)
                                            <a href="{{ route('empresas.show', $fila->empresa_id) }}" class="admin-focus rounded hover:text-cyan-200">{{ $fila->empresa_nombre }}</a>
                                        @endif
                                    </td>
                                    <td class="hidden md:table-cell tabular-nums text-slate-400">{{ $fechaHora($fila->sincronizado_en) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif

    {{-- ── Activos en Systeme sin persona vinculada ── --}}
    @if ($sinVincular->isNotEmpty())
        <section class="space-y-3" aria-labelledby="titulo-sin-vincular" id="seccion-sin-vincular">
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-2">
                <div>
                    <h2 id="titulo-sin-vincular" class="text-base font-semibold text-white">Acceso activo sin persona vinculada <span class="text-slate-400 font-normal tabular-nums">({{ $sinVincular->count() }})</span></h2>
                    <p class="text-sm text-slate-400">Matrículas activas en Systeme.io que no se pudieron asociar a una persona del panel.</p>
                </div>
                @can('manage-inscripciones')
                    <a href="{{ route('inscripciones.index', ['vinculacion' => 'pendiente', 'acceso' => 'activo']) }}" class="btn-sec admin-focus shrink-0">Resolver en Inscripciones</a>
                @endcan
            </div>
            <div class="panel overflow-hidden">
                <div class="relative overflow-x-auto">
                    <table class="nm-table" aria-label="Accesos sin persona vinculada">
                        <thead>
                            <tr>
                                <th scope="col">Correo en Systeme</th>
                                <th scope="col">Curso</th>
                                <th scope="col" class="hidden md:table-cell">Sincronizado</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sinVincular as $ins)
                                <tr data-inscripcion-systeme="{{ $ins->id }}">
                                    <td class="min-w-[14rem]">
                                        <span class="block text-slate-200">{{ $ins->email_contacto }}</span>
                                        <span class="block text-xs text-slate-400 mt-0.5 max-w-md">{{ $ins->vinculacion_motivo ?? 'Pendiente de vincular' }}</span>
                                    </td>
                                    <td class="min-w-[9rem]">{{ $ins->curso_nombre_systeme ?? '—' }}</td>
                                    <td class="hidden md:table-cell tabular-nums text-slate-400">{{ $fechaHora($ins->sincronizado_en) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif
</div>
@endsection
