@extends('layouts.admin')

@php
    $tz = 'America/Santiago';
    $hayDatos = $resumen['personas_quiz'] + $resumen['personas_liderazgo'] > 0;
@endphp

@section('title', 'Panel ejecutivo · Evaluaciones EC')
@section('page_title', 'Evaluaciones EC')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Evaluaciones EC', 'url' => route('evaluaciones-ec.panel')],
        ['label' => 'Panel ejecutivo'],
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
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">
                Panel ejecutivo{{ $empresaNombre ? ' · ' . $empresaNombre : '' }}
            </h1>
            <p class="text-sm text-slate-400 mt-1">
                Evolución Consciente: quizzes de módulo, medición a 90 días y Test de Liderazgo. Solo se muestran agregados, y cada
                promedio o distribución necesita al menos {{ $minimo }} personas.
                Datos al {{ $ultimaOk ? $ultimaOk->iniciada_en->timezone($tz)->format('d/m/Y H:i') : '—' }}.
            </p>
        </div>
        <form method="GET" action="{{ route('evaluaciones-ec.panel') }}" class="flex items-end gap-2" id="filtro-empresa">
            <div>
                <label for="empresa" class="block text-xs text-slate-400 mb-1">Empresa</label>
                <select id="empresa" name="empresa" class="nm-input-dark min-w-[14rem]" onchange="this.form.submit()">
                    <option value="">Todas las empresas</option>
                    @foreach ($empresas as $clave => $nombre)
                        <option value="{{ $clave }}" @selected($empresa === $clave)>{{ $nombre }}</option>
                    @endforeach
                </select>
            </div>
            <noscript><button type="submit" class="btn-sec admin-focus">Ver</button></noscript>
        </form>
    </div>

    @include('evaluaciones-ec._tabs')

    @if (! $hayDatos)
        <div class="panel p-8 text-center" id="panel-vacio">
            <x-icon name="chart-bar" class="w-8 h-8 mx-auto text-slate-600" />
            <p class="mt-3 text-white font-medium">Todavía no hay resultados activos{{ $empresaNombre ? ' de ' . $empresaNombre : '' }}.</p>
            <p class="mt-1 text-sm text-slate-400 max-w-xl mx-auto">
                Cuando lleguen respuestas a la planilla (estado «Activa» y sin duplicado) y se sincronicen, aquí aparecerán la participación,
                el estado de los informes y los promedios por módulo y por dimensión.
            </p>
        </div>
    @else

    {{-- ── Resumen ── --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="stat-card" data-kpi="personas-quiz">
            <p class="text-sm text-slate-400">Personas con quiz</p>
            <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums">{{ $resumen['personas_quiz'] }}</p>
        </div>
        <div class="stat-card" data-kpi="personas-liderazgo">
            <p class="text-sm text-slate-400">Personas con Test de Liderazgo</p>
            <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums">{{ $resumen['personas_liderazgo'] }}</p>
        </div>
        <div class="stat-card" data-kpi="pendientes">
            <p class="text-sm text-slate-400">Informes por aprobar</p>
            <p class="mt-2 font-jakarta text-2xl font-semibold tabular-nums {{ $resumen['pendientes'] > 0 ? 'text-amber-300' : 'text-white' }}">{{ $resumen['pendientes'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Esperan la revisión de Jorge</p>
        </div>
        <div class="stat-card" data-kpi="entregados">
            <p class="text-sm text-slate-400">Informes entregados</p>
            <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums">{{ $resumen['entregados'] }}</p>
        </div>
    </div>

    <div class="grid xl:grid-cols-2 gap-4">
        {{-- ── Estado de los informes ── --}}
        <section class="panel p-5" aria-labelledby="flujo-titulo">
            <h2 id="flujo-titulo" class="text-sm font-semibold text-white">Estado de los informes</h2>
            <p class="ec-nota mt-1">Ningún informe sale sin la aprobación de Jorge en la planilla.</p>
            <div class="overflow-x-auto mt-3">
                <table class="nm-table ec-tabla" style="min-width: 0">
                    <thead><tr>
                        <th class="text-xs text-slate-400 font-medium">Instrumento</th>
                        <th class="num text-xs text-slate-400 font-medium">Por aprobar</th>
                        <th class="num text-xs text-slate-400 font-medium">Aprobados por entregar</th>
                        <th class="num text-xs text-slate-400 font-medium">Entregados</th>
                    </tr></thead>
                    <tbody>
                        @foreach (['quizzes' => 'Quizzes de módulo', 'liderazgo' => 'Test de Liderazgo'] as $clave => $nombre)
                            <tr data-flujo="{{ $clave }}">
                                <td class="text-slate-200">{{ $nombre }}</td>
                                <td class="num {{ $flujo[$clave]['pendientes'] > 0 ? 'text-amber-300' : 'text-slate-300' }}">{{ $flujo[$clave]['pendientes'] }}</td>
                                <td class="num text-slate-300">{{ $flujo[$clave]['por_entregar'] }}</td>
                                <td class="num text-slate-300">{{ $flujo[$clave]['entregados'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- ── Participación ── --}}
        <section class="panel p-5" aria-labelledby="participacion-titulo">
            <h2 id="participacion-titulo" class="text-sm font-semibold text-white">Participación por empresa</h2>
            <p class="ec-nota mt-1">Personas distintas que respondieron (la planilla no registra a quién se invitó).</p>
            <div class="overflow-x-auto mt-3">
                <table class="nm-table ec-tabla" style="min-width: 0">
                    <thead><tr>
                        <th class="text-xs text-slate-400 font-medium">Empresa</th>
                        <th class="num text-xs text-slate-400 font-medium">Personas con quiz</th>
                        <th class="num text-xs text-slate-400 font-medium">Quizzes</th>
                        <th class="num text-xs text-slate-400 font-medium">Test de Liderazgo</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($participacion as $fila)
                            <tr>
                                <td class="text-slate-200">{{ $fila['empresa'] }}</td>
                                <td class="num text-slate-300">{{ $fila['personas_quiz'] }}</td>
                                <td class="num text-slate-300">{{ $fila['respuestas_quiz'] }}</td>
                                <td class="num text-slate-300">{{ $fila['personas_liderazgo'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    @include('evaluaciones-ec._resultados')

    @endif
</div>
@endsection
