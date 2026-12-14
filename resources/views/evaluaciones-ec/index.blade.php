@extends('layouts.admin')

@php
    $tz = 'America/Santiago';
    $fechaHora = fn ($f) => $f ? $f->timezone($tz)->format('d-m-Y H:i') : '—';
    $etiquetaValidacion = fn (string $v) => ['aprobado' => 'Aprobado', 'pendiente' => 'Pendiente de aprobación', 'sin validar' => 'Sin validar'][$v] ?? ucfirst($v);
@endphp

@section('title', 'Evaluaciones EC')
@section('page_title', 'Evaluaciones EC')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Evaluaciones EC', 'url' => route('evaluaciones-ec.panel')],
        ['label' => 'Datos y sincronización'],
    ]" />
@endsection

@section('styles')
    @include('empresas._estilos')
    @include('evaluaciones-ec._estilos')
@endsection

@section('content')
<div class="space-y-6">

    <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-4">
        <div class="max-w-3xl">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Evaluaciones de Evolución Consciente</h1>
            <p class="text-sm text-slate-400 mt-1">
                Copia de solo lectura de la planilla de Google (quizzes de módulo y Test de Liderazgo). La aprobación de los informes
                la hace Jorge en la planilla; aquí no se modifica nada. Se actualiza sola cada 15 minutos.
            </p>
        </div>
        @can('manage-programas')
            <form method="POST" action="{{ route('evaluaciones-ec.sincronizar') }}">
                @csrf
                <button type="submit" class="btn-pri admin-focus" @disabled(! $configurado)>
                    <x-icon name="arrow-path" class="w-4 h-4" /> Sincronizar ahora
                </button>
            </form>
        @endcan
    </div>

    @include('evaluaciones-ec._tabs')

    @if ($errors->any())
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-300 flex items-start gap-3" role="alert">
            <x-icon name="exclamation-triangle" class="w-5 h-5 shrink-0" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    @if (! $configurado)
        <div class="panel p-4 border-amber-500/30 text-sm text-amber-100 flex items-start gap-3">
            <x-icon name="exclamation-triangle" class="w-5 h-5 text-amber-300 shrink-0" />
            <span>Falta configurar la conexión: EC_APPS_SCRIPT_URL y EC_APPS_SCRIPT_TOKEN en el .env (ver docs/apps-script/app-nm-doget.gs).</span>
        </div>
    @endif

    @if ($ultimaOk && $ultimaOk->excluidos > 0)
        <div class="panel p-4 border-amber-500/30 text-sm text-amber-100 flex items-start gap-3" id="aviso-excluidos" role="status">
            <x-icon name="shield-check" class="w-5 h-5 text-amber-300 shrink-0" />
            <div>
                <p class="font-medium text-amber-50">
                    La planilla todavía tiene {{ $ultimaOk->excluidos }} {{ $ultimaOk->excluidos === 1 ? 'fila' : 'filas' }} de personas que pidieron la supresión de sus datos.
                </p>
                <p class="mt-1 text-amber-100/80">
                    App NM ya no las copia, pero siguen en Google. Hay que borrarlas en la planilla y borrar sus informes en Drive
                    (App NM no escribe allá){{ $ultimaOk->excluidos_ids ? ':' : '.' }}
                    @if ($ultimaOk->excluidos_ids)
                        <span class="font-mono text-amber-50">{{ implode(', ', $ultimaOk->excluidos_ids) }}</span>{{ $ultimaOk->excluidos > count($ultimaOk->excluidos_ids) ? '…' : '' }}.
                    @endif
                </p>
            </div>
        </div>
    @endif

    {{-- ── Estado de la sincronización ── --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="stat-card" data-kpi="ultima">
            <p class="text-sm text-slate-400">Última sincronización</p>
            <p class="mt-2 font-jakarta text-lg font-semibold text-white">{{ $fechaHora($ultima?->iniciada_en) }}</p>
            <p class="mt-1 text-xs {{ $ultima?->estado === 'error' ? 'text-rose-300' : 'text-slate-500' }}">
                {{ $ultima ? ($ultima->estado === 'ok' ? 'Correcta' : 'Con error') . ' · ' . ($ultima->origen === 'manual' ? 'manual' : 'automática') : 'Nunca' }}
            </p>
        </div>
        <div class="stat-card" data-kpi="quizzes">
            <p class="text-sm text-slate-400">Quizzes vigentes</p>
            <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums">{{ $quizzes->count() }}</p>
        </div>
        <div class="stat-card" data-kpi="liderazgo">
            <p class="text-sm text-slate-400">Tests de Liderazgo vigentes</p>
            <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums">{{ $liderazgo->count() }}</p>
        </div>
        <div class="stat-card" data-kpi="sin-vincular">
            <p class="text-sm text-slate-400">Sin vincular a una persona</p>
            <p class="mt-2 font-jakarta text-2xl font-semibold tabular-nums {{ $sinVincular->isEmpty() ? 'text-white' : 'text-amber-300' }}">{{ $sinVincular->count() }}</p>
        </div>
    </div>

    @if ($ultima?->estado === 'error')
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-200" id="error-sincronizacion">
            <p class="font-medium">La última sincronización falló:</p>
            <p class="mt-1 text-rose-300">{{ $ultima->error }}</p>
            @if ($ultimaOk)<p class="mt-1 text-xs text-slate-400">Se muestran los datos de la última sincronización correcta ({{ $fechaHora($ultimaOk->iniciada_en) }}).</p>@endif
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <section class="panel p-5" aria-labelledby="modulos-titulo">
            <h2 id="modulos-titulo" class="text-sm font-semibold text-white">Quizzes por módulo y medición</h2>
            @if ($porModulo->isEmpty())
                <p class="mt-3 text-sm text-slate-400">Todavía no hay quizzes activos en la planilla.</p>
            @else
                <dl class="mt-3 space-y-1.5 text-sm">
                    @foreach ($porModulo as $clave => $n)
                        <div class="flex justify-between gap-3"><dt class="text-slate-300">{{ $clave }}</dt><dd class="tabular-nums text-white">{{ $n }}</dd></div>
                    @endforeach
                </dl>
            @endif
        </section>
        <section class="panel p-5" aria-labelledby="validacion-q-titulo">
            <h2 id="validacion-q-titulo" class="text-sm font-semibold text-white">Informes de quizzes</h2>
            @if ($validacionQ->isEmpty())
                <p class="mt-3 text-sm text-slate-400">Sin informes todavía.</p>
            @else
                <dl class="mt-3 space-y-1.5 text-sm">
                    @foreach ($validacionQ as $clave => $n)
                        <div class="flex justify-between gap-3"><dt class="text-slate-300">{{ $etiquetaValidacion($clave) }}</dt><dd class="tabular-nums text-white">{{ $n }}</dd></div>
                    @endforeach
                </dl>
            @endif
        </section>
        <section class="panel p-5" aria-labelledby="validacion-l-titulo">
            <h2 id="validacion-l-titulo" class="text-sm font-semibold text-white">Informes del Test de Liderazgo</h2>
            @if ($validacionL->isEmpty())
                <p class="mt-3 text-sm text-slate-400">Sin informes todavía.</p>
            @else
                <dl class="mt-3 space-y-1.5 text-sm">
                    @foreach ($validacionL as $clave => $n)
                        <div class="flex justify-between gap-3"><dt class="text-slate-300">{{ $etiquetaValidacion($clave) }}</dt><dd class="tabular-nums text-white">{{ $n }}</dd></div>
                    @endforeach
                </dl>
            @endif
        </section>
    </div>

    {{-- ── Empresas de la planilla ── --}}
    <section class="panel" aria-labelledby="empresas-planilla-titulo" id="empresas-planilla">
        <div class="px-5 py-4 border-b border-slate-800">
            <h2 id="empresas-planilla-titulo" class="text-sm font-semibold text-white">Empresas de la planilla</h2>
            <p class="text-xs text-slate-400 mt-0.5">
                Asocia lo que escribieron en el campo «Empresa» del formulario con la empresa cliente. Así cada empresa ve en su portal
                los resultados de su gente, aunque el correo no esté registrado en Personas. Los colaboradores registrados (con licencia
                o vínculo laboral vigente) cuentan siempre en su empresa.
            </p>
        </div>
        @if ($empresasPlanilla === [])
            <p class="py-10 px-6 text-center text-sm text-slate-400">Todavía no hay resultados con empresa en la planilla.</p>
        @else
            <form method="POST" action="{{ route('evaluaciones-ec.empresas') }}">
                @csrf
                <div class="overflow-x-auto">
                    <table class="nm-table">
                        <thead><tr>
                            <th scope="col">Texto en la planilla</th>
                            <th scope="col" class="text-right">Quizzes</th>
                            <th scope="col" class="text-right">Test de Liderazgo</th>
                            <th scope="col">Empresa cliente</th>
                            <th scope="col"><span class="sr-only">Vista previa</span></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($empresasPlanilla as $i => $e)
                                <tr data-clave="{{ $e['clave'] }}">
                                    <td class="text-white">{{ $e['nombre'] }}</td>
                                    <td class="text-right tabular-nums">{{ $e['quizzes'] }}</td>
                                    <td class="text-right tabular-nums">{{ $e['liderazgo'] }}</td>
                                    <td>
                                        <label for="asociacion-{{ $i }}" class="sr-only">Empresa cliente para «{{ $e['nombre'] }}»</label>
                                        <select id="asociacion-{{ $i }}" name="asociaciones[{{ $e['clave'] }}]" class="nm-input-dark min-w-[14rem]">
                                            <option value="">Sin asociar</option>
                                            @foreach ($empresasApp as $app)
                                                <option value="{{ $app->id }}" @selected($e['empresa_id'] === $app->id)>{{ $app->nombreVisible() }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="whitespace-nowrap">
                                        @if ($e['empresa_id'])
                                            <a href="{{ route('evaluaciones-ec.vista-empresa', $e['empresa_id']) }}" class="enlace-accion text-sm">Ver como la empresa</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="px-5 py-4 border-t border-slate-800 flex justify-end">
                    <button type="submit" class="btn-pri admin-focus">Guardar asociaciones</button>
                </div>
            </form>
        @endif
    </section>

    {{-- ── Correos sin vincular ── --}}
    <section class="panel" aria-labelledby="sin-vincular-titulo">
        <div class="px-5 py-4 border-b border-slate-800">
            <h2 id="sin-vincular-titulo" class="text-sm font-semibold text-white">Correos que no calzan con ninguna persona</h2>
            <p class="text-xs text-slate-400 mt-0.5">
                Se vinculan cuando la persona existe en <a href="{{ route('personas.index') }}" class="enlace-accion">Personas</a> con ese mismo
                correo (y una sola vez); el vínculo se reintenta en cada sincronización. Mientras tanto, cuentan en el portal de la empresa
                asociada a su texto «Empresa» (sección anterior).
            </p>
        </div>
        @if ($sinVincular->isEmpty())
            <p class="py-10 px-6 text-center text-sm text-slate-400">Todos los resultados están vinculados a una persona.</p>
        @else
            <div class="overflow-x-auto">
                <table class="nm-table">
                    <thead><tr><th scope="col">Correo</th><th scope="col">Empresa (formulario)</th><th scope="col">Instrumento</th><th scope="col">ID</th><th scope="col">Fecha</th></tr></thead>
                    <tbody>
                        @foreach ($sinVincular as $f)
                            <tr>
                                <td class="text-white">{{ $f['correo'] ?: '(sin correo)' }}</td>
                                <td>{{ $f['empresa'] ?? '—' }}</td>
                                <td>{{ $f['instrumento'] }}</td>
                                <td class="text-xs text-slate-400">{{ $f['id'] }}</td>
                                <td class="text-xs text-slate-400 whitespace-nowrap">{{ $fechaHora($f['fecha']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    {{-- ── Historial ── --}}
    <section class="panel" aria-labelledby="historial-titulo">
        <div class="px-5 py-4 border-b border-slate-800">
            <h2 id="historial-titulo" class="text-sm font-semibold text-white">Últimas sincronizaciones</h2>
        </div>
        @if ($historial->isEmpty())
            <p class="py-10 px-6 text-center text-sm text-slate-400">Todavía no se ha sincronizado.</p>
        @else
            <div class="overflow-x-auto">
                <table class="nm-table">
                    <thead><tr><th scope="col">Fecha</th><th scope="col">Origen</th><th scope="col">Resultado</th><th scope="col">Quizzes</th><th scope="col">Liderazgo</th><th scope="col">Cambios</th></tr></thead>
                    <tbody>
                        @foreach ($historial as $s)
                            <tr>
                                <td class="whitespace-nowrap">{{ $fechaHora($s->iniciada_en) }}</td>
                                <td>{{ $s->origen === 'manual' ? 'Manual' : 'Automática' }}</td>
                                <td>
                                    <span class="badge {{ $s->estado === 'ok' ? 'badge-activo' : 'badge-perdida' }}">{{ $s->estado === 'ok' ? 'Correcta' : 'Error' }}</span>
                                    @if ($s->error)<p class="text-xs text-rose-300 mt-0.5 max-w-md">{{ $s->error }}</p>@endif
                                </td>
                                <td class="tabular-nums">{{ $s->estado === 'ok' ? $s->quizzes : '—' }}</td>
                                <td class="tabular-nums">{{ $s->estado === 'ok' ? $s->liderazgo : '—' }}</td>
                                <td class="text-xs text-slate-400">{{ $s->estado === 'ok' ? "{$s->nuevos} nuevos · {$s->actualizados} actualizados · {$s->retirados} retirados" : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
