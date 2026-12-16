@extends('layouts.portal')

@section('title', 'Colaboradores')

@section('content')
@php
    $tz = 'America/Santiago';
    $num = fn ($v, $sufijo = ' %') => $v === null ? '—' : number_format($v, $sufijo === '' ? 1 : 0, ',', '.') . $sufijo;
    $hayFiltro = collect($filtros)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
    $claseLicencia = ['activa' => 'activo', 'suspendida' => 'negociacion', 'revocada' => 'perdida', 'sin_licencia' => 'inactivo'];
@endphp
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Seguimiento de colaboradores</h1>
            <p class="text-sm text-slate-400 mt-1">{{ $filas->total() }} de {{ $total }} {{ $total === 1 ? 'registro' : 'registros' }}.</p>
        </div>
        <a href="{{ route('portal.colaboradores.exportar', array_filter($filtros, fn ($v) => $v !== null && $v !== '')) }}" class="btn-sec admin-focus shrink-0" id="exportar-colaboradores">
            Exportar CSV
        </a>
    </div>

    <form method="GET" action="{{ route('portal.colaboradores') }}" role="search" aria-label="Filtrar colaboradores" class="flex flex-col sm:flex-row sm:flex-wrap lg:flex-nowrap gap-2.5">
        <div class="sm:basis-full lg:basis-auto lg:flex-1">
            <label for="q" class="sr-only">Buscar por nombre o correo</label>
            <input type="search" name="q" id="q" value="{{ $filtros['q'] }}" placeholder="Buscar por nombre o correo…" class="nm-input-dark" autocomplete="off">
        </div>
        <div class="sm:flex-1 lg:flex-none lg:w-52">
            <label for="programa" class="sr-only">Programa</label>
            <select name="programa" id="programa" class="nm-input-dark" onchange="this.form.submit()">
                <option value="">Todos los programas</option>
                @foreach ($programas as $id => $nombre)
                    <option value="{{ $id }}" @selected($filtros['programa'] === (int) $id)>{{ $nombre }}</option>
                @endforeach
            </select>
        </div>
        <div class="sm:flex-1 lg:flex-none lg:w-44">
            <label for="licencia" class="sr-only">Licencia</label>
            <select name="licencia" id="licencia" class="nm-input-dark" onchange="this.form.submit()">
                <option value="">Toda licencia</option>
                @foreach (['activa' => 'Activa', 'suspendida' => 'Suspendida', 'revocada' => 'Revocada', 'sin_licencia' => 'Sin licencia'] as $k => $e)
                    <option value="{{ $k }}" @selected($filtros['licencia'] === $k)>{{ $e }}</option>
                @endforeach
            </select>
        </div>
        <div class="sm:flex-1 lg:flex-none lg:w-40">
            <label for="tramo" class="sr-only">Avance</label>
            <select name="tramo" id="tramo" class="nm-input-dark" onchange="this.form.submit()">
                <option value="">Todo avance</option>
                @foreach (\App\Services\Portal\SeguimientoColaboradores::TRAMOS as $k => $e)
                    <option value="{{ $k }}" @selected($filtros['tramo'] === $k)>{{ $e }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex gap-2 shrink-0">
            <button type="submit" class="btn-sec admin-focus flex-1 sm:flex-none">Buscar</button>
            @if ($hayFiltro)
                <a href="{{ route('portal.colaboradores') }}" class="btn-sec admin-focus">Limpiar</a>
            @endif
        </div>
    </form>

    <div class="panel overflow-hidden">
        @if ($filas->isEmpty())
            <p class="text-center text-sm text-slate-400 py-14 px-6" role="status">
                {{ $hayFiltro ? 'Sin colaboradores para los filtros seleccionados.' : 'Aún no hay colaboradores con licencias o inscripciones.' }}
            </p>
        @else
            <div class="relative overflow-x-auto">
                <table class="nm-table" aria-label="Colaboradores">
                    <thead>
                        <tr>
                            <th scope="col">Colaborador</th>
                            <th scope="col">Programa</th>
                            <th scope="col">Licencia</th>
                            <th scope="col">Avance</th>
                            <th scope="col" class="hidden md:table-cell">Última actividad</th>
                            <th scope="col" class="hidden lg:table-cell">Asistencia</th>
                            <th scope="col" class="hidden lg:table-cell">Resultado</th>
                            <th scope="col" class="hidden xl:table-cell">Certificado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($filas as $f)
                            <tr data-colaborador="{{ $f['persona_id'] }}">
                                <td class="min-w-[12rem]">
                                    <p class="font-medium text-white">{{ $f['nombres'] }} {{ $f['apellidos'] }}</p>
                                    <p class="text-xs text-slate-400 break-all">{{ $f['email'] }}</p>
                                    @if ($f['cargo'])<p class="text-xs text-slate-500">{{ $f['cargo'] }}{{ $f['area'] ? ' · ' . $f['area'] : '' }}</p>@endif
                                </td>
                                <td class="text-sm">{{ $f['programa'] ?? '—' }}@if ($f['cohorte'])<span class="block text-xs text-slate-400">{{ $f['cohorte'] }}</span>@endif</td>
                                <td>
                                    <span class="badge badge-{{ $claseLicencia[$f['licencia']] ?? 'inactivo' }}">{{ \App\Http\Controllers\PortalController::licenciaLabel($f['licencia']) }}</span>
                                    <span class="block text-xs text-slate-400 mt-0.5">{{ $f['acceso'] }}</span>
                                </td>
                                <td class="min-w-[8rem]">
                                    <span class="tabular-nums text-sm {{ $f['completado'] ? 'text-emerald-300' : 'text-slate-200' }}" data-avance>{{ $num($f['avance']) }}</span>
                                    <div class="mt-1 h-1.5 w-24 rounded-full bg-slate-800 overflow-hidden" aria-hidden="true">
                                        <div class="h-full rounded-full {{ $f['completado'] ? 'bg-emerald-400' : 'bg-cyan-500' }}" style="width: {{ min(100, $f['avance'] ?? 0) }}%"></div>
                                    </div>
                                </td>
                                <td class="hidden md:table-cell text-sm tabular-nums whitespace-nowrap text-slate-400">{{ $f['ultima']?->timezone($tz)->format('d/m/Y') ?? '—' }}</td>
                                <td class="hidden lg:table-cell text-sm tabular-nums">{{ $num($f['asistencia']) }}</td>
                                <td class="hidden lg:table-cell text-sm min-w-[9rem]" data-nota>
                                    @php $ev = $f['evaluacion']; @endphp
                                    <span class="font-medium {{ $f['aprobado'] === null ? 'text-slate-400' : ($f['aprobado'] ? 'text-emerald-300' : 'text-rose-300') }}">{{ $f['resultado'] }}</span>
                                    @if ($ev['total'] > 0)
                                        <details class="mt-1 text-xs">
                                            <summary class="cursor-pointer text-cyan-300 hover:text-cyan-200 admin-focus rounded">Por módulo</summary>
                                            <ul class="mt-1 space-y-0.5 text-slate-300">
                                                @foreach ($ev['modulos'] as $m)
                                                    <li class="flex justify-between gap-3 whitespace-nowrap">
                                                        <span class="truncate max-w-[10rem]" title="{{ $m['titulo'] }}">M{{ $m['orden'] }} {{ $m['titulo'] }}</span>
                                                        <span class="{{ $m['aprobado'] === null ? 'text-slate-500' : ($m['aprobado'] ? 'text-emerald-300' : 'text-rose-300') }}">{{ $m['resultado'] }}</span>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </details>
                                    @endif
                                </td>
                                <td class="hidden xl:table-cell text-sm">{{ $f['certificado'] ?? 'Pendiente' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($filas->hasPages())
                <x-admin.paginacion :paginador="$filas" nombre="colaboradores" />
            @endif
        @endif
    </div>
    <p class="text-xs text-slate-500">Avance: módulos completados del programa. Última actividad: el último módulo completado (la plataforma de cursos no informa los inicios de sesión).</p>
    <p class="text-xs text-slate-500">Resultado: si el colaborador aprobó el programa (promedio de 4,0 o más en las evaluaciones por módulo). Queda «en curso» mientras falten evaluaciones y se define cuando las rinde todas o termina su cohorte. Las notas individuales no se muestran; el promedio del equipo está en el Resumen.</p>
</div>
@endsection
