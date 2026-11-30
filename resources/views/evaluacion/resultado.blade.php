@extends('evaluacion._layout')

@php
    $nota = (float) $intento->nota;
    $volverAlCurso = $cuestionario->modulo->programa->url_publica;
@endphp

@section('titulo', 'Resultado · ' . $cuestionario->titulo)

@section('contenido')
    <div class="text-center">
        <p class="text-sm font-medium text-slate-500">Tu nota</p>
        <p class="mt-1 font-jakarta text-6xl font-bold {{ $intento->aprobado ? 'text-emerald-600' : 'text-rose-600' }}">
            {{ \App\Services\Cuestionarios\EscalaNota::formato($nota) }}
        </p>
        <p class="mt-3 inline-flex items-center gap-2 rounded-full px-4 py-1.5 text-sm font-semibold
                  {{ $intento->aprobado ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-rose-50 text-rose-700 ring-1 ring-rose-200' }}">
            {{ $intento->aprobado ? 'Aprobado' : 'No aprobado' }}
        </p>
        <p class="mt-4 text-sm text-slate-600">
            {{ $intento->puntaje }} de {{ $intento->puntaje_total }} puntos · {{ number_format($intento->logroPct(), 1, ',', '') }} % de logro
        </p>
        <p class="mt-1 text-xs text-slate-500">Enviado el {{ $intento->respondido_en->timezone('America/Santiago')->format('d-m-Y \a \l\a\s H:i') }}</p>
    </div>

    <p class="mt-6 rounded-xl bg-slate-50 p-4 text-sm text-slate-700 ring-1 ring-slate-200">
        @if ($intento->aprobado)
            ¡Bien hecho! Tu resultado quedó registrado. Puedes seguir con el próximo módulo.
        @else
            Tu resultado quedó registrado. Te recomendamos repasar el módulo antes de seguir con el próximo.
        @endif
    </p>

    @if ($volverAlCurso)
        <a href="{{ $volverAlCurso }}" class="btn-principal foco mt-6">Volver al curso</a>
    @endif
@endsection
