@extends('layouts.admin')

@php
    $editando = $cohorte->exists;
    $titulo = $editando ? 'Editar cohorte' : 'Nueva cohorte';
    $campo = fn (string $nombre) => $errors->has($nombre) ? 'aria-invalid=true aria-describedby=error-' . $nombre : '';
    $empresaElegida = old('empresa_id', $cohorte->empresa_id);
    $empresasSence = $empresas->where('usa_franquicia_sence', true)->pluck('id')->map(fn ($id) => (string) $id)->values();
@endphp

@section('title', $titulo)
@section('page_title', $titulo)

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="array_values(array_filter([
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Cohortes', 'url' => route('cohortes.index')],
        $editando ? ['label' => $cohorte->nombre, 'url' => route('cohortes.show', $cohorte)] : null,
        ['label' => $editando ? 'Editar' : 'Nueva'],
    ]))" />
@endsection

@section('styles')
    @include('cohortes._estilos')
@endsection

@section('content')
<div class="space-y-6 max-w-4xl">

    <div class="min-w-0">
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">{{ $titulo }}</h1>
        <p class="text-sm text-slate-400 mt-1">
            Los campos marcados con <span class="text-rose-300">*</span> son obligatorios.
            @unless ($editando) La cohorte se crea como <strong class="text-slate-200 font-medium">planificada</strong>; la inicias desde su ficha. @endunless
        </p>
    </div>

    @if ($errors->any())
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-300" role="alert" id="errores-formulario">
            Revisa {{ $errors->count() === 1 ? 'el campo marcado' : 'los ' . $errors->count() . ' campos marcados' }} antes de guardar.
        </div>
    @endif

    @if ($bloqueada)
        <div class="panel p-4 border-cyan-500/30 flex items-start gap-3 text-sm text-slate-300" id="aviso-bloqueo">
            <x-icon name="lock" class="w-5 h-5 text-cyan-300 shrink-0" />
            <span>La cohorte tiene {{ $motivoBloqueo }}: la empresa y el programa ya no se pueden cambiar.
                Los cupos no pueden ser menos de {{ $ocupados }} (ocupados por inscripciones vigentes y licencias activas).</span>
        </div>
    @endif

    <form method="POST" action="{{ $editando ? route('cohortes.update', $cohorte) : route('cohortes.store') }}" class="space-y-6" novalidate id="cohorte-form">
        @csrf
        @if ($editando) @method('PATCH') @endif

        {{-- ── Programa y empresa ── --}}
        <section class="panel p-5" aria-labelledby="programa-titulo">
            <h2 id="programa-titulo" class="text-sm font-semibold text-white">Programa y empresa</h2>
            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="programa_id" class="block text-xs font-medium text-slate-400 mb-1.5">Programa <span class="text-rose-300">*</span></label>
                    <select name="programa_id" id="programa_id" class="nm-input-dark" required @disabled($bloqueada) {!! $campo('programa_id') !!}>
                        <option value="">Selecciona un programa…</option>
                        @foreach ($programas as $programa)
                            <option value="{{ $programa->id }}" data-codigo-sence="{{ $programa->codigo_sence }}"
                                    @selected((string) old('programa_id', $cohorte->programa_id) === (string) $programa->id)>{{ $programa->nombre }}</option>
                        @endforeach
                    </select>
                    @error('programa_id')<p class="campo-error" id="error-programa_id">{{ $message }}</p>@else
                        @if ($bloqueada)<p class="campo-ayuda">Bloqueado: hay {{ $motivoBloqueo }}.</p>@endif
                    @enderror
                </div>
                <div>
                    <label for="empresa_id" class="block text-xs font-medium text-slate-400 mb-1.5">Empresa</label>
                    <select name="empresa_id" id="empresa_id" class="nm-input-dark" @disabled($bloqueada) {!! $campo('empresa_id') !!}>
                        <option value="">Abierta (sin empresa)</option>
                        @foreach ($empresas as $empresa)
                            <option value="{{ $empresa->id }}" @selected((string) $empresaElegida === (string) $empresa->id)>
                                {{ $empresa->razon_social }}{{ $empresa->usa_franquicia_sence ? ' · SENCE' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @error('empresa_id')<p class="campo-error" id="error-empresa_id">{{ $message }}</p>@else
                        <p class="campo-ayuda">{{ $bloqueada ? 'Bloqueado: hay ' . $motivoBloqueo . '.' : 'Elige una empresa si es un programa cerrado corporativo.' }}</p>
                    @enderror
                </div>
            </div>
        </section>

        {{-- ── Identificación y calendario ── --}}
        <section class="panel p-5" aria-labelledby="identificacion-titulo">
            <h2 id="identificacion-titulo" class="text-sm font-semibold text-white">Identificación y calendario</h2>
            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="nombre" class="block text-xs font-medium text-slate-400 mb-1.5">Nombre <span class="text-rose-300">*</span></label>
                    <input type="text" name="nombre" id="nombre" value="{{ old('nombre', $cohorte->nombre) }}" class="nm-input-dark"
                           maxlength="255" required placeholder="Ej: Evolución Consciente · Marzo 2027" {!! $campo('nombre') !!}>
                    @error('nombre')<p class="campo-error" id="error-nombre">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="codigo" class="block text-xs font-medium text-slate-400 mb-1.5">Código</label>
                    <input type="text" name="codigo" id="codigo" value="{{ old('codigo', $cohorte->codigo) }}" class="nm-input-dark uppercase tabular-nums"
                           maxlength="50" placeholder="EC-2027-01" autocomplete="off" {!! $campo('codigo') !!}>
                    @error('codigo')<p class="campo-error" id="error-codigo">{{ $message }}</p>@else<p class="campo-ayuda">Identificador corto y único (opcional).</p>@enderror
                </div>
                <div>
                    <label for="fecha_inicio" class="block text-xs font-medium text-slate-400 mb-1.5">Inicio <span class="text-rose-300">*</span></label>
                    <input type="date" name="fecha_inicio" id="fecha_inicio" value="{{ old('fecha_inicio', $cohorte->fecha_inicio?->format('Y-m-d')) }}"
                           class="nm-input-dark tabular-nums" required {!! $campo('fecha_inicio') !!}>
                    @error('fecha_inicio')<p class="campo-error" id="error-fecha_inicio">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="fecha_fin" class="block text-xs font-medium text-slate-400 mb-1.5">Término <span class="text-rose-300">*</span></label>
                    <input type="date" name="fecha_fin" id="fecha_fin" value="{{ old('fecha_fin', $cohorte->fecha_fin?->format('Y-m-d')) }}"
                           class="nm-input-dark tabular-nums" required {!! $campo('fecha_fin') !!}>
                    @error('fecha_fin')<p class="campo-error" id="error-fecha_fin">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        {{-- ── Ejecución ── --}}
        <section class="panel p-5" aria-labelledby="ejecucion-titulo">
            <h2 id="ejecucion-titulo" class="text-sm font-semibold text-white">Ejecución</h2>
            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="cupos" class="block text-xs font-medium text-slate-400 mb-1.5">Cupos totales <span class="text-rose-300">*</span></label>
                    <input type="number" name="cupos" id="cupos" value="{{ old('cupos', $cohorte->cupos) }}" class="nm-input-dark tabular-nums"
                           min="{{ max(1, $ocupados) }}" max="100000" step="1" required {!! $campo('cupos') !!}>
                    @error('cupos')<p class="campo-error" id="error-cupos">{{ $message }}</p>@else
                        <p class="campo-ayuda">{{ $ocupados > 0 ? "Mínimo {$ocupados}: ya hay {$ocupados} " . ($ocupados === 1 ? 'cupo ocupado' : 'cupos ocupados') . '.' : 'Participantes que admite la cohorte.' }}</p>
                    @enderror
                </div>
                <div>
                    <label for="modalidad" class="block text-xs font-medium text-slate-400 mb-1.5">Modalidad <span class="text-rose-300">*</span></label>
                    <select name="modalidad" id="modalidad" class="nm-input-dark" required {!! $campo('modalidad') !!}>
                        @foreach (\App\Models\Cohorte::MODALIDADES as $clave => $etiqueta)
                            <option value="{{ $clave }}" @selected(old('modalidad', $cohorte->modalidad) === $clave)>{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                    @error('modalidad')<p class="campo-error" id="error-modalidad">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="sede_o_enlace" class="block text-xs font-medium text-slate-400 mb-1.5">Sede o enlace</label>
                    <input type="text" name="sede_o_enlace" id="sede_o_enlace" value="{{ old('sede_o_enlace', $cohorte->sede_o_enlace) }}" class="nm-input-dark"
                           maxlength="2048" placeholder="Dirección o enlace de la sala virtual" {!! $campo('sede_o_enlace') !!}>
                    @error('sede_o_enlace')<p class="campo-error" id="error-sede_o_enlace">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="asistencia_minima_pct" class="block text-xs font-medium text-slate-400 mb-1.5">Asistencia mínima (%)</label>
                    <input type="text" inputmode="decimal" name="asistencia_minima_pct" id="asistencia_minima_pct"
                           value="{{ old('asistencia_minima_pct', $cohorte->asistencia_minima_pct !== null ? rtrim(rtrim(number_format((float) $cohorte->asistencia_minima_pct, 2, ',', ''), '0'), ',') : '') }}"
                           class="nm-input-dark tabular-nums" placeholder="75" {!! $campo('asistencia_minima_pct') !!}>
                    @error('asistencia_minima_pct')<p class="campo-error" id="error-asistencia_minima_pct">{{ $message }}</p>@else<p class="campo-ayuda">SENCE exige al menos 75 % para la franquicia.</p>@enderror
                </div>
                <div>
                    <label for="criterio_asistencia" class="block text-xs font-medium text-slate-400 mb-1.5">Criterio de asistencia</label>
                    <input type="text" name="criterio_asistencia" id="criterio_asistencia" value="{{ old('criterio_asistencia', $cohorte->criterio_asistencia) }}" class="nm-input-dark"
                           maxlength="255" placeholder="Ej: sesiones sincrónicas con registro" {!! $campo('criterio_asistencia') !!}>
                    @error('criterio_asistencia')<p class="campo-error" id="error-criterio_asistencia">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <input type="hidden" name="contenidos_a_medida" value="0">
                    <label for="contenidos_a_medida" class="flex items-start gap-3 cursor-pointer">
                        <input type="checkbox" name="contenidos_a_medida" id="contenidos_a_medida" value="1"
                               class="mt-0.5 w-4 h-4 rounded border-slate-600 bg-slate-900 accent-cyan-500"
                               @checked((bool) old('contenidos_a_medida', $cohorte->contenidos_a_medida))>
                        <span>
                            <span class="block text-sm text-slate-200">Contenidos a medida</span>
                            <span class="block text-xs text-slate-500 mt-0.5">La edición adapta el programa a la empresa cliente.</span>
                        </span>
                    </label>
                </div>
            </div>
        </section>

        {{-- ── SENCE ── --}}
        <section class="panel p-5" aria-labelledby="sence-titulo" id="seccion-sence">
            <h2 id="sence-titulo" class="text-sm font-semibold text-white">Franquicia SENCE</h2>
            <p id="aviso-sence-form" class="mt-2 flex items-start gap-2 text-sm text-amber-200 {{ $empresasSence->contains((string) $empresaElegida) ? '' : 'hidden' }}">
                <x-icon name="exclamation-triangle" class="w-4 h-4 mt-0.5 shrink-0 text-amber-300" />
                <span>La empresa usa la franquicia SENCE. Puedes guardar la cohorte sin estos datos, pero antes de iniciarla deberás completarlos o confirmar que la inicias igualmente.</span>
            </p>
            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="codigo_sence" class="block text-xs font-medium text-slate-400 mb-1.5">Código SENCE del curso</label>
                    <input type="text" name="codigo_sence" id="codigo_sence" value="{{ old('codigo_sence', $cohorte->codigo_sence) }}" class="nm-input-dark tabular-nums"
                           maxlength="255" autocomplete="off" {!! $campo('codigo_sence') !!}>
                    @error('codigo_sence')<p class="campo-error" id="error-codigo_sence">{{ $message }}</p>@else
                        <p class="campo-ayuda" id="ayuda-codigo-sence">Código del curso registrado en SENCE.</p>
                    @enderror
                </div>
                <div>
                    <label for="folio_accion_sence" class="block text-xs font-medium text-slate-400 mb-1.5">Folio de la acción de capacitación</label>
                    <input type="text" name="folio_accion_sence" id="folio_accion_sence" value="{{ old('folio_accion_sence', $cohorte->folio_accion_sence) }}" class="nm-input-dark tabular-nums"
                           maxlength="255" autocomplete="off" {!! $campo('folio_accion_sence') !!}>
                    @error('folio_accion_sence')<p class="campo-error" id="error-folio_accion_sence">{{ $message }}</p>@else<p class="campo-ayuda">Lo entrega SENCE al comunicar la acción.</p>@enderror
                </div>
            </div>
        </section>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <a href="{{ $editando ? route('cohortes.show', $cohorte) : route('cohortes.index') }}" class="btn-sec admin-focus">Cancelar</a>
            <button type="submit" class="btn-pri admin-focus" id="cohorte-guardar">{{ $editando ? 'Guardar cambios' : 'Registrar cohorte' }}</button>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script>
    (function () {
        // Aviso SENCE según la empresa elegida (la regla real se aplica al iniciar la cohorte)
        const conSence = @json($empresasSence);
        const empresa = document.getElementById('empresa_id');
        const aviso = document.getElementById('aviso-sence-form');
        empresa?.addEventListener('change', () => aviso?.classList.toggle('hidden', !conSence.includes(empresa.value)));

        // Sugerencia: código SENCE del programa elegido
        const programa = document.getElementById('programa_id');
        const ayuda = document.getElementById('ayuda-codigo-sence');
        const sugerir = () => {
            const codigo = programa?.selectedOptions[0]?.dataset.codigoSence;
            if (ayuda) ayuda.textContent = codigo ? `El programa tiene el código SENCE ${codigo}.` : 'Código del curso registrado en SENCE.';
        };
        programa?.addEventListener('change', sugerir);
        sugerir();
    })();
</script>
@endsection
