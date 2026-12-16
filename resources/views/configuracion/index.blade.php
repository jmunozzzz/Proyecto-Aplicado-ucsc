@extends('layouts.admin')

@section('title', 'Configuración')
@section('page_title', 'Configuración')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Configuración'],
    ]" />
@endsection

@section('styles')
    @include('accesos._estilos')
    <style>
        .estado-ok      { color: #34d399; }
        .estado-aviso   { color: #fbbf24; }
        .estado-error   { color: #f87171; }
        .estado-apagado { color: #94a3b8; }
        .estado-punto { width: .625rem; height: .625rem; border-radius: 9999px; background: currentColor; display: inline-block; flex-shrink: 0; }
    </style>
@endsection

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Estado del sistema</h1>
            <p class="text-sm text-slate-400 mt-1">Integraciones, tareas programadas, colas y correo. Solo consulta: las claves y tokens se configuran en el servidor (.env) y nunca se muestran aquí.</p>
        </div>
        <a href="{{ route('configuracion.index') }}" class="btn-sec admin-focus shrink-0" id="actualizar-estado">
            <x-icon name="arrow-path" class="w-4 h-4" /> Volver a revisar
        </a>
    </div>

    @if ($errors->has('correo'))
        <div class="panel p-4 text-sm text-rose-100" role="alert" id="error-correo">{{ $errors->first('correo') }}</div>
    @endif

    {{-- Resumen --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3" id="resumen-estado">
        @foreach ($estados as $clave => $label)
            <div class="panel p-4">
                <p class="text-xs text-slate-400 flex items-center gap-2"><span class="estado-punto estado-{{ $clave }}" aria-hidden="true"></span>{{ $label }}</p>
                <p class="text-2xl font-semibold text-white tabular-nums mt-1" data-total="{{ $clave }}">{{ $totales[$clave] }}</p>
            </div>
        @endforeach
    </div>
    <p class="text-xs text-slate-500 -mt-3">Revisado el {{ $revisadoEn->local()->format('d/m/Y H:i:s') }}.</p>

    @foreach ($secciones as $claveSeccion => $seccion)
        <section class="panel overflow-hidden" aria-labelledby="seccion-{{ $claveSeccion }}">
            <h2 id="seccion-{{ $claveSeccion }}" class="px-5 py-3.5 border-b border-slate-800 font-semibold text-white">{{ $seccion['titulo'] }}</h2>
            <ul class="divide-y divide-slate-800">
                @foreach ($seccion['revisiones'] as $r)
                    <li class="px-5 py-4 flex flex-col sm:flex-row sm:items-start gap-2 sm:gap-4" data-revision="{{ $r['titulo'] }}" data-estado="{{ $r['estado'] }}">
                        <div class="sm:w-64 shrink-0 flex items-center gap-2.5">
                            <span class="estado-punto estado-{{ $r['estado'] }}" aria-hidden="true"></span>
                            <span class="font-medium text-slate-100">{{ $r['titulo'] }}</span>
                        </div>
                        <div class="flex-1 min-w-0 text-sm">
                            <p class="text-slate-300"><span class="estado-{{ $r['estado'] }} font-medium">{{ $estados[$r['estado']] }}.</span> {{ $r['resumen'] }}</p>
                            @if ($r['detalle'])
                                <p class="text-xs text-slate-400 mt-1">{{ $r['detalle'] }}</p>
                            @endif
                        </div>
                        @if ($r['enlace'])
                            <a href="{{ $r['enlace'] }}" class="text-xs text-nm-cyan hover:text-cyan-300 admin-focus rounded shrink-0 sm:pt-0.5">Ver</a>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($claveSeccion === 'plataforma')
                <form method="POST" action="{{ route('configuracion.correo-prueba') }}" class="px-5 py-4 border-t border-slate-800 flex flex-col sm:flex-row sm:items-center gap-3">
                    @csrf
                    <p class="text-sm text-slate-400 flex-1">
                        Envía un correo de prueba a tu dirección ({{ auth()->user()->email }}) para comprobar que los correos llegan.
                        @if ($sinEnvio)<span class="block text-xs text-amber-300/90 mt-0.5">Con el envío actual quedará en el log, no en tu bandeja.</span>@endif
                    </p>
                    <button type="submit" class="btn-sec admin-focus shrink-0" id="correo-prueba">
                        <x-icon name="envelope" class="w-4 h-4" /> Enviar correo de prueba
                    </button>
                </form>
            @endif
        </section>
    @endforeach
</div>
@endsection
