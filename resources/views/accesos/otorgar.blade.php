@extends('layouts.admin')

@section('title', 'Dar acceso')
@section('page_title', 'Gestión de accesos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Gestión de accesos', 'url' => route('accesos.index')],
        ['label' => 'Dar acceso'],
    ]" />
@endsection

@section('styles')
    @include('accesos._estilos')
@endsection

@section('content')
<div class="max-w-3xl space-y-6">

    <div>
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Dar acceso a un curso</h1>
        <p class="text-sm text-slate-400 mt-1">Matricula a una persona en un curso de Systeme.io sin licencia de empresa. Si no tiene contacto en Systeme.io, se crea con su correo. No se asignan etiquetas.</p>
    </div>

    @if ($errors->any())
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-100" role="alert" id="errores-otorgar">
            <ul class="space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ── 1. Persona ── --}}
    <section class="panel p-5 space-y-4" aria-labelledby="paso-persona">
        <h2 id="paso-persona" class="text-base font-semibold text-white">1. Persona</h2>

        @if ($elegida)
            <div class="flex items-start justify-between gap-3" data-persona-elegida="{{ $elegida->id }}">
                <div>
                    <p class="font-semibold text-white">{{ $elegida->nombre_completo }}</p>
                    <p class="text-sm text-slate-400">{{ $elegida->email }}</p>
                    <p class="text-xs text-slate-500 mt-1">
                        {{ $elegida->id_systeme_contacto ? 'Ya tiene contacto en Systeme.io.' : 'No tiene contacto en Systeme.io: se creará con este correo.' }}
                    </p>
                    @if ($elegida->bloqueada_en)
                        <p class="text-xs text-rose-300 mt-1">Tiene el tratamiento de datos bloqueado: no se le puede dar acceso.</p>
                    @endif
                </div>
                <a href="{{ route('accesos.otorgar') }}" class="enlace-accion admin-focus shrink-0">Cambiar</a>
            </div>
        @else
            <form method="GET" action="{{ route('accesos.otorgar') }}" role="search" aria-label="Buscar persona" class="flex gap-2">
                @if (request('programa'))
                    <input type="hidden" name="programa" value="{{ request('programa') }}">
                @endif
                <label for="buscar-persona" class="sr-only">Buscar por nombre o correo</label>
                <input id="buscar-persona" type="search" name="q" value="{{ $texto }}" minlength="2" autocomplete="off"
                       placeholder="Buscar por nombre o correo…" class="nm-input-dark flex-1">
                <button type="submit" class="btn-sec admin-focus">Buscar</button>
            </form>

            @if (mb_strlen($texto) >= 2)
                @if ($personas->isEmpty())
                    <p class="text-sm text-slate-400" role="status">No hay personas que coincidan con «{{ $texto }}».</p>
                @else
                    <ul class="divide-y divide-slate-800 rounded-lg border border-slate-800" aria-label="Personas encontradas">
                        @foreach ($personas as $p)
                            <li class="flex items-center justify-between gap-3 px-4 py-3" data-persona="{{ $p->id }}">
                                <div class="min-w-0">
                                    <p class="text-slate-100">{{ $p->nombre_completo }}</p>
                                    <p class="text-xs text-slate-400 truncate">{{ $p->email }}</p>
                                </div>
                                <a href="{{ route('accesos.otorgar', array_filter(['persona' => $p->id, 'programa' => request('programa')])) }}"
                                   class="enlace-accion admin-focus shrink-0">Elegir</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endif
        @endif
    </section>

    {{-- ── 2. Curso, motivo y confirmación ── --}}
    @if ($elegida)
        <form method="POST" action="{{ route('accesos.otorgar.store') }}" class="panel p-5 space-y-5" id="form-otorgar">
            <h2 class="text-base font-semibold text-white">2. Curso y motivo</h2>

            <div>
                <label for="programa_id" class="block text-xs font-medium text-slate-300 mb-1.5">Curso</label>
                <select id="programa_id" name="programa_id" class="nm-input-dark" required>
                    <option value="">— Elige el curso —</option>
                    @foreach ($programas as $programa)
                        <option value="{{ $programa->id }}" @selected((string) old('programa_id', request('programa')) === (string) $programa->id)>{{ $programa->nombre }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-slate-500 mt-1">Solo cursos sincronizados con Systeme.io.</p>
            </div>

            <div>
                <label for="motivo" class="block text-xs font-medium text-slate-300 mb-1.5">Motivo</label>
                <textarea id="motivo" name="motivo" rows="3" maxlength="1000" required class="nm-input-dark !h-auto py-2"
                          placeholder="Ej.: pago por transferencia confirmado el 02/12, beca, reposición de acceso…">{{ old('motivo') }}</textarea>
            </div>

            <label class="flex items-start gap-3 text-sm text-amber-100 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3">
                <input type="checkbox" name="confirmar" value="1" class="mt-0.5" @checked(old('confirmar')) required>
                <span>Entiendo que esto matricula a la persona en la <strong>cuenta real</strong> de Systeme.io.</span>
            </label>

            <div class="flex justify-end gap-2 pt-2 border-t border-slate-800/80">
                <a href="{{ route('accesos.index') }}" class="btn-sec admin-focus">Volver</a>
                <button type="submit" class="btn-pri admin-focus">Dar acceso</button>
            </div>
            @csrf
            <input type="hidden" name="persona_id" value="{{ $elegida->id }}">
        </form>
    @endif
</div>
@endsection
