@extends('evaluacion._layout')

@section('titulo', $cuestionario->titulo)

@section('contenido')
    <h1 class="font-jakarta text-xl font-bold text-slate-900">Hola, {{ $intento->persona->nombres }}</h1>

    @if ($respondidas > 0)
        <p class="mt-2 text-slate-600">Ya respondiste {{ $respondidas }} de {{ $totalPreguntas }} preguntas. Puedes seguir donde quedaste.</p>
    @else
        <p class="mt-2 text-slate-600">Esta es la evaluación del módulo que completaste.</p>
    @endif

    @if ($cuestionario->instrucciones)
        <div class="mt-5 rounded-xl bg-slate-50 p-4 text-sm text-slate-700 ring-1 ring-slate-200 whitespace-pre-line">{{ $cuestionario->instrucciones }}</div>
    @endif

    <ul class="mt-5 space-y-2.5 text-sm text-slate-700">
        <li class="flex gap-2.5"><span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-cyan-600" aria-hidden="true"></span> {{ $totalPreguntas }} {{ $totalPreguntas === 1 ? 'pregunta' : 'preguntas' }}, de a una por pantalla.</li>
        <li class="flex gap-2.5"><span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-cyan-600" aria-hidden="true"></span> <span><strong>Un solo intento.</strong> Tus respuestas se guardan solas: puedes cerrar la página y volver con este enlace hasta que las envíes.</span></li>
        <li class="flex gap-2.5"><span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-cyan-600" aria-hidden="true"></span> Nota de 1,0 a 7,0. Apruebas con 4,0, que equivale al {{ (int) $cuestionario->exigencia_pct }} % de logro.</li>
        <li class="flex gap-2.5"><span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-cyan-600" aria-hidden="true"></span> Tu empresa verá solo tu nota y si aprobaste, no tus respuestas.</li>
        <li class="flex gap-2.5"><span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-cyan-600" aria-hidden="true"></span> Tienes plazo hasta el {{ $intento->vence_en->timezone('America/Santiago')->format('d-m-Y') }}.</li>
    </ul>

    <form method="POST" action="{{ route('evaluacion.comenzar', ['token' => request()->route('token')]) }}" class="mt-7">
        @csrf
        <button type="submit" class="btn-principal foco">{{ $respondidas > 0 ? 'Continuar' : 'Comenzar' }}</button>
    </form>
@endsection
