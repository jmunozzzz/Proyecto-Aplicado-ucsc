@extends('evaluacion._layout')

@php $token = request()->route('token'); @endphp

@section('titulo', 'Revisar y enviar · ' . $cuestionario->titulo)

@section('contenido')
    <h1 class="font-jakarta text-xl font-bold text-slate-900">Revisa antes de enviar</h1>

    @error('enviar')
        <p class="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700 ring-1 ring-rose-200" role="alert">{{ $message }}</p>
    @enderror

    @if ($faltan > 0)
        <p class="mt-2 text-slate-600">
            Te {{ $faltan === 1 ? 'falta 1 pregunta' : "faltan {$faltan} preguntas" }}. Respóndelas para poder enviar.
        </p>
    @else
        <p class="mt-2 text-slate-600">Respondiste todas las preguntas. Puedes volver a cualquiera para cambiar tu respuesta antes de enviar.</p>
    @endif

    <ol class="mt-5 divide-y divide-slate-200 rounded-xl ring-1 ring-slate-200">
        @foreach ($preguntas as $pregunta)
            @php $lista = in_array((int) $pregunta->id, $respondidas, true); @endphp
            <li>
                <a href="{{ route('evaluacion.pregunta', ['token' => $token, 'numero' => $loop->iteration]) }}"
                   class="foco flex items-center gap-3 px-4 py-3 text-sm hover:bg-slate-50">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold
                                 {{ $lista ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">{{ $loop->iteration }}</span>
                    <span class="min-w-0 flex-1 truncate text-slate-700">{{ $pregunta->enunciado }}</span>
                    <span class="shrink-0 text-xs font-medium {{ $lista ? 'text-emerald-700' : 'text-amber-700' }}">{{ $lista ? 'Respondida' : 'Sin responder' }}</span>
                </a>
            </li>
        @endforeach
    </ol>

    <div class="mt-6 rounded-xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200">
        <strong>Tienes un solo intento.</strong> Al enviar ya no podrás cambiar tus respuestas.
    </div>

    <form method="POST" action="{{ route('evaluacion.enviar', ['token' => $token]) }}" class="mt-5"
          onsubmit="return confirm('¿Enviar tus respuestas? No podrás cambiarlas después.');">
        @csrf
        <button type="submit" class="btn-principal foco" @disabled($faltan > 0)>Enviar respuestas</button>
    </form>
@endsection
