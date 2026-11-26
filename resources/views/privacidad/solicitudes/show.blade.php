@extends('layouts.admin')

@section('title', 'Solicitud de ' . mb_strtolower($solicitud->tipoLabel()))
@section('page_title', 'Solicitud de derechos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Privacidad y datos', 'url' => route('privacidad.solicitudes.index')],
        ['label' => 'Solicitud #' . $solicitud->id],
    ]" />
@endsection

@section('styles')
    @include('privacidad._estilos')
@endsection

@section('content')
@php
    $tz = 'America/Santiago';
    $abierta = $solicitud->estaAbierta();
    $anonimizada = $persona->estaAnonimizada();
    $errAnon = $errors->getBag('anonimizar');
    $palabra = config('privacidad.anonimizacion.palabra_confirmacion', 'ANONIMIZAR');
    $nombreUsuario = fn ($u) => $u?->nombreVisible() ?? '—';
@endphp
<div class="space-y-6">

    {{-- ── Encabezado ── --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs font-medium text-slate-400">Solicitud #{{ $solicitud->id }} · {{ $solicitud->canalLabel() }}</p>
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight mt-1">{{ $solicitud->tipoLabel() }} — {{ $persona->nombre_completo }}</h1>
            <p class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1">
                <span class="badge badge-{{ $solicitud->estado }}" id="estado-solicitud">{{ $solicitud->estadoLabel() }}</span>
                @include('privacidad.solicitudes._plazo')
            </p>
        </div>
    </div>

    @if ($errors->has('accion'))
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-300" role="alert">{{ $errors->first('accion') }}</div>
    @endif
    @if ($anonimizada)
        <div class="panel p-4 border-slate-600 flex items-start gap-3 text-sm text-slate-200" role="note" id="aviso-anonimizada">
            <x-icon name="lock" class="w-5 h-5 text-slate-400 shrink-0" />
            <span>Datos anonimizados el {{ $persona->anonimizada_en->timezone($tz)->format('d/m/Y H:i') }}. Sus inscripciones y métricas se conservan sin datos identificatorios.</span>
        </div>
    @elseif ($persona->estaBloqueada())
        <div class="panel p-4 border-amber-500/30 flex items-start gap-3 text-sm text-amber-100" role="note" id="aviso-bloqueada">
            <x-icon name="pause-circle" class="w-5 h-5 text-amber-300 shrink-0" />
            <span>Tratamiento bloqueado desde el {{ $persona->bloqueada_en->timezone($tz)->format('d/m/Y H:i') }}: sus datos no se envían a Systeme.io.</span>
        </div>
    @endif

    <div class="grid lg:grid-cols-5 gap-4 sm:gap-6 items-start">

        {{-- ── Solicitud y titular ── --}}
        <div class="lg:col-span-2 space-y-4 sm:space-y-6">
            <section class="panel p-5" aria-labelledby="detalle-titulo">
                <h2 id="detalle-titulo" class="text-sm font-semibold text-white">Solicitud</h2>
                <dl class="mt-4 space-y-3">
                    <div class="dato"><dt>Recibida</dt><dd class="tabular-nums">{{ $solicitud->fecha->timezone($tz)->format('d/m/Y H:i') }}</dd></div>
                    <div class="dato"><dt>Vence</dt><dd class="tabular-nums">{{ $solicitud->vence_en?->timezone($tz)->format('d/m/Y') ?? '—' }}@if ($solicitud->fueProrrogada()) <span class="text-slate-400">(prorrogada)</span>@endif</dd></div>
                    @if ($solicitud->fueProrrogada())
                        <div class="dato"><dt>Motivo de la prórroga</dt><dd class="whitespace-pre-line">{{ $solicitud->motivo_prorroga }}</dd></div>
                    @endif
                    <div class="dato"><dt>Qué pide</dt><dd class="whitespace-pre-line">{{ $solicitud->detalle }}</dd></div>
                    <div class="dato"><dt>Responsable</dt><dd>{{ $nombreUsuario($solicitud->responsable) }}</dd></div>
                    @if (! $abierta)
                        <div class="dato"><dt>{{ $solicitud->estado === 'respondida' ? 'Respuesta' : 'Fundamento del rechazo' }} · {{ $solicitud->respondida_en?->timezone($tz)->format('d/m/Y') }}</dt><dd class="whitespace-pre-line">{{ $solicitud->respuesta }}</dd></div>
                    @endif
                </dl>
            </section>

            <section class="panel p-5" aria-labelledby="titular-titulo">
                <div class="flex items-center justify-between gap-2">
                    <h2 id="titular-titulo" class="text-sm font-semibold text-white">Titular</h2>
                    @can('view-personas')
                        <a href="{{ route('personas.show', $persona) }}" class="enlace-accion admin-focus">Ver ficha</a>
                    @endcan
                </div>
                <dl class="mt-4 space-y-3">
                    <div class="dato"><dt>Nombre</dt><dd>{{ $persona->nombre_completo }}</dd></div>
                    <div class="dato"><dt>Correo</dt><dd>{{ $persona->email }}</dd></div>
                    <div class="dato"><dt>Teléfono</dt><dd>{{ $persona->telefono ?? '—' }}</dd></div>
                    <div class="dato"><dt>Documento</dt><dd>{{ $persona->numero_documento ? strtoupper((string) $persona->tipo_documento) . ' ' . $persona->numero_documento : '—' }}</dd></div>
                    <div class="dato"><dt>Contacto en Systeme.io</dt><dd>{{ $persona->id_systeme_contacto ? 'Sí (#' . $persona->id_systeme_contacto . ')' : 'No' }}</dd></div>
                </dl>
            </section>

            @if ($operaciones->isNotEmpty())
                <section class="panel p-5" aria-labelledby="operaciones-titulo">
                    <h2 id="operaciones-titulo" class="text-sm font-semibold text-white">Operaciones en Systeme.io</h2>
                    <ul class="mt-3 divide-y divide-slate-800">
                        @foreach ($operaciones as $op)
                            <li class="py-2 flex items-center justify-between gap-3 text-sm" data-operacion="{{ $op->tipo }}">
                                <span class="text-slate-200">{{ $op->tipoLabel() }}</span>
                                <span class="text-xs text-slate-400 text-right">{{ $op->estadoLabel() }}@if ($op->ultimo_error)<br><span class="text-slate-500">{{ $op->ultimo_error }}</span>@endif</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($otras->isNotEmpty())
                <section class="panel p-5" aria-labelledby="otras-titulo">
                    <h2 id="otras-titulo" class="text-sm font-semibold text-white">Otras solicitudes del titular</h2>
                    <ul class="mt-3 space-y-2">
                        @foreach ($otras as $o)
                            <li class="text-sm"><a href="{{ route('privacidad.solicitudes.show', $o) }}" class="text-cyan-300 hover:text-cyan-200">{{ $o->tipoLabel() }}</a>
                                <span class="text-slate-400">· {{ $o->fecha->timezone($tz)->format('d/m/Y') }} · {{ $o->estadoLabel() }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        {{-- ── Gestión ── --}}
        <div class="lg:col-span-3 space-y-4 sm:space-y-6">
            @if ($abierta)
                {{-- 1. Responsable --}}
                <section class="panel p-5" aria-labelledby="responsable-titulo">
                    <h2 id="responsable-titulo" class="text-sm font-semibold text-white flex items-center gap-2">
                        <x-icon :name="$solicitud->responsable_id ? 'check-circle' : 'user-plus'" class="w-4 h-4 {{ $solicitud->responsable_id ? 'paso-ok' : 'paso-pend' }}" /> 1. Responsable
                    </h2>
                    <form method="POST" action="{{ route('privacidad.solicitudes.asignar', $solicitud) }}" class="mt-3 flex flex-col sm:flex-row gap-2">
                        @csrf @method('PATCH')
                        <label for="responsable_id" class="sr-only">Responsable</label>
                        <select name="responsable_id" id="responsable_id" class="nm-input-dark">
                            @foreach ($responsables as $u)
                                <option value="{{ $u->id }}" @selected((int) old('responsable_id', $solicitud->responsable_id ?? auth()->user()->usuarioDominio()?->id) === $u->id)>{{ $nombreUsuario($u) }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn-sec admin-focus shrink-0">{{ $solicitud->responsable_id ? 'Reasignar' : 'Asignar' }}</button>
                    </form>
                    @error('responsable_id')<p class="campo-error">{{ $message }}</p>@enderror
                </section>

                {{-- 2. Identidad --}}
                <section class="panel p-5" aria-labelledby="identidad-titulo" id="identidad">
                    <h2 id="identidad-titulo" class="text-sm font-semibold text-white flex items-center gap-2">
                        <x-icon :name="$solicitud->identidadVerificada() ? 'check-circle' : 'identification'" class="w-4 h-4 {{ $solicitud->identidadVerificada() ? 'paso-ok' : 'paso-pend' }}" /> 2. Verificación de identidad
                    </h2>
                    @if ($solicitud->identidadVerificada())
                        <p class="mt-2 text-sm text-slate-300" data-identidad="verificada">
                            Verificada el {{ $solicitud->identidad_verificada_en->timezone($tz)->format('d/m/Y H:i') }} por {{ $nombreUsuario($solicitud->verificador) }}:
                            <span class="text-slate-400">{{ $solicitud->identidad_metodo }}</span>
                        </p>
                    @else
                        <p class="mt-2 text-sm text-slate-400">Obligatoria antes de entregar, corregir o eliminar datos.</p>
                        <form method="POST" action="{{ route('privacidad.solicitudes.identidad', $solicitud) }}" class="mt-3 flex flex-col sm:flex-row gap-2">
                            @csrf @method('PATCH')
                            <label for="identidad_metodo" class="sr-only">Cómo se verificó</label>
                            <input type="text" name="identidad_metodo" id="identidad_metodo" list="metodos" class="nm-input-dark" maxlength="255"
                                   placeholder="Cómo se verificó (elige o describe)" value="{{ old('identidad_metodo') }}">
                            <datalist id="metodos">
                                @foreach (config('privacidad.metodos_verificacion') as $m)<option value="{{ $m }}">@endforeach
                            </datalist>
                            <button type="submit" class="btn-sec admin-focus shrink-0">Registrar verificación</button>
                        </form>
                        @error('identidad_metodo')<p class="campo-error">{{ $message }}</p>@enderror
                    @endif
                </section>

                {{-- 3. Acciones sobre los datos --}}
                @unless ($anonimizada)
                    <section class="panel p-5" aria-labelledby="acciones-titulo" id="acciones">
                        <h2 id="acciones-titulo" class="text-sm font-semibold text-white">3. Acciones sobre los datos</h2>
                        <div class="mt-3 space-y-4">
                            @if (in_array($solicitud->tipo, ['acceso', 'portabilidad'], true))
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <p class="text-sm text-slate-300">Paquete con todos sus datos personales en JSON (estructurado y legible por máquina).</p>
                                    @if ($solicitud->identidadVerificada())
                                        <a href="{{ route('privacidad.solicitudes.exportar', $solicitud) }}" class="btn-sec admin-focus shrink-0" id="exportar-datos">
                                            <x-icon name="arrow-down-tray" class="w-4 h-4" /> Exportar JSON
                                        </a>
                                    @else
                                        <span class="text-xs text-slate-500 shrink-0">Requiere identidad verificada</span>
                                    @endif
                                </div>
                            @endif

                            @if ($solicitud->tipo === 'rectificacion')
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <p class="text-sm text-slate-300">Corrige los datos; si tiene contacto en Systeme.io, el cambio se envía por la cola.</p>
                                    @if ($solicitud->identidadVerificada())
                                        <a href="{{ route('privacidad.solicitudes.rectificar.form', $solicitud) }}" class="btn-sec admin-focus shrink-0" id="rectificar-datos">Rectificar datos</a>
                                    @else
                                        <span class="text-xs text-slate-500 shrink-0">Requiere identidad verificada</span>
                                    @endif
                                </div>
                            @endif

                            @if ($solicitud->tipo === 'oposicion')
                                <p class="text-sm text-slate-400">Indica en la respuesta a qué tratamiento se opone. Mientras lo evalúas puedes bloquear el tratamiento.</p>
                            @endif

                            {{-- Bloqueo: disponible en cualquier solicitud abierta --}}
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-4 border-t border-slate-800">
                                <p class="text-sm text-slate-300">
                                    @if ($persona->estaBloqueada())
                                        Tratamiento bloqueado. Al levantarlo se envían las operaciones retenidas.
                                    @else
                                        Bloquear el tratamiento: no se envían sus datos a Systeme.io mientras se resuelve.
                                    @endif
                                </p>
                                <form method="POST" action="{{ $persona->estaBloqueada() ? route('privacidad.solicitudes.desbloquear', $solicitud) : route('privacidad.solicitudes.bloquear', $solicitud) }}" class="shrink-0">
                                    @csrf
                                    @if ($persona->estaBloqueada()) @method('DELETE') @endif
                                    <button type="submit" class="btn-sec admin-focus w-full" id="{{ $persona->estaBloqueada() ? 'desbloquear' : 'bloquear' }}">
                                        {{ $persona->estaBloqueada() ? 'Levantar bloqueo' : 'Bloquear tratamiento' }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    </section>

                    {{-- Supresión: anonimización con doble confirmación --}}
                    @if ($solicitud->tipo === 'eliminacion')
                        <section class="panel p-5 border-rose-500/30" aria-labelledby="anonimizar-titulo" id="anonimizar">
                            <h2 id="anonimizar-titulo" class="text-sm font-semibold text-white">Anonimizar datos (supresión)</h2>
                            <ul class="mt-2 text-sm text-slate-400 list-disc pl-5 space-y-1">
                                <li>Se reemplazan nombre, correo, teléfono, documento y demás datos identificatorios, también en sus reuniones y matrículas.</li>
                                <li>Se revocan sus consentimientos y se cancelan las operaciones pendientes.</li>
                                <li>@if ($persona->id_systeme_contacto) Se encola la eliminación de su contacto en Systeme.io (puede tardar días en completarse allá). @else No tiene contacto en Systeme.io. @endif</li>
                                <li>Inscripciones, ventas y avance se conservan sin datos identificatorios para las métricas.</li>
                            </ul>
                            @if (! $solicitud->identidadVerificada())
                                <p class="mt-3 text-sm text-amber-200">Primero verifica la identidad del titular.</p>
                            @else
                                <form method="POST" action="{{ route('privacidad.solicitudes.anonimizar', $solicitud) }}" class="mt-4 space-y-3" novalidate id="form-anonimizar"
                                      data-confirmar="Se anonimizarán de forma irreversible los datos de {{ $persona->nombre_completo }}. ¿Continuar?">
                                    @csrf
                                    <label class="flex items-start gap-3 cursor-pointer">
                                        <input type="checkbox" name="confirmo_irreversible" value="1" class="mt-0.5 w-4 h-4 accent-rose-500" @checked(old('confirmo_irreversible'))>
                                        <span class="text-sm text-slate-200">Entiendo que esta acción no se puede deshacer.</span>
                                    </label>
                                    @if ($errAnon->has('confirmo_irreversible'))<p class="campo-error">{{ $errAnon->first('confirmo_irreversible') }}</p>@endif
                                    <div>
                                        <label for="confirmacion" class="block text-xs font-medium text-slate-400 mb-1.5">Escribe <strong class="text-slate-200">{{ $palabra }}</strong> para confirmar</label>
                                        <input type="text" name="confirmacion" id="confirmacion" class="nm-input-dark sm:max-w-xs" autocomplete="off" spellcheck="false"
                                               @if ($errAnon->has('confirmacion')) aria-invalid="true" aria-describedby="error-confirmacion" @endif>
                                        @if ($errAnon->has('confirmacion'))<p class="campo-error" id="error-confirmacion">{{ $errAnon->first('confirmacion') }}</p>@endif
                                    </div>
                                    <button type="submit" class="btn-peligro admin-focus" id="boton-anonimizar">Anonimizar datos</button>
                                </form>
                            @endif
                        </section>
                    @endif
                @endunless

                {{-- 4. Prórroga --}}
                @if (! $solicitud->fueProrrogada() && $solicitud->vence_en?->isFuture())
                    <details class="panel p-5 group" @if ($errors->has('motivo_prorroga')) open @endif id="prorroga">
                        <summary class="cursor-pointer list-none flex items-center justify-between gap-2 text-sm font-semibold text-white admin-focus rounded">
                            <span>Prorrogar el plazo ({{ config('privacidad.plazos.prorroga_dias') }} días, una sola vez)</span>
                            <x-icon name="chevron-down" class="w-4 h-4 text-slate-400 group-open:rotate-180 transition-transform" />
                        </summary>
                        <form method="POST" action="{{ route('privacidad.solicitudes.prorroga', $solicitud) }}" class="mt-3 space-y-2">
                            @csrf @method('PATCH')
                            <label for="motivo_prorroga" class="block text-xs font-medium text-slate-400">Motivo (se debe informar al titular)</label>
                            <textarea name="motivo_prorroga" id="motivo_prorroga" rows="3" class="nm-input-dark" maxlength="2000">{{ old('motivo_prorroga') }}</textarea>
                            @error('motivo_prorroga')<p class="campo-error">{{ $message }}</p>@enderror
                            <button type="submit" class="btn-sec admin-focus">Prorrogar plazo</button>
                        </form>
                    </details>
                @elseif ($errors->has('motivo_prorroga'))
                    <p class="campo-error">{{ $errors->first('motivo_prorroga') }}</p>
                @endif

                {{-- 5. Respuesta --}}
                <section class="panel p-5" aria-labelledby="respuesta-titulo" id="respuesta">
                    <h2 id="respuesta-titulo" class="text-sm font-semibold text-white">4. Responder y cerrar</h2>
                    <form method="POST" action="{{ route('privacidad.solicitudes.responder', $solicitud) }}" class="mt-3 space-y-3" novalidate>
                        @csrf @method('PATCH')
                        <fieldset class="flex flex-wrap gap-x-5 gap-y-2">
                            <legend class="sr-only">Resultado</legend>
                            <label class="inline-flex items-center gap-2 text-sm text-slate-200 cursor-pointer">
                                <input type="radio" name="resultado" value="respondida" class="accent-cyan-500" @checked(old('resultado', 'respondida') === 'respondida')> Se acoge
                            </label>
                            <label class="inline-flex items-center gap-2 text-sm text-slate-200 cursor-pointer">
                                <input type="radio" name="resultado" value="rechazada" class="accent-cyan-500" @checked(old('resultado') === 'rechazada')> Se rechaza (con fundamento)
                            </label>
                        </fieldset>
                        <label for="respuesta-texto" class="block text-xs font-medium text-slate-400">Respuesta enviada al titular</label>
                        <textarea name="respuesta" id="respuesta-texto" rows="5" maxlength="10000" class="nm-input-dark" @error('respuesta') aria-invalid="true" @enderror>{{ old('respuesta') }}</textarea>
                        @error('respuesta')<p class="campo-error">{{ $message }}</p>@enderror
                        @error('resultado')<p class="campo-error">{{ $message }}</p>@enderror
                        <button type="submit" class="btn-pri admin-focus">Registrar respuesta y cerrar</button>
                    </form>
                </section>
            @else
                <section class="panel p-5">
                    <p class="text-sm text-slate-300">Solicitud {{ mb_strtolower($solicitud->estadoLabel()) }} el {{ $solicitud->respondida_en?->timezone($tz)->format('d/m/Y H:i') }}. No admite más acciones.</p>
                </section>
            @endif
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    // Tercera confirmación (además de la casilla y la palabra) antes de anonimizar
    document.getElementById('form-anonimizar')?.addEventListener('submit', (e) => {
        if (!confirm(e.currentTarget.dataset.confirmar)) e.preventDefault();
    });
</script>
@endsection
