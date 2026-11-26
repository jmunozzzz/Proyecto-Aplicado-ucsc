{{-- ── Cupos y licencias (fase 3) ── --}}
@php
    $tz = 'America/Santiago';
    $errGeneral = $errors->getBag('licencias');
    $estadoSysteme = function ($op) {
        if ($op === null) return [null, ''];
        return match ([$op->tipo, $op->estado]) {
            ['matricular', 'completada']            => ['Matriculado en Systeme.io', 'text-emerald-300'],
            ['matricular', 'pendiente'], ['matricular', 'en_proceso'] => ['Matrícula en cola', 'text-amber-200'],
            ['matricular', 'fallida']               => ['Matrícula fallida: ' . $op->ultimo_error, 'text-rose-300'],
            ['matricular', 'cancelada']             => ['Matrícula cancelada', 'text-slate-400'],
            ['dar_de_baja_matricula', 'completada'] => ['Matrícula dada de baja', 'text-slate-400'],
            ['dar_de_baja_matricula', 'pendiente'], ['dar_de_baja_matricula', 'en_proceso'] => ['Baja en cola', 'text-amber-200'],
            ['dar_de_baja_matricula', 'fallida']    => ['Baja fallida: ' . $op->ultimo_error, 'text-rose-300'],
            default                                 => [$op->tipoLabel() . ': ' . mb_strtolower($op->estadoLabel()), 'text-slate-400'],
        };
    };
@endphp
<section class="panel p-5" aria-labelledby="cupos-titulo" id="cupos-empresa">
    <div>
        <h2 id="cupos-titulo" class="text-sm font-semibold text-white">Cupos y licencias</h2>
        <p class="text-xs text-slate-400 mt-0.5">Cada oportunidad ganada abre un cupo con sus participantes. Solo las licencias activas ocupan cupo.</p>
    </div>

    @if ($errGeneral->any())
        <p class="mt-3 rounded-lg border border-rose-500/30 px-3 py-2 text-sm text-rose-300" role="alert" id="error-licencias">{{ $errGeneral->first() }}</p>
    @endif

    @if ($cupos->isEmpty())
        <p class="mt-3 text-sm text-slate-400">Sin cupos. Se crean al marcar una oportunidad como «Ganada».</p>
    @else
        <div class="mt-4 space-y-4">
            @foreach ($cupos as $cupo)
                @php
                    $err = $errors->getBag('licencias_' . $cupo->id);
                    $activas = $cupo->activas();
                    $disponibles = $cupo->disponibles();
                    $pct = $cupo->total > 0 ? min(100, round($activas / $cupo->total * 100)) : 0;
                    $conLicencia = $cupo->licencias->pluck('persona_id')->all();
                    $candidatos = $elegibles->reject(fn ($p) => in_array($p->id, $conLicencia, true));
                    $cohortes = $cohortesPorPrograma[$cupo->programa_id] ?? collect();
                @endphp
                <article class="rounded-lg border border-slate-800 p-4" data-cupo="{{ $cupo->id }}" aria-labelledby="cupo-{{ $cupo->id }}-titulo">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 id="cupo-{{ $cupo->id }}-titulo" class="text-sm font-medium text-white">{{ $cupo->programa?->nombre ?? 'Programa no disponible' }}</h3>
                            <p class="text-xs text-slate-400 mt-0.5 tabular-nums">
                                Desde {{ $cupo->vigencia_desde->format('d/m/Y') }}{{ $cupo->vigencia_hasta ? ' hasta ' . $cupo->vigencia_hasta->format('d/m/Y') : '' }}
                                ·
                                @if ($cupo->cohorte)
                                    @can('view', $cupo->cohorte)
                                        <a href="{{ route('cohortes.show', $cupo->cohorte) }}" class="admin-focus rounded text-cyan-300 hover:text-cyan-200">Cohorte «{{ $cupo->cohorte->nombre }}»</a>
                                    @else
                                        Cohorte «{{ $cupo->cohorte->nombre }}»
                                    @endcan
                                @else
                                    Sin cohorte asignada
                                @endif
                            </p>
                            @if ($cupo->motivo_estado)
                                <p class="text-xs text-slate-400 mt-1">Motivo: {{ $cupo->motivo_estado }}</p>
                            @endif
                        </div>
                        <span class="badge badge-{{ $cupo->estado === 'vigente' ? 'activo' : 'inactivo' }}" data-estado-cupo="{{ $cupo->estado }}">
                            {{ $cupo->vencido() && $cupo->estado === 'vigente' ? 'Vencido' : $cupo->estadoLabel() }}
                        </span>
                    </div>

                    {{-- Uso del cupo --}}
                    <dl class="mt-3 grid grid-cols-3 gap-3">
                        <div class="dato"><dt>Contratados</dt><dd class="tabular-nums text-base font-semibold" data-total>{{ $cupo->total }}</dd></div>
                        <div class="dato"><dt>En uso</dt><dd class="tabular-nums text-base font-semibold" data-activas>{{ $activas }}</dd></div>
                        <div class="dato"><dt>Disponibles</dt><dd class="tabular-nums text-base font-semibold {{ $disponibles === 0 ? 'text-amber-200' : '' }}" data-disponibles>{{ $disponibles }}</dd></div>
                    </dl>
                    <div class="mt-2 h-1.5 rounded-full bg-slate-800 overflow-hidden" role="meter" aria-label="Licencias en uso" aria-valuemin="0" aria-valuemax="{{ $cupo->total }}" aria-valuenow="{{ $activas }}">
                        <div class="h-full rounded-full bg-cyan-500" style="width: {{ $pct }}%"></div>
                    </div>

                    @if ($err->any())
                        <ul class="mt-3 text-sm text-rose-300 space-y-0.5" role="alert">
                            @foreach ($err->all() as $mensaje)<li>{{ $mensaje }}</li>@endforeach
                        </ul>
                    @endif

                    {{-- Licencias --}}
                    @if ($cupo->licencias->isNotEmpty())
                        <ul class="mt-4 divide-y divide-slate-800" aria-label="Licencias">
                            @foreach ($cupo->licencias as $licencia)
                                @php [$textoSysteme, $claseSysteme] = $estadoSysteme($operacionesLicencia[$licencia->id] ?? null); @endphp
                                <li class="py-3" data-licencia="{{ $licencia->id }}">
                                    <div class="flex flex-col sm:flex-row sm:items-start gap-2 sm:gap-4">
                                        <div class="flex-1 min-w-0">
                                            <p class="text-sm font-medium text-white">{{ $licencia->persona?->nombre_completo }}</p>
                                            <p class="text-xs text-slate-400 break-all">{{ $licencia->persona?->email }}</p>
                                            @if ($textoSysteme)
                                                <p class="text-xs mt-1 {{ $claseSysteme }}" data-systeme-licencia>{{ $textoSysteme }}</p>
                                            @endif
                                            @if ($licencia->inscripcion)
                                                <p class="text-xs text-slate-400">Inscripción local: {{ $licencia->inscripcion->estado }}@if ($licencia->inscripcion->avance_pct !== null) · avance {{ number_format((float) $licencia->inscripcion->avance_pct, 0) }} %@endif</p>
                                            @endif
                                            @if ($licencia->estado !== 'activa' && $licencia->motivo)
                                                <p class="text-xs text-slate-400 mt-0.5">Motivo: {{ $licencia->motivo }}</p>
                                            @endif
                                        </div>
                                        <span class="badge badge-{{ ['activa' => 'activo', 'suspendida' => 'negociacion', 'revocada' => 'perdida'][$licencia->estado] }} shrink-0" data-estado-licencia="{{ $licencia->estado }}">{{ $licencia->estadoLabel() }}</span>
                                    </div>

                                    <div class="mt-2 flex flex-wrap items-start gap-2">
                                        @if ($licencia->estado === 'suspendida')
                                            <form method="POST" action="{{ route('empresas.licencias.reactivar', [$empresa, $licencia]) }}">
                                                @csrf @method('PATCH')
                                                <button type="submit" class="btn-sec admin-focus !h-8 text-xs" @disabled(! $cupo->admiteLicencias() || $disponibles === 0)
                                                        title="{{ $disponibles === 0 ? 'No quedan cupos disponibles' : '' }}">Reactivar</button>
                                            </form>
                                        @endif
                                        @foreach (array_filter(['suspender' => $licencia->estado === 'activa', 'revocar' => $licencia->estado !== 'revocada']) as $accion => $_)
                                            <details class="group">
                                                <summary class="cursor-pointer list-none btn-sec admin-focus !h-8 text-xs {{ $accion === 'revocar' ? '!text-rose-300 !border-rose-500/40' : '' }}">{{ $accion === 'suspender' ? 'Suspender' : 'Revocar' }}</summary>
                                                <form method="POST" action="{{ route('empresas.licencias.' . $accion, [$empresa, $licencia]) }}" class="mt-2 flex flex-col sm:flex-row gap-2 sm:w-[28rem] max-w-full">
                                                    @csrf @method('PATCH')
                                                    <label for="motivo-{{ $accion }}-{{ $licencia->id }}" class="sr-only">Motivo</label>
                                                    <input type="text" name="motivo" id="motivo-{{ $accion }}-{{ $licencia->id }}" class="nm-input-dark" maxlength="1000" required
                                                           placeholder="{{ $accion === 'suspender' ? 'Motivo (p. ej. licencia médica)' : 'Motivo (p. ej. dejó la empresa)' }}">
                                                    <button type="submit" class="{{ $accion === 'revocar' ? 'btn-peligro' : 'btn-sec' }} admin-focus shrink-0"
                                                            @if ($accion === 'revocar') onclick="return confirm('La revocación es definitiva. ¿Continuar?')" @endif>
                                                        {{ $accion === 'suspender' ? 'Suspender' : 'Revocar definitivamente' }}
                                                    </button>
                                                </form>
                                            </details>
                                        @endforeach
                                        @if ($licencia->movimientos->isNotEmpty())
                                            <details class="group basis-full">
                                                <summary class="cursor-pointer list-none text-xs font-medium text-slate-400 hover:text-slate-200 admin-focus rounded">Historial ({{ $licencia->movimientos->count() }})</summary>
                                                <ol class="mt-2 space-y-1 text-xs text-slate-400">
                                                    @foreach ($licencia->movimientos as $m)
                                                        <li class="tabular-nums">
                                                            {{ $m->ocurrido_en->timezone($tz)->format('d/m/Y H:i') }} · <span class="text-slate-200">{{ $m->accionLabel() }}</span>
                                                            por {{ $m->responsable?->nombreVisible() ?? 'sistema' }}@if ($m->motivo) — {{ $m->motivo }}@endif
                                                        </li>
                                                    @endforeach
                                                </ol>
                                            </details>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    {{-- Habilitar licencias --}}
                    @if ($cupo->admiteLicencias())
                        <details class="mt-4 pt-4 border-t border-slate-800 group" @if ($err->has('persona_ids')) open @endif>
                            <summary class="cursor-pointer list-none inline-flex items-center gap-1.5 text-sm font-medium text-cyan-300 hover:text-cyan-200 admin-focus rounded">
                                <span aria-hidden="true" class="group-open:rotate-45 transition-transform">+</span> Habilitar licencias
                            </summary>
                            @if ($disponibles === 0)
                                <p class="mt-3 text-sm text-amber-200">No quedan cupos disponibles. Suspende o revoca una licencia, o amplía los participantes de la oportunidad.</p>
                            @elseif ($candidatos->isEmpty())
                                <p class="mt-3 text-sm text-slate-400">No hay colaboradores con vínculo vigente sin licencia en este cupo. Vincúlalos en «Personas vinculadas».</p>
                            @else
                                <form method="POST" action="{{ route('empresas.licencias.habilitar', [$empresa, $cupo]) }}" class="mt-3 space-y-3">
                                    @csrf
                                    <p class="text-xs text-slate-400">Elige hasta {{ $disponibles }}. Se matricularán en el curso de Systeme.io{{ $empresa->systeme_tag_id ? ' y recibirán la etiqueta «' . $empresa->systeme_tag_nombre . '»' : '' }}{{ $cupo->cohorte ? ' y se inscribirán en la cohorte' : '' }}.</p>
                                    <ul class="max-h-64 overflow-y-auto divide-y divide-slate-800 rounded-lg border border-slate-800">
                                        @foreach ($candidatos as $p)
                                            <li>
                                                <label class="flex items-center gap-3 px-3 py-2 cursor-pointer hover:bg-slate-800/40">
                                                    <input type="checkbox" name="persona_ids[]" value="{{ $p->id }}" class="w-4 h-4 accent-cyan-500" @checked(in_array($p->id, (array) old('persona_ids', [])))>
                                                    <span class="min-w-0"><span class="block text-sm text-slate-200">{{ $p->nombre_completo }}</span><span class="block text-xs text-slate-500 break-all">{{ $p->email }}</span></span>
                                                </label>
                                            </li>
                                        @endforeach
                                    </ul>
                                    <button type="submit" class="btn-pri admin-focus">Habilitar seleccionados</button>
                                </form>
                            @endif
                        </details>
                    @endif

                    {{-- Configuración del cupo --}}
                    @if ($cupo->estado !== 'cerrado')
                        <details class="mt-3 group" @if ($err->hasAny(['cohorte_id', 'vigencia_hasta', 'estado', 'motivo_estado'])) open @endif>
                            <summary class="cursor-pointer list-none text-xs font-medium text-slate-400 hover:text-slate-200 admin-focus rounded">Configurar cupo</summary>
                            <form method="POST" action="{{ route('empresas.cupos.configurar', [$empresa, $cupo]) }}" class="mt-3 grid sm:grid-cols-2 gap-3">
                                @csrf @method('PATCH')
                                <div>
                                    <label for="cohorte-{{ $cupo->id }}" class="block text-xs font-medium text-slate-400 mb-1.5">Cohorte</label>
                                    <select name="cohorte_id" id="cohorte-{{ $cupo->id }}" class="nm-input-dark">
                                        <option value="">Sin cohorte (solo Systeme.io)</option>
                                        @foreach ($cohortes as $c)
                                            <option value="{{ $c->id }}" @selected((int) old('cohorte_id', $cupo->cohorte_id) === $c->id)>{{ $c->nombre }} · {{ $c->fecha_inicio?->format('d/m/Y') }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label for="vigencia-{{ $cupo->id }}" class="block text-xs font-medium text-slate-400 mb-1.5">Vigente hasta</label>
                                    <input type="date" name="vigencia_hasta" id="vigencia-{{ $cupo->id }}" class="nm-input-dark" value="{{ old('vigencia_hasta', $cupo->vigencia_hasta?->format('Y-m-d')) }}">
                                </div>
                                <div>
                                    <label for="estado-cupo-{{ $cupo->id }}" class="block text-xs font-medium text-slate-400 mb-1.5">Estado</label>
                                    <select name="estado" id="estado-cupo-{{ $cupo->id }}" class="nm-input-dark">
                                        <option value="vigente" @selected(old('estado', $cupo->estado) === 'vigente')>Vigente</option>
                                        <option value="suspendido" @selected(old('estado', $cupo->estado) === 'suspendido')>Suspendido (no admite nuevas licencias)</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="motivo-cupo-{{ $cupo->id }}" class="block text-xs font-medium text-slate-400 mb-1.5">Motivo de la suspensión</label>
                                    <input type="text" name="motivo_estado" id="motivo-cupo-{{ $cupo->id }}" class="nm-input-dark" maxlength="1000" value="{{ old('motivo_estado', $cupo->motivo_estado) }}">
                                </div>
                                <div class="sm:col-span-2 flex justify-end"><button type="submit" class="btn-sec admin-focus">Guardar</button></div>
                            </form>
                        </details>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</section>
