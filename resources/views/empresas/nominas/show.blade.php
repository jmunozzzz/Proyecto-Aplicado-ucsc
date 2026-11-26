@extends('layouts.admin')

@section('title', 'Carga de nómina #' . $carga->id . ' · ' . $empresa->razon_social)
@section('page_title', 'Carga de nómina')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Empresas', 'url' => route('empresas.index')],
        ['label' => $empresa->razon_social, 'url' => route('empresas.show', $empresa)],
        ['label' => 'Nóminas', 'url' => route('empresas.nominas.index', $empresa)],
        ['label' => 'Carga #' . $carga->id],
    ]" />
@endsection

@section('styles')
    @include('empresas._estilos')
@endsection

@section('content')
@php
    $tz = 'America/Santiago';
    $previa = $carga->enVistaPrevia();
    $nuevas = $previa ? $carga->filas()->where('accion_persona', 'crear')->count() : null;
    $actualizar = $previa ? $carga->filas()->where('accion_persona', 'actualizar')->count() : null;
    $estadoOp = fn ($op) => match ($op?->estado) {
        'completada' => ['Matriculado', 'text-emerald-300'],
        'pendiente', 'en_proceso' => ['Matrícula en cola', 'text-amber-200'],
        'fallida' => ['Matrícula fallida', 'text-rose-300'],
        'cancelada' => ['Matrícula cancelada', 'text-slate-400'],
        default => [null, ''],
    };
@endphp
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs text-slate-400">Carga #{{ $carga->id }} · {{ $carga->creada_en->timezone($tz)->format('d/m/Y H:i') }} · {{ $carga->subidaPor?->nombreVisible() ?? '—' }}</p>
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight mt-1 break-all">{{ $carga->nombre_original }}</h1>
            <p class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-400">
                @include('empresas.nominas._estado')
                <span>{{ $carga->cupo ? 'Licencias de «' . $carga->cupo->programa?->nombre . '»' : 'Sin licencias (solo registra colaboradores)' }}</span>
                <span>Declaración v{{ $carga->declaracion_version }}</span>
            </p>
        </div>
        @if ($carga->tieneErrores())
            <a href="{{ route('empresas.nominas.errores', [$empresa, $carga]) }}" class="btn-sec admin-focus shrink-0" id="descargar-errores">
                <x-icon name="arrow-down-tray" class="w-4 h-4" /> Filas con error (CSV)
            </a>
        @endif
    </div>

    @foreach ((array) session('avisos_lectura', []) as $aviso)
        <div class="panel p-4 border-amber-500/30 text-sm text-amber-100" role="note">{{ $aviso }}</div>
    @endforeach
    @if ($carga->error_general)
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-300" role="alert" id="error-general">{{ $carga->error_general }}</div>
    @endif
    @error('confirmar')
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-300" role="alert" id="error-confirmar">{{ $message }}</div>
    @enderror

    {{-- ── Resumen ── --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
        <div class="stat-card"><p class="text-sm text-slate-400">Filas</p><p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums" data-resumen="total">{{ $carga->total_filas }}</p></div>
        <div class="stat-card"><p class="text-sm text-slate-400">Válidas</p><p class="mt-2 font-jakarta text-2xl font-semibold text-emerald-300 tabular-nums" data-resumen="validas">{{ $carga->filas_validas }}</p>
            @if ($previa)<p class="text-xs text-slate-400 mt-1">{{ $nuevas }} nuevas · {{ $actualizar }} a actualizar</p>@endif</div>
        <div class="stat-card"><p class="text-sm text-slate-400">Con error</p><p class="mt-2 font-jakarta text-2xl font-semibold {{ $carga->filas_con_error ? 'text-rose-300' : 'text-white' }} tabular-nums" data-resumen="errores">{{ $carga->filas_con_error }}</p>
            <p class="text-xs text-slate-400 mt-1">No se procesan</p></div>
        @if ($previa)
            <div class="stat-card" data-resumen="cupos">
                <p class="text-sm text-slate-400">Licencias</p>
                @if ($balance['disponibles'] === null)
                    <p class="mt-2 text-sm text-slate-300">No se emiten</p>
                @else
                    <p class="mt-2 font-jakarta text-2xl font-semibold tabular-nums {{ $balance['alcanza'] ? 'text-white' : 'text-rose-300' }}">{{ $balance['necesarias'] }} <span class="text-sm font-normal text-slate-400">de {{ $balance['disponibles'] }} disponibles</span></p>
                @endif
            </div>
        @else
            <div class="stat-card"><p class="text-sm text-slate-400">Procesadas</p><p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums" data-resumen="procesadas">{{ $carga->filas_procesadas }}</p>
                @if ($carga->filas_fallidas)<p class="text-xs text-rose-300 mt-1">{{ $carga->filas_fallidas }} fallaron al procesar</p>@endif</div>
        @endif
    </div>

    {{-- ── Paso 3: confirmar o descartar ── --}}
    @if ($previa)
        <section class="panel p-5" aria-labelledby="confirmar-titulo" id="confirmar">
            <h2 id="confirmar-titulo" class="text-sm font-semibold text-white">Confirmar la carga</h2>
            @if (! $balance['alcanza'])
                <p class="mt-2 text-sm text-rose-300" role="alert" id="cupos-insuficientes">
                    No alcanzan los cupos: se necesitan {{ $balance['necesarias'] }} licencias y quedan {{ $balance['disponibles'] }} (faltan {{ $balance['necesarias'] - $balance['disponibles'] }}).
                    Amplía los participantes de la oportunidad o quita filas del archivo y súbelo de nuevo.
                </p>
            @elseif ($carga->filas_validas === 0)
                <p class="mt-2 text-sm text-rose-300">No hay filas válidas. Descarga las filas con error, corrígelas y vuelve a subir el archivo.</p>
            @else
                @php
                    $n = $carga->filas_validas;
                    $resumen = ($n === 1 ? 'Se procesará la fila válida' : "Se procesarán las {$n} filas válidas")
                        . ': se crean o actualizan las personas y su vínculo laboral, se registra la base legal (encargo de la empresa)'
                        . ($carga->cupo ? ' y se ' . ($balance['necesarias'] === 1 ? 'habilita 1 licencia' : "habilitan {$balance['necesarias']} licencias") . ' con matrícula en Systeme.io' : '')
                        . '.';
                    $e = $carga->filas_con_error;
                    if ($e > 0) {
                        $resumen .= $e === 1 ? ' La fila con error se omite.' : " Las {$e} filas con error se omiten.";
                    }
                @endphp
                <p class="mt-2 text-sm text-slate-300">{{ $resumen }}</p>
            @endif
            <div class="mt-4 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                <form method="POST" action="{{ route('empresas.nominas.descartar', [$empresa, $carga]) }}">
                    @csrf
                    <button type="submit" class="btn-sec admin-focus w-full">Descartar</button>
                </form>
                <form method="POST" action="{{ route('empresas.nominas.confirmar', [$empresa, $carga]) }}">
                    @csrf
                    <button type="submit" class="btn-pri admin-focus w-full" id="boton-confirmar" @disabled(! $balance['alcanza'] || $carga->filas_validas === 0)>Confirmar y procesar</button>
                </form>
            </div>
        </section>
    @elseif (in_array($carga->estado, ['en_cola', 'procesando'], true))
        <div class="panel p-4 text-sm text-slate-300" role="status">La carga está {{ $carga->estado === 'en_cola' ? 'en la cola' : 'procesándose' }}. Recarga la página en unos momentos (requiere <code class="text-slate-200">php artisan queue:work</code>).</div>
    @endif

    {{-- ── Filas ── --}}
    <section class="panel overflow-hidden" aria-labelledby="filas-titulo">
        <div class="px-5 pt-5 flex flex-wrap items-center justify-between gap-3">
            <h2 id="filas-titulo" class="text-sm font-semibold text-white">Filas</h2>
            <nav class="flex flex-wrap gap-1" aria-label="Filtrar filas">
                @foreach (['todas' => 'Todas', 'validas' => 'Válidas', 'errores' => 'Con error'] + ($previa ? [] : ['fallidas' => 'Fallidas']) as $clave => $etiqueta)
                    <a href="{{ route('empresas.nominas.show', [$empresa, $carga, 'filtro' => $clave]) }}" class="pg-btn {{ $filtro === $clave ? 'active' : '' }}" @if ($filtro === $clave) aria-current="page" @endif>{{ $etiqueta }}</a>
                @endforeach
            </nav>
        </div>
        <div class="relative overflow-x-auto mt-3">
            <table class="nm-table" aria-label="Filas de la nómina">
                <thead>
                    <tr>
                        <th scope="col">Fila</th>
                        <th scope="col">Colaborador</th>
                        <th scope="col" class="hidden lg:table-cell">Cargo</th>
                        <th scope="col">Resultado</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($filas as $f)
                        @php [$textoOp, $claseOp] = $estadoOp($f->operacion); @endphp
                        <tr data-fila="{{ $f->numero_fila }}" data-validacion="{{ $f->estado_validacion }}">
                            <td class="tabular-nums text-slate-400 align-top">{{ $f->numero_fila }}</td>
                            <td class="min-w-[12rem] align-top">
                                <p class="text-white">{{ trim(($f->nombres ?? '') . ' ' . ($f->apellidos ?? '')) ?: '—' }}</p>
                                <p class="text-xs text-slate-400 break-words"><span class="break-all">{{ $f->email ?? '—' }}</span>@if ($f->rut) · <span class="whitespace-nowrap tabular-nums">{{ \App\Support\Rut::formatear($f->rut) }}</span>@endif</p>
                            </td>
                            <td class="hidden lg:table-cell align-top text-sm">{{ $f->cargo ?? '—' }}<span class="block text-xs text-slate-400">{{ $f->area }}{{ $f->nivel_jerarquico ? ' · ' . $f->nivel_jerarquico : '' }}</span></td>
                            <td class="align-top text-sm min-w-[14rem]">
                                @if (! $f->esValida())
                                    <ul class="text-rose-300 space-y-0.5">
                                        @foreach ((array) $f->errores as $e)
                                            <li>{{ $e['campo'] !== '' ? $e['campo'] . ': ' : '' }}{{ $e['mensaje'] }}</li>
                                        @endforeach
                                    </ul>
                                @elseif ($f->estado_proceso === 'fallida')
                                    <p class="text-rose-300">No se procesó: {{ $f->error_proceso }}</p>
                                @elseif ($f->estado_proceso === 'procesada')
                                    <p class="text-emerald-300">{{ $f->accion_persona === 'crear' ? 'Creada' : 'Actualizada' }}{{ $f->licencia_id ? ' · licencia habilitada' : '' }}</p>
                                    @if ($textoOp)<p class="text-xs {{ $claseOp }}">{{ $textoOp }}</p>@endif
                                @else
                                    <p class="text-slate-200">{{ $f->accion_persona === 'crear' ? 'Se creará' : 'Se actualizará' }}</p>
                                @endif
                                @foreach ((array) $f->avisos as $aviso)
                                    <p class="text-xs text-amber-200 mt-0.5">{{ $aviso }}</p>
                                @endforeach
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-slate-400 py-8">Sin filas para este filtro.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($filas->hasPages())
            <div class="px-5 py-4 border-t border-slate-800">{{ $filas->links() }}</div>
        @endif
    </section>
</div>
@endsection
