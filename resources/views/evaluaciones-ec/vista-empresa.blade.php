@extends('layouts.admin')

@section('title', 'Vista de ' . $empresa->nombreVisible() . ' · Evaluaciones EC')
@section('page_title', 'Evaluaciones EC')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Evaluaciones EC', 'url' => route('evaluaciones-ec.panel')],
        ['label' => 'Vista de ' . $empresa->nombreVisible()],
    ]" />
@endsection

@section('styles')
    @include('empresas._estilos')
@endsection

@section('content')
<div class="space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-4">
        <div class="max-w-3xl">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Evaluaciones · {{ $empresa->nombreVisible() }}</h1>
            <p class="text-sm text-slate-400 mt-1">Así ve esta empresa la sección «Evaluaciones» de su Portal de RRHH.</p>
        </div>
        <form method="GET" action="{{ route('evaluaciones-ec.vista-empresa', $empresa) }}" class="flex items-end gap-2" id="cambiar-empresa">
            <div>
                <label for="empresa-vista" class="block text-xs text-slate-400 mb-1">Empresa</label>
                <select id="empresa-vista" class="nm-input-dark min-w-[14rem]"
                        onchange="window.location = this.value">
                    @foreach ($empresas as $e)
                        <option value="{{ route('evaluaciones-ec.vista-empresa', $e) }}" @selected($e->id === $empresa->id)>{{ $e->nombreVisible() }}</option>
                    @endforeach
                </select>
            </div>
        </form>
    </div>

    @include('evaluaciones-ec._tabs')

    <div class="panel p-4 border-cyan-500/30 text-sm text-cyan-100 flex items-start gap-3" id="aviso-vista-previa">
        <x-icon name="eye" class="w-5 h-5 text-cyan-300 shrink-0" />
        <span>
            Vista previa. Incluye a sus colaboradores (licencia o vínculo laboral vigente) y los resultados cuyo texto «Empresa»
            de la planilla está asociado a esta empresa en <a href="{{ route('evaluaciones-ec.index') }}#empresas-planilla" class="underline hover:text-white">Datos y sincronización</a>.
        </span>
    </div>

    @include('evaluaciones-ec._cliente')
</div>
@endsection
