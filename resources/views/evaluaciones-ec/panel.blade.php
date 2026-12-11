@extends('layouts.admin')

@php
    $tz = 'America/Santiago';
    $num = fn ($v, int $d = 1) => number_format((float) $v, $d, ',', '.');
    $signo = fn ($v) => ($v > 0 ? '+' : ($v < 0 ? '−' : '±')) . number_format(abs((float) $v), 1, ',', '.');
    $personas = fn (int $n) => $n === 1 ? '1 persona' : $n . ' personas';
    $hayDatos = $resumen['personas_quiz'] + $resumen['personas_liderazgo'] > 0;
    $nivelesQuiz = \App\Services\EvaluacionesEc\PanelEjecutivoEc::NIVELES_QUIZ;
    $rangosLiderazgo = \App\Services\EvaluacionesEc\PanelEjecutivoEc::RANGOS_LIDERAZGO;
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
                Datos al {{ $ultimaOk ? $ultimaOk->iniciada_en->timezone($tz)->format('d-m-Y H:i') : '—' }}.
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

    {{-- ── Quizzes por módulo ── --}}
    <section class="space-y-3" aria-labelledby="modulos-titulo">
        <div>
            <h2 id="modulos-titulo" class="text-base font-semibold text-white font-jakarta">Quizzes por módulo</h2>
            <p class="ec-nota">Primera medición de cada persona. Puntaje de 0 a 100; cada dimensión vale 0, 10 o 20 puntos.</p>
        </div>

        @forelse ($modulos as $m)
            <article class="panel p-5" data-modulo="{{ $m['modulo'] }}">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h3 class="text-sm font-semibold text-white">{{ $m['modulo'] }}</h3>
                    <span class="text-xs text-slate-400">{{ $personas($m['n']) }}</span>
                </div>

                @if (! $m['suficiente'])
                    <div class="ec-insuficiente mt-3" data-insuficiente>
                        <x-icon name="lock" class="w-4 h-4 shrink-0 mt-0.5" />
                        <span>Hay {{ $personas($m['n']) }}; se necesitan al menos {{ $minimo }} para mostrar promedios (confidencialidad).</span>
                    </div>
                @else
                    <div class="grid lg:grid-cols-[16rem_minmax(0,1fr)] gap-6 mt-4">
                        <div class="space-y-4">
                            <div>
                                <p class="text-xs text-slate-400">Puntaje promedio</p>
                                <p class="font-jakarta text-3xl font-semibold text-white tabular-nums" data-promedio>{{ $num($m['promedio']) }}<span class="text-base text-slate-500"> / 100</span></p>
                            </div>
                            <div class="space-y-2">
                                <p class="text-xs text-slate-400">Personas por nivel</p>
                                @include('evaluaciones-ec._segmentos', ['tramos' => $m['niveles'], 'aria' => 'Personas por nivel en ' . $m['modulo']])
                                <div class="ec-leyenda flex-col !items-start">
                                    @foreach ($m['niveles'] as $i => $t)
                                        <span><i class="ec-t{{ $i + 1 }}"></i>{{ $t['nombre'] }} <span class="text-slate-500 tabular-nums">{{ $t['cantidad'] }}</span></span>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        <div>
                            <p class="text-xs text-slate-400 mb-2">Promedio por dimensión (0 a 20)</p>
                            @include('evaluaciones-ec._barras', [
                                'filas' => array_map(fn ($d) => ['etiqueta' => $d['nombre'], 'codigo' => null, 'valor' => $d['promedio'],
                                    'titulo' => $d['nombre'] . ': ' . ($d['promedio'] !== null ? $num($d['promedio']) . ' de 20' : 'sin datos suficientes') . ' · ' . $personas($d['n'])], $m['dimensiones']),
                                'max' => 20, 'ticks' => [0, 5, 10, 15, 20],
                            ])
                        </div>
                    </div>
                    <details class="ec-tabla mt-3">
                        <summary>Ver como tabla</summary>
                        <table class="nm-table">
                            <thead><tr><th class="text-xs text-slate-400 font-medium">Dimensión</th><th class="num text-xs text-slate-400 font-medium">Promedio (0–20)</th><th class="num text-xs text-slate-400 font-medium">Personas</th></tr></thead>
                            <tbody>
                                @foreach ($m['dimensiones'] as $d)
                                    <tr><td class="text-slate-200">{{ $d['nombre'] }}</td><td class="num text-slate-300">{{ $d['promedio'] !== null ? $num($d['promedio']) : '—' }}</td><td class="num text-slate-300">{{ $d['n'] }}</td></tr>
                                @endforeach
                                @foreach ($m['niveles'] as $t)
                                    <tr><td class="text-slate-400">Nivel: {{ $t['nombre'] }}</td><td class="num text-slate-300">{{ $num($t['porcentaje'], 0) }} %</td><td class="num text-slate-300">{{ $t['cantidad'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </details>
                @endif
            </article>
        @empty
            <div class="ec-insuficiente">Todavía no hay quizzes con puntaje.</div>
        @endforelse
    </section>

    {{-- ── Medición a 90 días ── --}}
    <section class="space-y-3" aria-labelledby="avance-titulo">
        <div>
            <h2 id="avance-titulo" class="text-base font-semibold text-white font-jakarta">Medición a 90 días</h2>
            <p class="ec-nota">Mismo quiz al inicio y al final. Solo cuentan las personas que ya rindieron ambas mediciones.</p>
        </div>

        @forelse ($avance as $a)
            <article class="panel p-5" data-avance="{{ $a['modulo'] }}">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h3 class="text-sm font-semibold text-white">{{ $a['modulo'] }}</h3>
                    <span class="text-xs text-slate-400" data-esperando>
                        {{ $personas($a['esperando']) }} {{ $a['esperando'] === 1 ? 'espera' : 'esperan' }} la evaluación final
                        @if ($a['esperando'] > 0) · {{ $a['listos'] }} ya {{ $a['listos'] === 1 ? 'cumplió' : 'cumplieron' }} {{ \App\Services\EvaluacionesEc\PanelEjecutivoEc::DIAS_FINAL }} días @endif
                    </span>
                </div>

                @if ($a['pares'] === 0)
                    <p class="ec-nota mt-3">Aún nadie ha rendido la evaluación final de este módulo.</p>
                @elseif (! $a['suficiente'])
                    <div class="ec-insuficiente mt-3" data-insuficiente>
                        <x-icon name="lock" class="w-4 h-4 shrink-0 mt-0.5" />
                        <span>Hay {{ $personas($a['pares']) }} con ambas mediciones; se necesitan al menos {{ $minimo }} para mostrar el cambio.</span>
                    </div>
                @else
                    <div class="grid lg:grid-cols-[16rem_minmax(0,1fr)] gap-6 mt-4">
                        <div>
                            <p class="text-xs text-slate-400">Puntaje promedio ({{ $personas($a['pares']) }})</p>
                            <p class="font-jakarta text-2xl font-semibold text-white tabular-nums mt-1" data-cambio>
                                {{ $num($a['inicial']) }} <span class="text-slate-500">→</span> {{ $num($a['final']) }}
                            </p>
                            <p class="text-sm tabular-nums {{ $a['cambio'] >= 0 ? 'text-slate-200' : 'text-slate-400' }}">{{ $signo($a['cambio']) }} puntos</p>
                        </div>
                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                                <p class="text-xs text-slate-400">Promedio por dimensión (0 a 20)</p>
                                <div class="ec-leyenda"><span><i class="punto ini"></i>Inicial</span><span><i class="punto fin"></i>Final</span></div>
                            </div>
                            <div class="ecb" role="list">
                                @foreach ($a['dimensiones'] as $d)
                                    @php
                                        $pi = $d['inicial'] / 20 * 100; $pf = $d['final'] / 20 * 100;
                                        $titulo = $d['nombre'] . ': ' . $num($d['inicial']) . ' → ' . $num($d['final']) . ' (' . $signo($d['cambio']) . ')';
                                    @endphp
                                    <div class="ecb-fila" role="listitem">
                                        <span class="ecb-etq" title="{{ $titulo }}">{{ $d['nombre'] }}</span>
                                        <div class="ecb-pista" title="{{ $titulo }}">
                                            @foreach ([0, 5, 10, 15, 20] as $t)<span class="ecb-grid" style="left: {{ $t * 5 }}%" aria-hidden="true"></span>@endforeach
                                            <span class="ecd-linea" style="left: {{ min($pi, $pf) }}%; width: {{ abs($pf - $pi) }}%" aria-hidden="true"></span>
                                            <span class="ecd-punto ini" style="left: {{ $pi }}%" aria-hidden="true"></span>
                                            <span class="ecd-punto fin" style="left: {{ $pf }}%" aria-hidden="true"></span>
                                            <span class="ecb-valor" style="left: 100%">{{ $signo($d['cambio']) }}</span>
                                        </div>
                                    </div>
                                @endforeach
                                <span aria-hidden="true"></span>
                                <div class="ecb-eje" aria-hidden="true">@foreach ([0, 5, 10, 15, 20] as $t)<span style="left: {{ $t * 5 }}%">{{ $t }}</span>@endforeach</div>
                            </div>
                        </div>
                    </div>
                    <details class="ec-tabla mt-3">
                        <summary>Ver como tabla</summary>
                        <table class="nm-table">
                            <thead><tr><th class="text-xs text-slate-400 font-medium">Dimensión</th><th class="num text-xs text-slate-400 font-medium">Inicial</th><th class="num text-xs text-slate-400 font-medium">Final</th><th class="num text-xs text-slate-400 font-medium">Cambio</th></tr></thead>
                            <tbody>
                                <tr><td class="text-slate-200">Puntaje total (0–100)</td><td class="num text-slate-300">{{ $num($a['inicial']) }}</td><td class="num text-slate-300">{{ $num($a['final']) }}</td><td class="num text-slate-300">{{ $signo($a['cambio']) }}</td></tr>
                                @foreach ($a['dimensiones'] as $d)
                                    <tr><td class="text-slate-200">{{ $d['nombre'] }}</td><td class="num text-slate-300">{{ $num($d['inicial']) }}</td><td class="num text-slate-300">{{ $num($d['final']) }}</td><td class="num text-slate-300">{{ $signo($d['cambio']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </details>
                @endif
            </article>
        @empty
            <div class="ec-insuficiente">Todavía no hay mediciones iniciales.</div>
        @endforelse
    </section>

    {{-- ── Test de Liderazgo ── --}}
    <section class="panel p-5 space-y-4" aria-labelledby="liderazgo-titulo" data-liderazgo>
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <div>
                <h2 id="liderazgo-titulo" class="text-base font-semibold text-white font-jakarta">Test de Liderazgo del equipo</h2>
                <p class="ec-nota">Promedio del grupo en cada dimensión (0 a 100). El test no tiene puntaje global, por diseño.</p>
            </div>
            <span class="text-xs text-slate-400">{{ $personas($liderazgo['n']) }}</span>
        </div>

        @if (! $liderazgo['suficiente'])
            <div class="ec-insuficiente" data-insuficiente>
                <x-icon name="lock" class="w-4 h-4 shrink-0 mt-0.5" />
                <span>
                    @if ($liderazgo['n'] === 0) Todavía no hay respuestas del Test de Liderazgo.
                    @else Hay {{ $personas($liderazgo['n']) }}; el consolidado del equipo necesita al menos {{ $minimo }} y nunca muestra resultados individuales.
                    @endif
                </span>
            </div>
        @else
            <div class="grid xl:grid-cols-2 gap-8">
                <div>
                    <p class="text-xs text-slate-400 mb-2">Promedio por dimensión</p>
                    @include('evaluaciones-ec._barras', [
                        'filas' => array_map(fn ($d) => ['etiqueta' => $d['nombre'], 'codigo' => $d['codigo'], 'valor' => $d['promedio'],
                            'titulo' => $d['codigo'] . ' ' . $d['nombre'] . ': ' . ($d['promedio'] !== null ? $num($d['promedio']) : 'sin datos suficientes')], $liderazgo['dimensiones']),
                        'max' => 100, 'ticks' => [0, 40, 60, 80, 100],
                    ])
                    <p class="ec-nota mt-2">Las líneas en 40, 60 y 80 marcan los rangos de lectura.</p>
                </div>
                <div>
                    <p class="text-xs text-slate-400 mb-2">Personas por rango de lectura</p>
                    <div class="ec-leyenda mb-3">
                        @foreach ($rangosLiderazgo as $i => $r)
                            <span><i class="ec-t{{ $i + 1 }}"></i>{{ $r['nombre'] }}</span>
                        @endforeach
                    </div>
                    <div class="ecb" role="list">
                        @foreach ($liderazgo['dimensiones'] as $d)
                            <div class="ecb-fila" role="listitem">
                                <span class="ecb-etq"><small>{{ $d['codigo'] }}</small>{{ $d['nombre'] }}</span>
                                <div class="ecb-pista flex items-center" style="margin-right: 0">
                                    @if ($d['distribucion'])
                                        @include('evaluaciones-ec._segmentos', ['tramos' => $d['distribucion'], 'aria' => $d['codigo'] . ' ' . $d['nombre']])
                                    @else
                                        <span class="text-xs text-slate-500">— (menos de {{ $minimo }})</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
            <details class="ec-tabla">
                <summary>Ver como tabla</summary>
                <div class="overflow-x-auto">
                    <table class="nm-table">
                        <thead><tr>
                            <th class="text-xs text-slate-400 font-medium">Dimensión</th>
                            <th class="num text-xs text-slate-400 font-medium">Promedio</th>
                            @foreach ($rangosLiderazgo as $r)<th class="num text-xs text-slate-400 font-medium">{{ $r['nombre'] }}</th>@endforeach
                        </tr></thead>
                        <tbody>
                            @foreach ($liderazgo['dimensiones'] as $d)
                                <tr>
                                    <td class="text-slate-200">{{ $d['codigo'] }} {{ $d['nombre'] }}</td>
                                    <td class="num text-slate-300">{{ $d['promedio'] !== null ? $num($d['promedio']) : '—' }}</td>
                                    @foreach ($d['distribucion'] ?: array_fill(0, 4, null) as $t)<td class="num text-slate-300">{{ $t['cantidad'] ?? '—' }}</td>@endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
    </section>

    @endif
</div>
@endsection
