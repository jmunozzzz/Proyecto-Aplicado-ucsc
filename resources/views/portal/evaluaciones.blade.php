@extends('layouts.portal')

@section('title', 'Evaluaciones')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Evaluaciones</h1>
        <p class="text-sm text-slate-400 mt-1">
            Resultados del equipo de {{ $contexto->empresa->nombreVisible() }} en Evolución Consciente: quizzes de los módulos,
            medición a 90 días y Test de Liderazgo.
        </p>
    </div>

    @include('evaluaciones-ec._cliente')
</div>
@endsection
