@extends('layouts.admin')

@section('title', 'Reunión · ' . $solicitud->nombre_completo)
@section('page_title', 'Reunión')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Reuniones', 'url' => route('reuniones.index')],
        ['label' => $solicitud->nombre_completo],
    ]" />
@endsection

@section('styles')
    @include('reuniones._estilos')
@endsection

@section('content')
@php
    $tz = config('services.calendly.timezone', 'America/Santiago');
    $fmt = fn ($fecha) => $fecha?->copy()->setTimezone($tz)->locale('es')->isoFormat('ddd D MMM YYYY, HH:mm');
@endphp
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight break-words">{{ $solicitud->nombre_completo }}</h1>
            <p class="text-sm text-slate-400 mt-1">{{ $solicitud->cargo }} · {{ $solicitud->empresa }}</p>
        </div>
        <span class="badge badge-{{ $solicitud->estado }} text-base" id="estado-solicitud">{{ $solicitud->estadoLabel() }}</span>
    </div>

    @if (session('success'))
        <div class="panel p-4 border-emerald-500/30 text-sm text-emerald-300" role="status">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-300" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="grid lg:grid-cols-3 gap-4 sm:gap-6 items-start">

        {{-- Datos del formulario --}}
        <section class="panel p-5 lg:col-span-1" aria-labelledby="formulario-titulo">
            <h2 id="formulario-titulo" class="text-sm font-semibold text-white">Datos del formulario</h2>
            <dl class="mt-4 space-y-3">
                <div class="dato"><dt>Nombre completo</dt><dd>{{ $solicitud->nombre_completo }}</dd></div>
                <div class="dato"><dt>Correo</dt><dd>{{ $solicitud->email }}</dd></div>
                <div class="dato"><dt>Empresa</dt><dd>{{ $solicitud->empresa }}</dd></div>
                <div class="dato"><dt>Cargo</dt><dd>{{ $solicitud->cargo }}</dd></div>
                <div class="dato"><dt>Tamaño de la organización</dt><dd>{{ \App\Models\SolicitudReunion::TAMANOS[$solicitud->tamano_organizacion] ?? $solicitud->tamano_organizacion }}</dd></div>
                <div class="dato"><dt>Principal desafío</dt><dd class="whitespace-pre-line">{{ $solicitud->desafio }}</dd></div>
                <div class="dato"><dt>Solicitado</dt><dd>{{ $fmt($solicitud->solicitado_en) }} · origen {{ $solicitud->origen }}</dd></div>
            </dl>

            {{-- Persona --}}
            <div class="mt-5 pt-5 border-t border-slate-800" id="vinculacion-persona">
                <h3 class="text-xs font-medium text-slate-400">Persona</h3>
                @if ($solicitud->persona)
                    <p class="mt-1 text-sm">
                        <a href="{{ route('personas.show', $solicitud->persona) }}" class="text-cyan-300 hover:text-cyan-200 font-medium">{{ $solicitud->persona->nombre_completo }}</a>
                    </p>
                @elseif ($personasConMismoCorreo->count() > 0)
                    <p class="mt-1 text-sm text-amber-300">
                        {{ $personasConMismoCorreo->count() > 1 ? 'Hay varias personas con este correo: elige la correcta.' : 'Hay una persona con este correo.' }}
                    </p>
                    <form method="POST" action="{{ route('reuniones.persona.vincular', $solicitud) }}" class="mt-3 flex gap-2">
                        @csrf
                        <label for="persona_id" class="sr-only">Persona</label>
                        <select name="persona_id" id="persona_id" class="nm-input-dark">
                            @foreach ($personasConMismoCorreo as $p)
                                <option value="{{ $p->id }}">{{ $p->nombre_completo }} (#{{ $p->id }})</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn-sec shrink-0">Vincular</button>
                    </form>
                @else
                    <p class="mt-1 text-sm text-slate-400">Sin coincidencias. Para crearla, indica nombres y apellidos por separado.</p>
                    <form method="POST" action="{{ route('reuniones.persona.crear', $solicitud) }}" class="mt-3 space-y-2">
                        @csrf
                        <div>
                            <label for="nombres" class="block text-xs text-slate-400 mb-1">Nombres</label>
                            <input type="text" name="nombres" id="nombres" value="{{ old('nombres') }}" class="nm-input-dark" required>
                        </div>
                        <div>
                            <label for="apellidos" class="block text-xs text-slate-400 mb-1">Apellidos</label>
                            <input type="text" name="apellidos" id="apellidos" value="{{ old('apellidos') }}" class="nm-input-dark" required>
                        </div>
                        <button type="submit" class="btn-sec w-full">Crear persona</button>
                    </form>
                @endif
            </div>
        </section>

        <div class="lg:col-span-2 space-y-4 sm:space-y-6">

            {{-- Reservas en Calendly --}}
            <section class="panel p-5" aria-labelledby="reservas-titulo">
                <h2 id="reservas-titulo" class="text-sm font-semibold text-white">Reservas en Calendly</h2>
                @if ($solicitud->reuniones->isEmpty())
                    <p class="mt-3 text-sm text-slate-400">Todavía no hay una reserva confirmada por Calendly para esta solicitud.</p>
                @endif

                <div class="mt-4 space-y-4">
                    @foreach ($solicitud->reuniones as $r)
                        <article class="rounded-lg border border-slate-800 p-4" data-reunion="{{ $r->id }}">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-slate-100 font-medium tabular-nums">{{ $fmt($r->inicio) }} – {{ $r->enZona('fin')->format('H:i') }}</p>
                                <span class="badge badge-{{ $r->estado }}">{{ $r->estadoLabel() }}</span>
                            </div>
                            <dl class="mt-3 grid sm:grid-cols-2 gap-3">
                                <div class="dato"><dt>Responsable</dt><dd>{{ $r->responsable_nombre ?? '—' }}</dd></div>
                                <div class="dato"><dt>Invitado</dt><dd>{{ $r->invitado_nombre ?? '—' }} · {{ $r->invitado_email ?? '—' }}</dd></div>
                                <div class="dato"><dt>Zona horaria del invitado</dt><dd>{{ $r->invitado_zona_horaria ?? '—' }}</dd></div>
                                <div class="dato"><dt>Videollamada</dt><dd>
                                    @if ($r->enlace_videollamada)
                                        <a href="{{ $r->enlace_videollamada }}" target="_blank" rel="noopener" class="text-cyan-300 hover:text-cyan-200">Abrir enlace</a>
                                    @else — @endif
                                </dd></div>
                                <div class="dato"><dt>Vinculación con la solicitud</dt><dd>{{ \App\Models\Reunion::CORRELACIONES[$r->correlacion] ?? $r->correlacion }}</dd></div>
                                @if ($r->anterior)
                                    <div class="dato"><dt>Reprograma la reserva del</dt><dd>{{ $fmt($r->anterior->inicio) }}</dd></div>
                                @endif
                                @if ($r->cancelada_en)
                                    <div class="dato"><dt>{{ $r->estado === 'reprogramada' ? 'Reprogramada' : 'Cancelada' }} el</dt>
                                        <dd>{{ $fmt($r->cancelada_en) }}{{ $r->cancelada_por_tipo ? ' · por ' . ($r->cancelada_por_tipo === 'host' ? 'el anfitrión' : 'el invitado') : '' }}</dd></div>
                                @endif
                                @if ($r->motivo_cancelacion)
                                    <div class="dato sm:col-span-2"><dt>Motivo</dt><dd>{{ $r->motivo_cancelacion }}</dd></div>
                                @endif
                            </dl>

                            @if ($r->estado === \App\Models\Reunion::ESTADO_CONFIRMADA && $r->inicio->isFuture())
                                <div class="mt-4 pt-4 border-t border-slate-800 space-y-3">
                                    @if ($r->enlace_reprogramar)
                                        <p class="text-xs text-slate-400">
                                            Reprogramar: Calendly solo lo permite desde el enlace del invitado.
                                            <a href="{{ $r->enlace_reprogramar }}" target="_blank" rel="noopener" class="text-cyan-300 hover:text-cyan-200 font-medium">Abrir enlace de reprogramación</a>.
                                            El nuevo horario se reflejará aquí cuando Calendly lo confirme.
                                        </p>
                                    @endif
                                    @if ($calendly['token'])
                                        <form method="POST" action="{{ route('reuniones.cancelar', $r) }}" class="flex flex-col sm:flex-row gap-2"
                                              onsubmit="return confirm('Calendly cancelará la reunión y avisará al invitado por correo. ¿Continuar?')">
                                            @csrf
                                            <label for="motivo-{{ $r->id }}" class="sr-only">Motivo de la cancelación</label>
                                            <input type="text" name="motivo" id="motivo-{{ $r->id }}" class="nm-input-dark" placeholder="Motivo (se incluye en el aviso al invitado)" required minlength="5" maxlength="500">
                                            <button type="submit" class="btn-sec shrink-0 text-rose-300">Cancelar en Calendly</button>
                                        </form>
                                    @else
                                        <p class="text-xs text-slate-500">Para cancelar desde el panel falta configurar <code>CALENDLY_PERSONAL_ACCESS_TOKEN</code>. También puedes cancelar en Calendly.</p>
                                    @endif
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>

                @if ($reservasSinSolicitud->isNotEmpty())
                    <form method="POST" action="{{ route('reuniones.reserva.vincular', $solicitud) }}" class="mt-4 pt-4 border-t border-slate-800">
                        @csrf
                        <p class="text-sm text-amber-300">Hay reservas de este correo sin solicitud asociada.</p>
                        <div class="mt-2 flex flex-col sm:flex-row gap-2">
                            <label for="reunion_id" class="sr-only">Reserva</label>
                            <select name="reunion_id" id="reunion_id" class="nm-input-dark">
                                @foreach ($reservasSinSolicitud as $r)
                                    <option value="{{ $r->id }}">{{ $fmt($r->inicio) }} · {{ $r->estadoLabel() }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn-sec shrink-0">Vincular reserva</button>
                        </div>
                    </form>
                @endif
            </section>

            {{-- Seguimiento comercial (separado de los datos del formulario) --}}
            <section class="panel p-5" aria-labelledby="seguimiento-titulo">
                <h2 id="seguimiento-titulo" class="text-sm font-semibold text-white">Seguimiento comercial</h2>
                <form method="POST" action="{{ route('reuniones.seguimiento', $solicitud) }}" class="mt-4 space-y-4">
                    @csrf
                    @method('PATCH')
                    <div>
                        <label for="notas_reunion" class="block text-xs font-medium text-slate-400 mb-1.5">Notas de la reunión</label>
                        <textarea name="notas_reunion" id="notas_reunion" rows="5" maxlength="5000" class="nm-input-dark">{{ old('notas_reunion', $solicitud->notas_reunion) }}</textarea>
                    </div>
                    <div class="grid sm:grid-cols-2 gap-4">
                        <div>
                            <label for="resultado_comercial" class="block text-xs font-medium text-slate-400 mb-1.5">Resultado comercial</label>
                            <select name="resultado_comercial" id="resultado_comercial" class="nm-input-dark">
                                <option value="">Sin registrar</option>
                                @foreach (\App\Models\SolicitudReunion::RESULTADOS as $clave => $etiqueta)
                                    <option value="{{ $clave }}" @selected(old('resultado_comercial', $solicitud->resultado_comercial) === $clave)>{{ $etiqueta }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="proxima_accion_fecha" class="block text-xs font-medium text-slate-400 mb-1.5">Fecha de la próxima acción</label>
                            <input type="date" name="proxima_accion_fecha" id="proxima_accion_fecha" class="nm-input-dark"
                                   value="{{ old('proxima_accion_fecha', $solicitud->proxima_accion_fecha?->format('Y-m-d')) }}">
                        </div>
                    </div>
                    <div>
                        <label for="proxima_accion" class="block text-xs font-medium text-slate-400 mb-1.5">Próxima acción comercial</label>
                        <input type="text" name="proxima_accion" id="proxima_accion" maxlength="1000" class="nm-input-dark"
                               value="{{ old('proxima_accion', $solicitud->proxima_accion) }}" placeholder="Ej: enviar propuesta de diagnóstico">
                    </div>
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <p class="text-xs text-slate-500">
                            @if ($solicitud->seguimiento_actualizado_en) Actualizado {{ $fmt($solicitud->seguimiento_actualizado_en) }} @endif
                        </p>
                        <button type="submit" class="btn-pri">Guardar seguimiento</button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</div>
@endsection
