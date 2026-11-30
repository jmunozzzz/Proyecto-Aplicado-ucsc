@extends('evaluacion._layout')

@php
    $token = request()->route('token');
    $letras = range('A', 'Z');
    $esUltima = $numero === $totalPreguntas;
@endphp

@section('titulo', 'Pregunta ' . $numero . ' · ' . $cuestionario->titulo)

@section('contenido')
    <div class="flex items-center justify-between text-xs font-medium text-slate-500">
        <span>Pregunta {{ $numero }} de {{ $totalPreguntas }}</span>
        <span>{{ $respondidas }} respondidas</span>
    </div>
    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200" role="progressbar" aria-label="Avance"
         aria-valuemin="0" aria-valuemax="{{ $totalPreguntas }}" aria-valuenow="{{ $numero }}">
        <div class="h-full rounded-full bg-cyan-600" style="width: {{ round($numero / $totalPreguntas * 100) }}%"></div>
    </div>

    <form method="POST" action="{{ route('evaluacion.responder', ['token' => $token, 'numero' => $numero]) }}" class="mt-6">
        @csrf
        <fieldset>
            <legend class="font-jakarta text-lg font-semibold leading-snug text-slate-900 whitespace-pre-line">{{ $pregunta->enunciado }}</legend>

            @error('alternativa')
                <p class="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700 ring-1 ring-rose-200" role="alert" id="error-alternativa">{{ $message }}</p>
            @enderror

            <div class="mt-5 space-y-3">
                @foreach ($pregunta->alternativas as $alternativa)
                    <label class="opcion">
                        <input type="radio" name="alternativa" value="{{ $alternativa->id }}" @checked((int) $elegida === $alternativa->id)
                               @error('alternativa') aria-describedby="error-alternativa" @enderror>
                        <span>
                            @if ($pregunta->tipo === \App\Models\CuestionarioPregunta::TIPO_ALTERNATIVA_UNICA)
                                <strong class="mr-1 font-semibold text-slate-500">{{ $letras[$loop->index] }}.</strong>
                            @endif
                            {{ $alternativa->texto }}
                        </span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="mt-7 grid gap-3 {{ $numero > 1 ? 'grid-cols-[auto_1fr]' : '' }}">
            {{-- «Siguiente» va primero en el código para que Enter avance; se muestra a la derecha --}}
            <button type="submit" name="accion" value="siguiente" class="btn-principal foco order-2">{{ $esUltima ? 'Revisar y enviar' : 'Siguiente' }}</button>
            @if ($numero > 1)
                <button type="submit" name="accion" value="anterior" class="btn-secundario foco order-1 px-5">Anterior</button>
            @endif
        </div>
    </form>
@endsection
