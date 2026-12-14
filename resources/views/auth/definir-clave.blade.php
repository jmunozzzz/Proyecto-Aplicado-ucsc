@extends('auth._layout')

@section('titulo', $titulo)

@section('contenido')
    <h1 class="font-jakarta text-2xl font-bold text-white">{{ $titulo }}</h1>
    <p class="mt-2 text-sm text-slate-400">{{ $intro }}</p>
    @if ($email)
        <p class="mt-1 text-xs text-slate-500">Usuario: {{ $email }}</p>
    @endif

    <form method="POST" action="{{ $accion }}" class="mt-6 space-y-4" novalidate>
        @csrf
        <div>
            <label for="password" class="block text-sm font-medium text-slate-300 mb-1.5">Contraseña</label>
            <input type="password" name="password" id="password" class="nm-field" autocomplete="new-password" required minlength="10"
                   @error('password') aria-invalid="true" aria-describedby="error-password" @enderror>
            <p class="mt-1.5 text-xs text-slate-500">Al menos 10 caracteres, con letras y números.</p>
            @error('password')<p class="mt-1.5 text-sm text-rose-300" id="error-password" role="alert">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password_confirmation" class="block text-sm font-medium text-slate-300 mb-1.5">Repite la contraseña</label>
            <input type="password" name="password_confirmation" id="password_confirmation" class="nm-field" autocomplete="new-password" required>
        </div>
        <button type="submit" class="focus-ring w-full rounded-xl bg-nm-cyan hover:bg-cyan-400 transition-colors py-3 font-semibold text-white">{{ $boton }}</button>
    </form>
@endsection

@section('pie')
    <p class="mt-6 text-xs text-slate-500 text-center">{{ $vigencia }}</p>
@endsection
