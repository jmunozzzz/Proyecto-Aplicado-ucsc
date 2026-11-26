@extends('layouts.admin')

@php
    $editando = $vinculo->exists;
    $titulo = $editando ? 'Editar vínculo laboral' : 'Vincular persona';
    $invalido = fn (string $c) => $errors->has($c) ? 'aria-invalid=true aria-describedby=error-' . $c : '';
@endphp

@section('title', $titulo . ' · ' . $empresa->razon_social)
@section('page_title', $titulo)

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Empresas', 'url' => route('empresas.index')],
        ['label' => $empresa->razon_social, 'url' => route('empresas.show', $empresa)],
        ['label' => $editando ? 'Vínculo laboral' : 'Vincular persona'],
    ]" />
@endsection

@section('styles')
    @include('empresas._estilos')
@endsection

@section('content')
<div class="space-y-6 max-w-3xl">
    <div class="min-w-0">
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">{{ $titulo }}</h1>
        <p class="text-sm text-slate-400 mt-1">{{ $empresa->razon_social }} · el vínculo queda en el historial laboral de la persona.</p>
    </div>

    @if (! $persona)
        {{-- ── Paso 1: buscar a la persona ── --}}
        <section class="panel p-5" aria-labelledby="buscar-titulo">
            <h2 id="buscar-titulo" class="text-sm font-semibold text-white">1. Busca a la persona</h2>
            <form method="GET" action="{{ route('empresas.personas.create', $empresa) }}" role="search" class="mt-4 flex flex-col sm:flex-row gap-2">
                <label for="q" class="sr-only">Nombre, apellido, correo o documento</label>
                <div class="relative flex-1">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-500" />
                    <input type="search" name="q" id="q" value="{{ $busqueda }}" minlength="2" class="nm-input-dark !pl-9"
                           placeholder="Nombre, apellido, correo o documento…" autocomplete="off" autofocus>
                </div>
                <button type="submit" class="btn-sec admin-focus">Buscar</button>
            </form>

            @if (mb_strlen($busqueda) >= 2)
                @if ($resultados->isEmpty())
                    <p class="mt-4 text-sm text-slate-400" role="status">
                        No encontramos personas con «{{ $busqueda }}». Solo se pueden vincular personas ya registradas en
                        @can('view-personas')<a href="{{ route('personas.index') }}" class="text-cyan-300 hover:text-cyan-200">Personas / Alumnos</a>@else Personas / Alumnos @endcan.
                    </p>
                @else
                    <ul class="mt-4 divide-y divide-slate-800" aria-label="Resultados de la búsqueda">
                        @foreach ($resultados as $p)
                            <li class="py-3 flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-4">
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-medium text-white">{{ $p->nombres }} {{ $p->apellidos }}</p>
                                    <p class="text-xs text-slate-400 break-all">{{ $p->email }}@if ($p->numero_documento) · {{ $p->numero_documento }}@endif</p>
                                </div>
                                @if (in_array($p->id, $vigentes, true))
                                    <span class="text-xs text-slate-400">Ya vinculada</span>
                                @else
                                    <a href="{{ route('empresas.personas.create', [$empresa, 'persona' => $p->id]) }}" class="enlace-accion admin-focus"
                                       aria-label="Elegir a {{ $p->nombres }} {{ $p->apellidos }}">Elegir</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($resultados->count() === 20)
                        <p class="mt-2 text-xs text-slate-500">Se muestran los primeros 20 resultados. Precisa la búsqueda si no aparece.</p>
                    @endif
                @endif
            @endif
        </section>
    @else
        {{-- ── Paso 2: datos del cargo ── --}}
        @if ($errors->any())
            <div class="panel p-4 border-rose-500/30 text-sm text-rose-300" role="alert">
                Revisa {{ $errors->count() === 1 ? 'el campo marcado' : 'los ' . $errors->count() . ' campos marcados' }} antes de guardar.
            </div>
        @endif

        <form method="POST" action="{{ $editando ? route('empresas.personas.update', [$empresa, $vinculo]) : route('empresas.personas.store', $empresa) }}"
              class="space-y-6" novalidate id="vinculo-form">
            @csrf
            @if ($editando) @method('PATCH') @else <input type="hidden" name="persona_id" value="{{ $persona->id }}"> @endif

            <section class="panel p-5" aria-labelledby="cargo-titulo">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 id="cargo-titulo" class="text-sm font-semibold text-white">{{ $editando ? 'Cargo' : '2. Cargo en la empresa' }}</h2>
                        <p class="mt-1 text-sm text-slate-300">{{ $persona->nombres }} {{ $persona->apellidos }} <span class="text-slate-500">· {{ $persona->email }}</span></p>
                    </div>
                    @unless ($editando)
                        <a href="{{ route('empresas.personas.create', $empresa) }}" class="enlace-accion admin-focus">Elegir otra persona</a>
                    @endunless
                </div>
                @error('persona_id')<p class="campo-error">{{ $message }}</p>@enderror

                <div class="mt-4 grid sm:grid-cols-2 gap-4">
                    <div>
                        <label for="cargo" class="block text-xs font-medium text-slate-400 mb-1.5">Cargo <span class="text-rose-300">*</span></label>
                        <input type="text" name="cargo" id="cargo" maxlength="255" class="nm-input-dark" required
                               value="{{ old('cargo', $vinculo->cargo) }}" {!! $invalido('cargo') !!}>
                        @error('cargo')<p class="campo-error" id="error-cargo">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="area" class="block text-xs font-medium text-slate-400 mb-1.5">Área <span class="text-rose-300">*</span></label>
                        <input type="text" name="area" id="area" maxlength="255" class="nm-input-dark" required
                               value="{{ old('area', $vinculo->area) }}" placeholder="Ej: Operaciones" {!! $invalido('area') !!}>
                        @error('area')<p class="campo-error" id="error-area">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="nivel_jerarquico" class="block text-xs font-medium text-slate-400 mb-1.5">Nivel jerárquico <span class="text-rose-300">*</span></label>
                        <select name="nivel_jerarquico" id="nivel_jerarquico" class="nm-input-dark" required {!! $invalido('nivel_jerarquico') !!}>
                            <option value="">Selecciona…</option>
                            @foreach (\App\Models\HistorialLaboral::NIVELES as $clave => $etiqueta)
                                <option value="{{ $clave }}" @selected(old('nivel_jerarquico', $vinculo->nivel_jerarquico) === $clave)>{{ $etiqueta }}</option>
                            @endforeach
                        </select>
                        @error('nivel_jerarquico')<p class="campo-error" id="error-nivel_jerarquico">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="personas_a_cargo" class="block text-xs font-medium text-slate-400 mb-1.5">Personas a cargo <span class="text-rose-300">*</span></label>
                        <input type="number" name="personas_a_cargo" id="personas_a_cargo" min="0" step="1" class="nm-input-dark tabular-nums" required
                               value="{{ old('personas_a_cargo', $vinculo->personas_a_cargo) }}" {!! $invalido('personas_a_cargo') !!}>
                        @error('personas_a_cargo')<p class="campo-error" id="error-personas_a_cargo">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="fecha_inicio" class="block text-xs font-medium text-slate-400 mb-1.5">Desde <span class="text-rose-300">*</span></label>
                        <input type="date" name="fecha_inicio" id="fecha_inicio" class="nm-input-dark" required
                               value="{{ old('fecha_inicio', $vinculo->fecha_inicio?->format('Y-m-d')) }}" {!! $invalido('fecha_inicio') !!}>
                        @error('fecha_inicio')<p class="campo-error" id="error-fecha_inicio">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="fecha_fin" class="block text-xs font-medium text-slate-400 mb-1.5">Hasta</label>
                        <input type="date" name="fecha_fin" id="fecha_fin" class="nm-input-dark"
                               value="{{ old('fecha_fin', $vinculo->fecha_fin?->format('Y-m-d')) }}" {!! $invalido('fecha_fin') !!}>
                        @error('fecha_fin')<p class="campo-error" id="error-fecha_fin">{{ $message }}</p>@else<p class="campo-ayuda">Vacío si sigue trabajando en la empresa.</p>@enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="centro_costo" class="block text-xs font-medium text-slate-400 mb-1.5">Centro de costo</label>
                        <input type="text" name="centro_costo" id="centro_costo" maxlength="255" class="nm-input-dark"
                               value="{{ old('centro_costo', $vinculo->centro_costo) }}" {!! $invalido('centro_costo') !!}>
                        @error('centro_costo')<p class="campo-error" id="error-centro_costo">{{ $message }}</p>@enderror
                    </div>
                </div>
            </section>

            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                <a href="{{ route('empresas.show', $empresa) }}#personas-empresa" class="btn-sec admin-focus">Cancelar</a>
                <button type="submit" class="btn-pri admin-focus">{{ $editando ? 'Guardar cambios' : 'Vincular persona' }}</button>
            </div>
        </form>
    @endif
</div>
@endsection
