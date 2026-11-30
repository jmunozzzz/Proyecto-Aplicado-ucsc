@extends('evaluacion._layout')

@section('titulo', $titulo)

@section('contenido')
    <h1 class="font-jakarta text-xl font-bold text-slate-900">{{ $titulo }}</h1>
    <p class="mt-2 text-slate-600">{{ $mensaje }}</p>

    @if ($renovar)
        <form method="POST" action="{{ route('evaluacion.renovar', ['token' => request()->route('token')]) }}" class="mt-6">
            @csrf
            <button type="submit" class="btn-principal foco">Enviarme un enlace nuevo</button>
        </form>
    @endif
@endsection
