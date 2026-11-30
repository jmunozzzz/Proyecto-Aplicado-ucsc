@extends('layouts.admin')

@php
    $rutaModulo = ['programa' => $programa, 'modulo' => $modulo];
    $letras = range('A', 'Z');
@endphp

@section('title', 'Vista previa · ' . $cuestionario->titulo)
@section('page_title', 'Programas / Cursos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Programas / Cursos', 'url' => route('programas.index')],
        ['label' => $programa->nombre, 'url' => route('programas.show', $programa)],
        ['label' => 'Cuestionario del módulo ' . $modulo->orden, 'url' => route('programas.cuestionario.show', $rutaModulo)],
        ['label' => 'Vista previa'],
    ]" />
@endsection

@section('styles')
    @include('cuestionarios._estilos')
    <style>
        .previa { max-width: 28rem; margin: 0 auto; background: #f8fafc; color: #0f172a; border-radius: 1.25rem; overflow: hidden;
            box-shadow: 0 0 0 1px rgba(148, 163, 184, .25), 0 20px 50px rgba(0, 0, 0, .35); font-family: 'Inter', sans-serif; }
        .previa-cabecera { background: #0f172a; color: #fff; padding: 1.25rem 1.25rem 1rem; }
        .previa-opcion { display: flex; align-items: flex-start; gap: .65rem; padding: .7rem .85rem; border: 1px solid #cbd5e1; border-radius: .75rem;
            background: #fff; font-size: .9375rem; cursor: pointer; }
        .previa-opcion:has(input:checked) { border-color: #0891b2; background: #ecfeff; }
        .previa-opcion.correcta { border-color: #10b981; background: #ecfdf5; }
        .previa-opcion input { margin-top: .2rem; accent-color: #0891b2; }
    </style>
@endsection

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Vista previa</h1>
            <p class="text-sm text-slate-400 mt-1">Así verá el trabajador el cuestionario en su celular. Aquí no se guarda nada.</p>
        </div>
        <div class="flex flex-wrap gap-2.5">
            @if ($correctas)
                <a href="{{ route('programas.cuestionario.vista-previa', $rutaModulo) }}" class="btn-sec admin-focus">Ocultar respuestas correctas</a>
            @else
                <a href="{{ route('programas.cuestionario.vista-previa', $rutaModulo + ['correctas' => 1]) }}" class="btn-sec admin-focus">
                    <x-icon name="check-circle" class="w-4 h-4" /> Mostrar respuestas correctas
                </a>
            @endif
            <a href="{{ route('programas.cuestionario.show', $rutaModulo) }}" class="btn-sec admin-focus">
                <x-icon name="arrow-left" class="w-4 h-4" /> Volver al cuestionario
            </a>
        </div>
    </div>

    <div class="previa">
        <div class="previa-cabecera">
            <p class="text-xs text-cyan-300 font-medium">{{ $programa->nombre }} · Módulo {{ $modulo->orden }}</p>
            <h2 class="text-lg font-semibold mt-1">{{ $cuestionario->titulo }}</h2>
            <p class="text-xs text-slate-300 mt-2">
                {{ $cuestionario->preguntas->count() }} {{ $cuestionario->preguntas->count() === 1 ? 'pregunta' : 'preguntas' }} · Un solo intento · Nota de 1,0 a 7,0
            </p>
        </div>

        <div class="p-5 space-y-6">
            @if ($cuestionario->instrucciones)
                <p class="text-sm text-slate-600 whitespace-pre-line">{{ $cuestionario->instrucciones }}</p>
            @endif

            @forelse ($cuestionario->preguntas as $pregunta)
                <fieldset>
                    <legend class="text-sm font-semibold text-slate-900">
                        <span class="text-slate-500 font-medium">{{ $loop->iteration }}.</span> {{ $pregunta->enunciado }}
                    </legend>
                    <div class="mt-3 space-y-2">
                        @foreach ($pregunta->alternativas as $alternativa)
                            <label class="previa-opcion {{ $correctas && $alternativa->es_correcta ? 'correcta' : '' }}">
                                <input type="radio" name="p{{ $pregunta->id }}" value="{{ $alternativa->id }}">
                                <span>
                                    @if ($pregunta->tipo === \App\Models\CuestionarioPregunta::TIPO_ALTERNATIVA_UNICA)
                                        <strong class="font-semibold text-slate-500 mr-1">{{ $letras[$loop->index] }}.</strong>
                                    @endif
                                    {{ $alternativa->texto }}
                                    @if ($correctas && $alternativa->es_correcta)
                                        <span class="block text-xs font-medium text-emerald-700 mt-0.5">Respuesta correcta</span>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @empty
                <p class="text-sm text-slate-500 text-center py-6">Este cuestionario aún no tiene preguntas.</p>
            @endforelse

            <button type="button" disabled class="w-full rounded-xl bg-cyan-700 text-white text-sm font-semibold py-3 opacity-60 cursor-not-allowed"
                    title="En la vista previa no se envían respuestas">
                Enviar respuestas
            </button>
        </div>
    </div>
</div>
@endsection
