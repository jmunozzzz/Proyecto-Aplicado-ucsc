@extends('layouts.admin')

@section('title', 'Editar contacto · ' . $empresa->razon_social)
@section('page_title', 'Editar contacto')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Empresas', 'url' => route('empresas.index')],
        ['label' => $empresa->razon_social, 'url' => route('empresas.show', $empresa)],
        ['label' => 'Contacto'],
    ]" />
@endsection

@section('styles')
    @include('empresas._estilos')
@endsection

@section('content')
<div class="space-y-6 max-w-3xl">
    <div class="min-w-0">
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight">Editar contacto</h1>
        <p class="text-sm text-slate-400 mt-1">{{ $empresa->razon_social }}</p>
    </div>

    <form method="POST" action="{{ route('empresas.contactos.update', [$empresa, $contacto]) }}" class="space-y-6" novalidate id="contacto-form">
        @csrf
        @method('PATCH')
        <section class="panel p-5" aria-label="Datos del contacto">
            <div class="grid sm:grid-cols-2 gap-4">
                @foreach ([
                    ['nombre', 'Nombre', 'text', 'name'],
                    ['cargo', 'Cargo', 'text', 'organization-title'],
                    ['email', 'Correo', 'email', 'email'],
                    ['telefono', 'Teléfono', 'tel', 'tel'],
                ] as [$campo, $etiqueta, $tipo, $auto])
                    <div>
                        <label for="{{ $campo }}" class="block text-xs font-medium text-slate-400 mb-1.5">{{ $etiqueta }} <span class="text-rose-300">*</span></label>
                        <input type="{{ $tipo }}" name="{{ $campo }}" id="{{ $campo }}" class="nm-input-dark" maxlength="255" required autocomplete="{{ $auto }}"
                               value="{{ old($campo, $contacto->{$campo}) }}"
                               @error($campo) aria-invalid="true" aria-describedby="error-{{ $campo }}" @enderror>
                        @error($campo)<p class="campo-error" id="error-{{ $campo }}">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <fieldset class="sm:col-span-2">
                    <legend class="text-xs font-medium text-slate-400 mb-2">Roles en la relación comercial</legend>
                    <div class="flex flex-wrap gap-x-5 gap-y-2">
                        @foreach (\App\Models\ContactoEmpresa::ROLES as $clave => $etiqueta)
                            <label class="inline-flex items-center gap-2 text-sm text-slate-200 cursor-pointer">
                                <input type="checkbox" name="roles[]" value="{{ $clave }}" class="w-4 h-4 accent-cyan-500"
                                       @checked(in_array($clave, (array) old('roles', $roles), true))>
                                {{ $etiqueta }}
                            </label>
                        @endforeach
                    </div>
                    <p class="campo-ayuda">Decisor: aprueba la compra · RR. HH.: coordina participantes · Pagador: recibe facturas · Usuario del portal: verá el avance de sus colaboradores.</p>
                    @error('roles')<p class="campo-error">{{ $message }}</p>@enderror
                    @error('roles.*')<p class="campo-error">{{ $message }}</p>@enderror
                </fieldset>
                <div class="sm:col-span-2">
                    <input type="hidden" name="activo" value="0">
                    <label for="activo" class="inline-flex items-start gap-3 cursor-pointer">
                        <input type="checkbox" name="activo" id="activo" value="1" class="mt-0.5 w-4 h-4 accent-cyan-500"
                               @checked((bool) old('activo', $contacto->activo))>
                        <span>
                            <span class="block text-sm text-slate-200">Contacto activo</span>
                            <span class="block text-xs text-slate-500 mt-0.5">Desmárcalo si la persona ya no es el contacto de la empresa. No se borra su registro.</span>
                        </span>
                    </label>
                </div>
            </div>
        </section>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <a href="{{ route('empresas.show', $empresa) }}#contactos-empresa" class="btn-sec admin-focus">Cancelar</a>
            <button type="submit" class="btn-pri admin-focus">Guardar cambios</button>
        </div>
    </form>
</div>
@endsection
