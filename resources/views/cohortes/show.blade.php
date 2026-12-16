@extends('layouts.admin')

@section('title', 'Cohorte · ' . $cohorte->nombre)
@section('page_title', 'Cohorte')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Cohortes', 'url' => route('cohortes.index')],
        ['label' => $cohorte->nombre],
    ]" />
@endsection

@section('styles')
    @include('cohortes._estilos')
@endsection

@section('content')
@php
    $estadosInscripcion = ['inscrito' => 'Inscrito', 'activo' => 'Activo', 'aprobado' => 'Aprobado', 'reprobado' => 'Reprobado', 'retirado' => 'Retirado'];
    $vias = ['pago_individual' => 'Pago individual', 'nomina_empresa' => 'Nómina de la empresa', 'beca' => 'Beca'];
    $financiamientos = ['particular' => 'Particular', 'empresa' => 'Empresa', 'sence' => 'SENCE'];
    $pct = fn (?float $v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1, ',', '.'), '0'), ',') . ' %';
    $faltanSence = $cohorte->faltantesSence();
    $totalInscripciones = (int) $resumen->sum();
    $terminadas = ($resumen['aprobado'] ?? 0) + ($resumen['reprobado'] ?? 0);
    $ocupacionPct = $ocupacion['cupos'] ? min(100, round($ocupacion['ocupados'] / $ocupacion['cupos'] * 100)) : 0;
@endphp
<div class="space-y-6">

    {{-- ── Encabezado ── --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div class="flex items-start gap-4 min-w-0">
            <span class="w-12 h-12 rounded-xl bg-nm-cyan/10 border border-nm-cyan/20 flex items-center justify-center text-nm-cyan shrink-0" aria-hidden="true">
                <x-icon name="user-group" class="w-6 h-6" />
            </span>
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight break-words">{{ $cohorte->nombre }}</h1>
                <p class="text-sm text-slate-400 mt-1">
                    @if ($cohorte->codigo)<span class="tabular-nums">{{ $cohorte->codigo }}</span> · @endif
                    @if ($cohorte->programa && auth()->user()->can('view-programas'))
                        <a href="{{ route('programas.show', $cohorte->programa) }}" class="admin-focus rounded hover:text-white">{{ $cohorte->programa->nombre }}</a>
                    @else
                        {{ $cohorte->programa?->nombre ?? 'Programa no disponible' }}
                    @endif
                    ·
                    @if ($cohorte->empresa)
                        @can('manage-empresas')
                            <a href="{{ route('empresas.show', $cohorte->empresa) }}" class="admin-focus rounded hover:text-white">{{ $cohorte->empresa->razon_social }}</a>
                        @else
                            {{ $cohorte->empresa->razon_social }}
                        @endcan
                    @else
                        Cohorte abierta
                    @endif
                </p>
                <p class="mt-2"><span class="badge badge-{{ $cohorte->estado }}" id="estado-cohorte">{{ $cohorte->estadoLabel() }}</span></p>
            </div>
        </div>
        <div class="flex gap-2 shrink-0 self-start">
            @can('update', $cohorte)
                <a href="{{ route('cohortes.edit', $cohorte) }}" class="btn-sec admin-focus" id="cohorte-editar">Editar cohorte</a>
            @endcan
            @can('delete', $cohorte)
                <form method="POST" action="{{ route('cohortes.destroy', $cohorte) }}"
                      onsubmit="return confirm('¿Eliminar la cohorte «{{ addslashes($cohorte->nombre) }}»? Esta acción no se puede deshacer.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-peligro admin-focus" id="cohorte-eliminar" @disabled($dependencias !== [])
                            @if ($dependencias !== []) title="No se puede eliminar: tiene {{ implode(', ', $dependencias) }}" @endif>Eliminar</button>
                </form>
            @endcan
        </div>
    </div>

    @foreach (['eliminar', 'estado', 'confirmar_sin_sence'] as $clave)
        @if ($errors->has($clave))
            <div class="panel p-4 border-rose-500/30 text-sm text-rose-300" role="alert" id="error-{{ $clave }}">{{ $errors->first($clave) }}</div>
        @endif
    @endforeach

    @if (session('aviso'))
        <div class="panel p-4 border-amber-500/30 flex items-start gap-3 text-sm text-amber-100" role="alert" id="aviso-cohorte">
            <x-icon name="exclamation-triangle" class="w-5 h-5 text-amber-300 shrink-0" />
            <span>{{ session('aviso') }}</span>
        </div>
    @endif

    {{-- ── Alerta SENCE ── --}}
    @if ($cohorte->tieneAlertaSence())
        <section class="panel p-4 border-amber-500/30" aria-labelledby="alerta-sence-titulo" id="alerta-sence">
            <div class="flex items-start gap-3">
                <x-icon name="exclamation-triangle" class="w-5 h-5 text-amber-300 shrink-0 mt-0.5" />
                <div class="min-w-0">
                    <h2 id="alerta-sence-titulo" class="text-sm font-semibold text-amber-100">Pendiente para la franquicia SENCE</h2>
                    <p class="mt-1 text-sm text-slate-300">
                        {{ $cohorte->empresa->razon_social }} usa la franquicia SENCE y esta cohorte no tiene {{ implode(' ni ', $faltanSence) }}.
                        @if ($cohorte->estado === \App\Models\Cohorte::ESTADO_PLANIFICADA) Complétalo antes de iniciarla. @endif
                    </p>
                    <p class="mt-1.5 text-xs text-slate-400">Sin el código SENCE del curso y el folio de la acción, la empresa no puede descontar el costo de la capacitación.</p>
                </div>
            </div>
        </section>
    @endif

    {{-- ── Métricas ── --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
        <div class="stat-card" data-metrica="cupos">
            <p class="text-sm text-slate-400">Cupos totales</p>
            <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums leading-none">{{ $ocupacion['cupos'] ?? '—' }}</p>
        </div>
        <div class="stat-card" data-metrica="ocupados">
            <p class="text-sm text-slate-400">Ocupados</p>
            <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums leading-none">{{ $ocupacion['ocupados'] }}</p>
            @if ($ocupacion['cupos'])
                <div class="barra mt-3 {{ $ocupacion['ocupados'] >= $ocupacion['cupos'] ? 'llena' : '' }}" role="img" aria-label="{{ $ocupacionPct }} % de los cupos ocupados"><span style="width: {{ $ocupacionPct }}%"></span></div>
            @endif
            @if ($ocupacion['licencias_pendientes'] > 0)
                <p class="mt-2 text-xs text-slate-400">Incluye {{ $ocupacion['licencias_pendientes'] }} {{ $ocupacion['licencias_pendientes'] === 1 ? 'licencia activa' : 'licencias activas' }} aún sin inscripción.</p>
            @endif
        </div>
        <div class="stat-card" data-metrica="disponibles">
            <p class="text-sm text-slate-400">Disponibles</p>
            <p class="mt-2 font-jakarta text-2xl font-semibold tabular-nums leading-none {{ $ocupacion['disponibles'] === 0 ? 'text-amber-300' : 'text-emerald-300' }}">{{ $ocupacion['disponibles'] ?? '—' }}</p>
        </div>
        <div class="stat-card" data-metrica="avance">
            <p class="text-sm text-slate-400">Avance promedio</p>
            <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums leading-none">{{ $pct($avancePromedio) }}</p>
            @if ($avancePromedio !== null)
                <div class="barra mt-3" aria-hidden="true"><span style="width: {{ min(100, round($avancePromedio)) }}%"></span></div>
            @endif
        </div>
    </div>

    <div class="grid lg:grid-cols-3 gap-4 sm:gap-6 items-start">

        <div class="lg:col-span-1 space-y-4 sm:space-y-6">
            {{-- ── Estado (ciclo de vida) ── --}}
            @can('cambiarEstado', $cohorte)
                @if ($cohorte->transicionesPermitidas() !== [])
                    <section class="panel p-5" aria-labelledby="ciclo-titulo" id="ciclo-cohorte">
                        <h2 id="ciclo-titulo" class="text-sm font-semibold text-white">Estado</h2>
                        <p class="mt-1 text-xs text-slate-400">Actualmente <span class="text-slate-200">{{ mb_strtolower($cohorte->estadoLabel()) }}</span>. Cada cambio queda en la auditoría.</p>
                        <div class="mt-4 space-y-3">
                            @foreach ($cohorte->transicionesPermitidas() as $destino)
                                @php $pideConfirmacion = $destino === \App\Models\Cohorte::ESTADO_ACTIVA && $faltanSence !== []; @endphp
                                <form method="POST" action="{{ route('cohortes.estado', $cohorte) }}" data-transicion="{{ $destino }}"
                                      @if (in_array($destino, \App\Models\Cohorte::ESTADOS_CERRADOS, true))
                                          onsubmit="return confirm('¿{{ \App\Models\Cohorte::ACCIONES_ESTADO[$destino] }}? La cohorte dejará de recibir participantes y no se podrá asignar a cupos.')"
                                      @endif>
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="estado" value="{{ $destino }}">
                                    @if ($pideConfirmacion)
                                        <label class="mb-2 flex items-start gap-2.5 text-xs text-amber-100 cursor-pointer">
                                            <input type="checkbox" name="confirmar_sin_sence" value="1" class="mt-0.5 w-4 h-4 rounded border-slate-600 bg-slate-900 accent-amber-500">
                                            <span>Iniciar igualmente sin {{ implode(' ni ', $faltanSence) }}.</span>
                                        </label>
                                    @endif
                                    <button type="submit" class="{{ $destino === \App\Models\Cohorte::ESTADO_CANCELADA ? 'btn-peligro' : ($destino === \App\Models\Cohorte::ESTADO_ACTIVA ? 'btn-pri' : 'btn-sec') }} admin-focus w-full">
                                        {{ \App\Models\Cohorte::ACCIONES_ESTADO[$destino] }}
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    </section>
                @endif
            @endcan

            {{-- ── Datos de la cohorte ── --}}
            <section class="panel p-5" aria-labelledby="datos-titulo">
                <h2 id="datos-titulo" class="text-sm font-semibold text-white">Datos de la cohorte</h2>
                <dl class="mt-4 space-y-3">
                    <div class="dato"><dt>Fechas</dt><dd class="tabular-nums">{{ $cohorte->fecha_inicio?->format('d/m/Y') ?? '—' }} al {{ $cohorte->fecha_fin?->format('d/m/Y') ?? '—' }}</dd></div>
                    <div class="dato"><dt>Modalidad</dt><dd>{{ $cohorte->modalidadLabel() }}</dd></div>
                    <div class="dato"><dt>Sede o enlace</dt><dd>{{ $cohorte->sede_o_enlace ?? '—' }}</dd></div>
                    <div class="dato"><dt>Asistencia mínima</dt><dd class="tabular-nums">{{ $cohorte->asistencia_minima_pct !== null ? $pct((float) $cohorte->asistencia_minima_pct) : '—' }}</dd></div>
                    <div class="dato"><dt>Criterio de asistencia</dt><dd>{{ $cohorte->criterio_asistencia ?? '—' }}</dd></div>
                    <div class="dato"><dt>Contenidos a medida</dt><dd>{{ $cohorte->contenidos_a_medida ? 'Sí' : 'No' }}</dd></div>
                </dl>
            </section>

            {{-- ── Estado SENCE ── --}}
            <section class="panel p-5" aria-labelledby="sence-titulo" id="estado-sence">
                <h2 id="sence-titulo" class="text-sm font-semibold text-white">SENCE</h2>
                <p class="mt-3">
                    @if (! $cohorte->requiereSence())
                        <span class="text-sm text-slate-400" data-sence="no-aplica">{{ $cohorte->empresa ? 'La empresa no usa la franquicia SENCE.' : 'Cohorte abierta: la franquicia no aplica.' }}</span>
                    @elseif ($faltanSence === [])
                        <span class="sence-ok text-sm" data-sence="ok"><x-icon name="check-circle" class="w-4 h-4" /> Datos completos</span>
                    @else
                        <span class="sence-alerta text-sm" data-sence="alerta"><x-icon name="exclamation-triangle" class="w-4 h-4" /> Falta {{ implode(' y ', $faltanSence) }}</span>
                    @endif
                </p>
                <dl class="mt-3 space-y-3">
                    <div class="dato"><dt>Código SENCE del curso</dt><dd class="tabular-nums">{{ $cohorte->codigo_sence ?? '—' }}</dd></div>
                    <div class="dato"><dt>Folio de la acción</dt><dd class="tabular-nums">{{ $cohorte->folio_accion_sence ?? '—' }}</dd></div>
                    @if ($cohorte->programa?->codigo_sence && $cohorte->programa->codigo_sence !== $cohorte->codigo_sence)
                        <div class="dato"><dt>Código SENCE del programa</dt><dd class="tabular-nums">{{ $cohorte->programa->codigo_sence }}</dd></div>
                    @endif
                </dl>
            </section>
        </div>

        <div class="lg:col-span-2 space-y-4 sm:space-y-6">
            {{-- ── Avance general ── --}}
            <section class="panel p-5" aria-labelledby="avance-titulo" id="avance-general">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="avance-titulo" class="text-sm font-semibold text-white">Avance general</h2>
                    <p class="text-xs text-slate-400">{{ $totalInscripciones }} {{ $totalInscripciones === 1 ? 'inscripción' : 'inscripciones' }} en total</p>
                </div>
                <div class="mt-4 grid grid-cols-2 sm:grid-cols-5 gap-3">
                    @foreach ($estadosInscripcion as $clave => $etiqueta)
                        <div class="rounded-lg border border-slate-800 px-3 py-2.5" data-resumen="{{ $clave }}">
                            <p class="badge badge-{{ $clave }} !text-xs">{{ $etiqueta }}</p>
                            <p class="mt-1 text-lg font-semibold text-white tabular-nums">{{ $resumen[$clave] ?? 0 }}</p>
                        </div>
                    @endforeach
                </div>
                @if ($totalInscripciones > 0)
                    <p class="mt-3 text-xs text-slate-400">
                        Finalización {{ $pct($terminadas / $totalInscripciones * 100) }}
                        · Aprobación {{ $terminadas > 0 ? $pct(($resumen['aprobado'] ?? 0) / $terminadas * 100) : '—' }}
                        · Abandono {{ $pct(($resumen['retirado'] ?? 0) / $totalInscripciones * 100) }}
                    </p>
                @endif
            </section>

            {{-- ── Cupos de contrato vinculados ── --}}
            <section class="panel overflow-hidden" aria-labelledby="cupos-titulo" id="cupos-cohorte">
                <div class="px-5 pt-5">
                    <h2 id="cupos-titulo" class="text-sm font-semibold text-white">Cupos de contrato asociados</h2>
                    <p class="mt-1 text-xs text-slate-400">Oportunidades ganadas cuyos colaboradores con licencia se inscriben en esta cohorte. La cohorte se asigna desde la ficha de la empresa.</p>
                </div>
                @if ($cupos->isEmpty())
                    <p class="px-5 py-5 text-sm text-slate-400">Ningún cupo de contrato usa esta cohorte.</p>
                @else
                    <div class="relative overflow-x-auto mt-3">
                        <table class="nm-table" aria-label="Cupos de contrato asociados">
                            <thead>
                                <tr>
                                    <th scope="col">Empresa</th>
                                    <th scope="col">Vigencia</th>
                                    <th scope="col">Licencias activas</th>
                                    <th scope="col">Estado</th>
                                    <th scope="col" class="text-right"><span class="sr-only">Acción</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($cupos as $cupo)
                                    <tr data-cupo="{{ $cupo->id }}">
                                        <td>{{ $cupo->empresa?->razon_social ?? '—' }}<span class="block text-xs text-slate-500">Oportunidad #{{ $cupo->contrato_id }}</span></td>
                                        <td class="tabular-nums whitespace-nowrap">{{ $cupo->vigencia_desde?->format('d/m/Y') }}{{ $cupo->vigencia_hasta ? ' – ' . $cupo->vigencia_hasta->format('d/m/Y') : '' }}</td>
                                        <td class="tabular-nums">{{ $cupo->activas_count }} / {{ $cupo->total }}</td>
                                        <td><span class="badge badge-{{ $cupo->estado }}">{{ $cupo->estadoLabel() }}</span></td>
                                        <td class="text-right whitespace-nowrap">
                                            @can('manage-empresas')
                                                <a href="{{ route('empresas.show', $cupo->empresa_id) }}#cupos-empresa" class="enlace-accion admin-focus">Gestionar licencias</a>
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            {{-- ── Participantes ── --}}
            <section class="panel overflow-hidden" aria-labelledby="participantes-titulo" id="participantes">
                <div class="px-5 pt-5 flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 id="participantes-titulo" class="text-sm font-semibold text-white">Participantes inscritos</h2>
                        <p class="mt-1 text-xs text-slate-400">{{ $inscripciones->total() }} {{ $inscripciones->total() === 1 ? 'resultado' : 'resultados' }}{{ $estadoInscripcion !== '' ? ' con el estado elegido' : '' }}.</p>
                    </div>
                    <form method="GET" action="{{ route('cohortes.show', $cohorte) }}#participantes" class="w-48">
                        <label for="estado_inscripcion" class="sr-only">Estado de la inscripción</label>
                        <select name="estado_inscripcion" id="estado_inscripcion" class="nm-input-dark" onchange="this.form.submit()">
                            <option value="">Todos los estados</option>
                            @foreach ($estadosInscripcion as $clave => $etiqueta)
                                <option value="{{ $clave }}" @selected($estadoInscripcion === $clave)>{{ $etiqueta }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
                @if ($inscripciones->isEmpty())
                    <p class="px-5 py-5 text-sm text-slate-400">{{ $estadoInscripcion !== '' ? 'No hay participantes con ese estado.' : 'Aún no hay participantes inscritos.' }}</p>
                @else
                    <div class="relative overflow-x-auto mt-3">
                        <table class="nm-table" aria-label="Participantes inscritos">
                            <thead>
                                <tr>
                                    <th scope="col">Participante</th>
                                    <th scope="col">Estado</th>
                                    <th scope="col">Avance</th>
                                    <th scope="col" class="hidden md:table-cell">Nota</th>
                                    <th scope="col" class="hidden xl:table-cell">Vía</th>
                                    <th scope="col" class="hidden lg:table-cell">Inscripción</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($inscripciones as $ins)
                                    @php $avance = $ins->avance_pct !== null ? (float) $ins->avance_pct : null; @endphp
                                    <tr data-inscripcion="{{ $ins->id }}">
                                        <td class="min-w-[12rem]">
                                            @if (! $ins->persona || $ins->persona->anonimizada_en)
                                                <span class="text-slate-400">Persona anonimizada</span>
                                            @else
                                                @can('view-personas')
                                                    <a href="{{ route('personas.show', $ins->persona) }}" class="admin-focus rounded font-medium text-white hover:text-cyan-200">{{ $ins->persona->nombres }} {{ $ins->persona->apellidos }}</a>
                                                @else
                                                    <span class="font-medium text-white">{{ $ins->persona->nombres }} {{ $ins->persona->apellidos }}</span>
                                                @endcan
                                                <span class="block text-xs text-slate-400">{{ $ins->persona->email }}</span>
                                            @endif
                                        </td>
                                        <td><span class="badge badge-{{ $ins->estado }}">{{ $estadosInscripcion[$ins->estado] ?? $ins->estado }}</span></td>
                                        <td class="min-w-[7rem]">
                                            <span class="tabular-nums">{{ $pct($avance) }}</span>
                                            @if ($avance !== null)
                                                <div class="barra mt-1.5" aria-hidden="true"><span style="width: {{ min(100, round($avance)) }}%"></span></div>
                                            @endif
                                        </td>
                                        <td class="hidden md:table-cell tabular-nums">{{ $ins->nota_final !== null ? number_format((float) $ins->nota_final, 1, ',', '') : '—' }}</td>
                                        <td class="hidden xl:table-cell">{{ $vias[$ins->via] ?? $ins->via }}<span class="block text-xs text-slate-500">{{ $financiamientos[$ins->financiamiento] ?? $ins->financiamiento }}</span></td>
                                        <td class="hidden lg:table-cell tabular-nums whitespace-nowrap text-slate-400">{{ $ins->fecha?->local()->format('d/m/Y') ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($inscripciones->hasPages())
                        <nav class="flex items-center justify-between gap-3 px-5 py-4 border-t border-slate-800" aria-label="Paginación de participantes">
                            <p class="text-xs text-slate-400">{{ $inscripciones->firstItem() }}–{{ $inscripciones->lastItem() }} de {{ $inscripciones->total() }}</p>
                            <div class="flex items-center gap-1">
                                <a href="{{ $inscripciones->previousPageUrl() ?? '#' }}" aria-label="Página anterior" class="pg-btn {{ $inscripciones->onFirstPage() ? 'disabled' : '' }}"><x-icon name="chevron-left" class="w-4 h-4" /></a>
                                <a href="{{ $inscripciones->nextPageUrl() ?? '#' }}" aria-label="Página siguiente" class="pg-btn {{ ! $inscripciones->hasMorePages() ? 'disabled' : '' }}"><x-icon name="chevron-right" class="w-4 h-4" /></a>
                            </div>
                        </nav>
                    @endif
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
