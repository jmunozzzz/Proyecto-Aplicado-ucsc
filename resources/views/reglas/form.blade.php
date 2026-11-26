@extends('layouts.admin')

@php
    $editando = $regla->exists;
    $titulo = $editando ? 'Editar regla' : 'Nueva regla';
    $c = (array) $regla->condicion;
    $a = (array) $regla->accion;
    $condTipo = old('condicion_tipo', filled($c['tag_nombre'] ?? null) ? 'tag_nombre' : 'tag_id');
    $tipo = old('accion_tipo', $a['tipo'] ?? 'habilitar_licencia');
    $invalido = fn (string $campo) => $errors->has($campo) ? 'aria-invalid=true aria-describedby=error-' . $campo : '';
    $errPrueba = $errors->getBag('prueba');
@endphp

@section('title', $titulo)
@section('page_title', $titulo)

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Reglas automáticas', 'url' => route('reglas.index')],
        ['label' => $editando ? $regla->nombre : 'Nueva regla'],
    ]" />
@endsection

@section('styles')
    @include('empresas._estilos')
@endsection

@section('content')
<div class="space-y-6 max-w-4xl">
    <div>
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">{{ $titulo }}</h1>
        @if ($editando)<p class="text-sm text-slate-400 mt-1">Versión {{ $regla->version }} · editar lo que hace la regla crea una versión nueva.</p>@endif
    </div>

    @if ($errors->any())
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-300" role="alert">Revisa los campos marcados.</div>
    @endif

    <form method="POST" action="{{ $editando ? route('reglas.update', $regla) : route('reglas.store') }}" class="space-y-6" novalidate id="regla-form">
        @csrf
        @if ($editando) @method('PATCH') @endif

        <section class="panel p-5 grid sm:grid-cols-2 gap-4" aria-labelledby="cuando-titulo">
            <h2 id="cuando-titulo" class="sm:col-span-2 text-sm font-semibold text-white">Cuándo</h2>
            <div class="sm:col-span-2">
                <label for="nombre" class="block text-xs font-medium text-slate-400 mb-1.5">Nombre <span class="text-rose-300">*</span></label>
                <input type="text" name="nombre" id="nombre" class="nm-input-dark" maxlength="255" value="{{ old('nombre', $regla->nombre) }}" placeholder="Ej: Pago confirmado → licencia Andina" {!! $invalido('nombre') !!}>
                @error('nombre')<p class="campo-error" id="error-nombre">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="evento" class="block text-xs font-medium text-slate-400 mb-1.5">Evento</label>
                <select name="evento" id="evento" class="nm-input-dark">
                    @foreach (\App\Models\ReglaAutomatica::EVENTOS as $k => $e)
                        <option value="{{ $k }}" @selected(old('evento', $regla->evento) === $k)>{{ $e }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="empresa_id" class="block text-xs font-medium text-slate-400 mb-1.5">Solo para colaboradores de</label>
                <select name="empresa_id" id="empresa_id" class="nm-input-dark">
                    <option value="">Cualquier persona</option>
                    @foreach ($empresas as $e)
                        <option value="{{ $e->id }}" @selected((string) old('empresa_id', $regla->empresa_id) === (string) $e->id)>{{ $e->razon_social }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="condicion_tipo" class="block text-xs font-medium text-slate-400 mb-1.5">Identificar la etiqueta por</label>
                <select name="condicion_tipo" id="condicion_tipo" class="nm-input-dark">
                    <option value="tag_id" @selected($condTipo === 'tag_id')>ID (recomendado: no cambia si la renombran)</option>
                    <option value="tag_nombre" @selected($condTipo === 'tag_nombre')>Nombre</option>
                </select>
            </div>
            <div>
                <label for="condicion_valor" class="block text-xs font-medium text-slate-400 mb-1.5">Etiqueta <span class="text-rose-300">*</span></label>
                <input type="text" name="condicion_valor" id="condicion_valor" class="nm-input-dark" maxlength="255" value="{{ old('condicion_valor', $c[$condTipo] ?? '') }}" {!! $invalido('condicion_valor') !!}>
                @error('condicion_valor')<p class="campo-error" id="error-condicion_valor">{{ $message }}</p>@enderror
            </div>
        </section>

        <section class="panel p-5 grid sm:grid-cols-2 gap-4" aria-labelledby="accion-titulo">
            <h2 id="accion-titulo" class="sm:col-span-2 text-sm font-semibold text-white">Entonces</h2>
            <div class="sm:col-span-2">
                <label for="accion_tipo" class="block text-xs font-medium text-slate-400 mb-1.5">Acción</label>
                <select name="accion_tipo" id="accion_tipo" class="nm-input-dark">
                    @foreach (\App\Models\ReglaAutomatica::ACCIONES as $k => $e)
                        <option value="{{ $k }}" @selected($tipo === $k)>{{ $e }}</option>
                    @endforeach
                </select>
            </div>
            <div data-para="habilitar_licencia suspender_licencia" class="sm:col-span-2">
                <label for="cupo_contrato_id" class="block text-xs font-medium text-slate-400 mb-1.5">Cupo</label>
                <select name="cupo_contrato_id" id="cupo_contrato_id" class="nm-input-dark" {!! $invalido('cupo_contrato_id') !!}>
                    <option value="">Elige un cupo…</option>
                    @foreach ($cupos as $cupo)
                        <option value="{{ $cupo->id }}" @selected((string) old('cupo_contrato_id', $a['cupo_contrato_id'] ?? '') === (string) $cupo->id)>
                            #{{ $cupo->id }} · {{ $cupo->empresa?->razon_social }} · {{ $cupo->programa?->nombre }} ({{ $cupo->disponibles() }} de {{ $cupo->total }} disponibles)
                        </option>
                    @endforeach
                </select>
                @error('cupo_contrato_id')<p class="campo-error" id="error-cupo_contrato_id">{{ $message }}</p>@enderror
            </div>
            <div data-para="suspender_licencia" class="sm:col-span-2">
                <label for="motivo" class="block text-xs font-medium text-slate-400 mb-1.5">Motivo (queda en el historial de la licencia)</label>
                <input type="text" name="motivo" id="motivo" class="nm-input-dark" maxlength="500" value="{{ old('motivo', $a['motivo'] ?? '') }}">
            </div>
            <div data-para="matricular">
                <label for="course_id" class="block text-xs font-medium text-slate-400 mb-1.5">ID del curso en Systeme.io</label>
                <input type="text" name="course_id" id="course_id" class="nm-input-dark" inputmode="numeric" value="{{ old('course_id', $a['course_id'] ?? '') }}" {!! $invalido('course_id') !!}>
                @error('course_id')<p class="campo-error" id="error-course_id">{{ $message }}</p>@enderror
            </div>
            <div data-para="asignar_etiqueta quitar_etiqueta">
                <label for="tag_id" class="block text-xs font-medium text-slate-400 mb-1.5">ID de la etiqueta</label>
                <input type="text" name="tag_id" id="tag_id" class="nm-input-dark" inputmode="numeric" value="{{ old('tag_id', $a['tag_id'] ?? '') }}" {!! $invalido('tag_id') !!}>
                @error('tag_id')<p class="campo-error" id="error-tag_id">{{ $message }}</p>@enderror
            </div>
            <div data-para="registrar_interaccion">
                <label for="interaccion" class="block text-xs font-medium text-slate-400 mb-1.5">Evento de marketing</label>
                <input type="text" name="interaccion" id="interaccion" class="nm-input-dark" maxlength="255" value="{{ old('interaccion', $a['evento'] ?? '') }}" placeholder="Ej: compra_confirmada" {!! $invalido('interaccion') !!}>
                @error('interaccion')<p class="campo-error" id="error-interaccion">{{ $message }}</p>@enderror
            </div>
            <div data-para="registrar_interaccion">
                <label for="campana" class="block text-xs font-medium text-slate-400 mb-1.5">Campaña (opcional)</label>
                <input type="text" name="campana" id="campana" class="nm-input-dark" maxlength="255" value="{{ old('campana', $a['campana'] ?? '') }}">
            </div>
            <div class="sm:col-span-2 pt-2 border-t border-slate-800">
                <input type="hidden" name="activa" value="0">
                <label class="inline-flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="activa" value="1" class="mt-0.5 w-4 h-4 accent-cyan-500" @checked((bool) old('activa', $regla->activa))>
                    <span><span class="block text-sm text-slate-200">Regla activa</span>
                        <span class="block text-xs text-slate-500">Pruébala antes de activarla. La misma regla no se ejecuta dos veces para una persona en 10 minutos.</span></span>
                </label>
            </div>
        </section>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <a href="{{ route('reglas.index') }}" class="btn-sec admin-focus">Volver</a>
            <button type="submit" class="btn-pri admin-focus">{{ $editando ? 'Guardar cambios' : 'Crear regla' }}</button>
        </div>
    </form>

    @if ($editando)
        <section class="panel p-5" aria-labelledby="probar-titulo" id="probar">
            <h2 id="probar-titulo" class="text-sm font-semibold text-white">Probar con una persona</h2>
            <p class="text-xs text-slate-400 mt-0.5">Simula la regla como si Systeme.io informara el evento para esa persona. No ejecuta nada.</p>
            @if (session('prueba'))
                <p class="mt-3 rounded-lg border px-3 py-2 text-sm {{ session('prueba')['ok'] ? 'border-emerald-500/30 text-emerald-200' : 'border-amber-500/30 text-amber-100' }}" role="status" id="resultado-prueba">{{ session('prueba')['texto'] }}</p>
            @endif
            <form method="POST" action="{{ route('reglas.probar', $regla) }}" class="mt-3 flex flex-col sm:flex-row gap-2">
                @csrf
                <label for="prueba-email" class="sr-only">Correo de la persona</label>
                <input type="email" name="email" id="prueba-email" class="nm-input-dark" placeholder="correo@empresa.cl" value="{{ old('email') }}">
                <button type="submit" class="btn-sec admin-focus shrink-0">Probar</button>
            </form>
            @if ($errPrueba->has('email'))<p class="campo-error">{{ $errPrueba->first('email') }}</p>@endif
        </section>

        <section class="panel overflow-hidden" aria-labelledby="historial-titulo">
            <h2 id="historial-titulo" class="px-5 pt-5 text-sm font-semibold text-white">Últimas ejecuciones</h2>
            @if ($ejecuciones->isEmpty())
                <p class="px-5 pb-5 pt-2 text-sm text-slate-400">Todavía no se ha ejecutado.</p>
            @else
                <div class="relative overflow-x-auto mt-2">
                    <table class="nm-table" aria-label="Ejecuciones de la regla">
                        <thead><tr><th scope="col">Fecha</th><th scope="col">Persona</th><th scope="col">Resultado</th><th scope="col">Detalle</th></tr></thead>
                        <tbody>
                            @foreach ($ejecuciones as $e)
                                <tr data-ejecucion="{{ $e->resultado }}">
                                    <td class="tabular-nums whitespace-nowrap text-slate-400">{{ $e->ejecutada_en->timezone('America/Santiago')->format('d/m/Y H:i') }} · v{{ $e->regla_version }}</td>
                                    <td>{{ $e->persona?->nombre_completo ?? '—' }}</td>
                                    <td><span class="badge badge-{{ ['ejecutada' => 'activo', 'omitida' => 'inactivo', 'error' => 'perdida', 'simulada' => 'propuesta'][$e->resultado] }}">{{ $e->resultadoLabel() }}</span></td>
                                    <td class="text-xs text-slate-400">{{ collect((array) $e->detalle)->map(fn ($v, $k) => $k . ': ' . (is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE)))->implode(' · ') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif
</div>
@endsection

@section('scripts')
<script>
    // Muestra solo los campos de la acción elegida (el servidor valida igual)
    (function () {
        const tipo = document.getElementById('accion_tipo');
        const actualizar = () => document.querySelectorAll('[data-para]').forEach(el => {
            el.hidden = !el.dataset.para.split(' ').includes(tipo.value);
        });
        tipo.addEventListener('change', actualizar);
        actualizar();
    })();
</script>
@endsection
