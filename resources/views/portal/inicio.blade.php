@extends('layouts.portal')

@section('title', 'Resumen')

@section('content')
@php
    $pct = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', '.') . ' %';
    $tarjetas = [
        ['clave' => 'colaboradores', 'label' => 'Colaboradores con licencia', 'valor' => $kpis['colaboradores']],
        ['clave' => 'cupos', 'label' => 'Cupos contratados', 'valor' => $kpis['contratados'], 'detalle' => $kpis['en_uso'] . ' en uso · ' . $kpis['disponibles'] . ' disponibles'],
        ['clave' => 'avance', 'label' => 'Avance promedio del equipo', 'valor' => $pct($kpis['avance']), 'detalle' => 'Módulos completados, licencias activas'],
        ['clave' => 'completaron', 'label' => 'Completaron el programa', 'valor' => $kpis['completaron'], 'detalle' => '100 % de los módulos o aprobados'],
    ];
    $nota = fn ($v) => $v === null ? '—' : \App\Services\Cuestionarios\EscalaNota::formato((float) $v);
    $hayEvaluaciones = $evaluacionesPorModulo->isNotEmpty();
    if ($hayEvaluaciones) {
        $tarjetas[] = ['clave' => 'nota', 'label' => 'Nota promedio del equipo', 'valor' => $nota($kpis['nota_promedio']),
            'detalle' => $kpis['nota_promedio'] === null ? 'Se muestra con 3 o más colaboradores evaluados' : 'Evaluaciones por módulo, escala 1,0 a 7,0'];
        $tarjetas[] = ['clave' => 'aprobacion', 'label' => 'Evaluaciones aprobadas', 'valor' => $pct($kpis['aprobacion']),
            'detalle' => $kpis['evaluaciones'] . ' ' . ($kpis['evaluaciones'] === 1 ? 'evaluación rendida' : 'evaluaciones rendidas')];
    }
@endphp
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Resumen</h1>
        <p class="text-sm text-slate-400 mt-1">Formación de los colaboradores de {{ $contexto->empresa->nombreVisible() }} con NeuroManagement.</p>
    </div>

    <div class="grid grid-cols-2 {{ $hayEvaluaciones ? 'lg:grid-cols-3' : 'lg:grid-cols-4' }} gap-3 sm:gap-4">
        @foreach ($tarjetas as $t)
            <div class="stat-card" data-kpi="{{ $t['clave'] }}">
                <p class="text-sm text-slate-400 leading-snug">{{ $t['label'] }}</p>
                <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums leading-none">{{ $t['valor'] }}</p>
                @isset($t['detalle'])<p class="mt-1.5 text-xs text-slate-500">{{ $t['detalle'] }}</p>@endisset
            </div>
        @endforeach
    </div>

    <section class="panel p-5" aria-labelledby="programas-titulo">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="programas-titulo" class="text-sm font-semibold text-white">Avance por programa</h2>
            <a href="{{ route('portal.colaboradores') }}" class="enlace-accion admin-focus">Ver colaboradores</a>
        </div>
        @if ($porPrograma->isEmpty())
            <p class="mt-3 text-sm text-slate-400">Aún no hay colaboradores con licencia activa.</p>
        @else
            <ul class="mt-4 space-y-4">
                @foreach ($porPrograma as $programa => $p)
                    <li data-programa="{{ $programa }}">
                        <div class="flex flex-wrap items-baseline justify-between gap-2 text-sm">
                            <span class="font-medium text-white">{{ $programa }}</span>
                            <span class="text-slate-400 tabular-nums">{{ $p['colaboradores'] }} {{ $p['colaboradores'] === 1 ? 'colaborador' : 'colaboradores' }} · {{ $p['completaron'] }} completaron · <span class="text-slate-200">{{ $pct($p['avance']) }}</span></span>
                        </div>
                        <div class="mt-2 h-2 rounded-full bg-slate-800 overflow-hidden" role="meter" aria-label="Avance promedio en {{ $programa }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $p['avance'] }}">
                            <div class="h-full rounded-full bg-cyan-500" style="width: {{ min(100, $p['avance']) }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($hayEvaluaciones)
        <section class="panel" aria-labelledby="evaluaciones-titulo">
            <div class="px-5 pt-5">
                <h2 id="evaluaciones-titulo" class="text-sm font-semibold text-white">Evaluaciones por módulo</h2>
                <p class="mt-1 text-xs text-slate-400">
                    Cada colaborador responde una evaluación al terminar el módulo (un intento, nota de 1,0 a 7,0; aprueba con 4,0).
                    De cada colaborador se informa solo si aprobó; las notas se muestran como promedio, con 3 o más evaluaciones. Considera las licencias activas.
                </p>
            </div>
            @foreach ($evaluacionesPorModulo as $programa => $modulos)
                <div class="mt-4" data-evaluaciones-programa="{{ $programa }}">
                    <h3 class="px-5 text-xs font-semibold uppercase tracking-wide text-slate-400">{{ $programa }}</h3>
                    <div class="relative overflow-x-auto mt-2">
                        <table class="nm-table" aria-label="Evaluaciones de {{ $programa }}">
                            <thead>
                                <tr>
                                    <th scope="col">Módulo</th>
                                    <th scope="col">Rendidas</th>
                                    <th scope="col">Nota promedio</th>
                                    <th scope="col">Aprobación</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($modulos as $m)
                                    <tr data-modulo="{{ $m['orden'] }}">
                                        <td><span class="text-slate-400 mr-1">M{{ $m['orden'] }}</span> {{ $m['titulo'] }}</td>
                                        <td class="tabular-nums">{{ $m['rendidas'] }}</td>
                                        <td class="tabular-nums {{ $m['promedio'] === null ? 'text-slate-500' : ($m['promedio'] >= 4 ? 'text-emerald-300' : 'text-rose-300') }}">{{ $nota($m['promedio']) }}</td>
                                        <td class="min-w-[9rem]">
                                            @if ($m['aprobacion'] === null)
                                                <span class="text-slate-500">—</span>
                                            @else
                                                <span class="tabular-nums text-sm">{{ $pct($m['aprobacion']) }}</span>
                                                <div class="mt-1 h-1.5 w-24 rounded-full bg-slate-800 overflow-hidden" aria-hidden="true">
                                                    <div class="h-full rounded-full bg-emerald-400" style="width: {{ min(100, $m['aprobacion']) }}%"></div>
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
            <div class="pb-2"></div>
        </section>
    @endif
</div>
@endsection
