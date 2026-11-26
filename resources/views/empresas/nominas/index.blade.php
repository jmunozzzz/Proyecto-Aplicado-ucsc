@extends('layouts.admin')

@section('title', 'Nóminas · ' . $empresa->razon_social)
@section('page_title', 'Nóminas')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Empresas', 'url' => route('empresas.index')],
        ['label' => $empresa->razon_social, 'url' => route('empresas.show', $empresa)],
        ['label' => 'Nóminas'],
    ]" />
@endsection

@section('styles')
    @include('empresas._estilos')
@endsection

@section('content')
@php $tz = 'America/Santiago'; @endphp
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Nóminas</h1>
            <p class="text-sm text-slate-400 mt-1">{{ $empresa->razon_social }} · carga masiva de colaboradores en CSV.</p>
        </div>
        <a href="{{ route('empresas.nominas.plantilla', $empresa) }}" class="btn-sec admin-focus shrink-0" id="descargar-plantilla">
            <x-icon name="arrow-down-tray" class="w-4 h-4" /> Descargar plantilla CSV
        </a>
    </div>

    {{-- ── Paso 1: subir ── --}}
    <section class="panel p-5" aria-labelledby="subir-titulo">
        <h2 id="subir-titulo" class="text-sm font-semibold text-white">Cargar una nómina</h2>
        <ol class="mt-2 flex flex-wrap gap-x-6 gap-y-1 text-xs text-slate-400" aria-label="Pasos">
            <li><span class="text-cyan-300 font-medium">1. Subir</span> el CSV</li>
            <li>2. Revisar la vista previa</li>
            <li>3. Confirmar (se procesa en la cola)</li>
        </ol>

        <form method="POST" action="{{ route('empresas.nominas.store', $empresa) }}" enctype="multipart/form-data" class="mt-4 space-y-4" novalidate id="form-nomina">
            @csrf
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="archivo" class="block text-xs font-medium text-slate-400 mb-1.5">Archivo CSV <span class="text-rose-300">*</span></label>
                    <input type="file" name="archivo" id="archivo" accept=".csv,text/csv" class="nm-input-dark !py-1.5 file:mr-3 file:rounded file:border-0 file:bg-slate-700 file:px-3 file:py-1 file:text-sm file:text-slate-100"
                           @error('archivo') aria-invalid="true" aria-describedby="error-archivo" @enderror>
                    <p class="campo-ayuda">UTF-8, separador «;» o «,», hasta {{ \App\Services\Nominas\LectorCsvNomina::MAX_FILAS }} filas y 2 MB.</p>
                    @error('archivo')<p class="campo-error" id="error-archivo">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="cupo_contrato_id" class="block text-xs font-medium text-slate-400 mb-1.5">Imputar licencias a</label>
                    <select name="cupo_contrato_id" id="cupo_contrato_id" class="nm-input-dark">
                        <option value="">Sin licencias (solo registrar colaboradores)</option>
                        @foreach ($cupos as $cupo)
                            <option value="{{ $cupo->id }}" @selected((string) old('cupo_contrato_id') === (string) $cupo->id)>
                                {{ $cupo->programa?->nombre }} · {{ $cupo->disponibles() }} de {{ $cupo->total }} disponibles
                            </option>
                        @endforeach
                    </select>
                    @error('cupo_contrato_id')<p class="campo-error">{{ $message }}</p>@enderror
                    @if ($cupos->isEmpty())
                        <p class="campo-ayuda">No hay cupos vigentes: se crean al ganar una oportunidad.</p>
                    @endif
                </div>
            </div>

            {{-- Declaración de encargo de tratamiento (Ley 21.719) --}}
            <div class="rounded-lg border {{ $errors->has('acepta_declaracion') ? 'border-rose-500/50' : 'border-slate-800' }} p-4">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <p class="text-sm font-medium text-white">{{ $declaracion['titulo'] }}</p>
                    <p class="text-xs text-slate-500">Versión {{ $declaracion['version'] }}@if ($declaracion['es_borrador']) · <span class="text-amber-300">borrador pendiente de validación legal</span>@endif</p>
                </div>
                <div class="mt-2 max-h-48 overflow-y-auto rounded bg-slate-950/50 p-3 text-xs text-slate-300 whitespace-pre-line leading-relaxed" tabindex="0" aria-label="Texto de la declaración">{{ $declaracion['texto'] }}</div>
                <label class="mt-3 flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="acepta_declaracion" value="1" class="mt-0.5 w-4 h-4 accent-cyan-500" @checked(old('acepta_declaracion'))>
                    <span class="text-sm text-slate-200">Declaro, en representación de NeuroManagement y por encargo de {{ $empresa->razon_social }}, que la empresa aceptó esta declaración para los colaboradores de la planilla.</span>
                </label>
                @error('acepta_declaracion')<p class="campo-error">{{ $message }}</p>@enderror
            </div>

            <div class="flex justify-end">
                <button type="submit" class="btn-pri admin-focus">Subir y revisar</button>
            </div>
        </form>
    </section>

    {{-- ── Historial ── --}}
    <section class="panel overflow-hidden" aria-labelledby="historial-titulo">
        <h2 id="historial-titulo" class="px-5 pt-5 text-sm font-semibold text-white">Historial de cargas</h2>
        @if ($cargas->isEmpty())
            <p class="px-5 pb-5 pt-2 text-sm text-slate-400">Aún no se han cargado nóminas para esta empresa.</p>
        @else
            <div class="relative overflow-x-auto mt-2">
                <table class="nm-table" aria-label="Cargas de nómina">
                    <thead>
                        <tr>
                            <th scope="col">Archivo</th>
                            <th scope="col">Licencias</th>
                            <th scope="col">Filas</th>
                            <th scope="col">Estado</th>
                            <th scope="col" class="text-right"><span class="sr-only">Acción</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($cargas as $c)
                            <tr data-carga="{{ $c->id }}">
                                <td class="min-w-[12rem]">
                                    <a href="{{ route('empresas.nominas.show', [$empresa, $c]) }}" class="font-medium text-white hover:text-cyan-200 break-all">{{ $c->nombre_original }}</a>
                                    <p class="text-xs text-slate-400 tabular-nums">#{{ $c->id }} · {{ $c->creada_en->timezone($tz)->format('d/m/Y H:i') }} · {{ $c->subidaPor?->nombreVisible() ?? '—' }}</p>
                                </td>
                                <td class="text-sm">{{ $c->cupo?->programa?->nombre ?? 'Sin licencias' }}</td>
                                <td class="tabular-nums text-sm whitespace-nowrap">
                                    {{ $c->total_filas }} · <span class="text-emerald-300">{{ $c->terminada() && ! $c->enVistaPrevia() ? $c->filas_procesadas . ' procesadas' : $c->filas_validas . ' válidas' }}</span>
                                    @if ($c->tieneErrores()) · <span class="text-rose-300">{{ $c->filas_con_error + $c->filas_fallidas }} con error</span>@endif
                                </td>
                                <td>@include('empresas.nominas._estado', ['carga' => $c])</td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="{{ route('empresas.nominas.show', [$empresa, $c]) }}" class="enlace-accion admin-focus">{{ $c->enVistaPrevia() ? 'Revisar' : 'Ver detalle' }}</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($cargas->hasPages())
                <div class="px-5 py-4 border-t border-slate-800">{{ $cargas->links() }}</div>
            @endif
        @endif
    </section>
</div>
@endsection
