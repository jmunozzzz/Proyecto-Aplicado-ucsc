@extends('auth._layout')

@section('titulo', 'Olvidé mi contraseña')

@section('contenido')
    <h1 class="font-jakarta text-2xl font-bold text-white">Olvidé mi contraseña</h1>
    <p class="mt-2 text-sm text-slate-400">Escribe el correo de tu cuenta y te enviaremos un enlace para elegir una contraseña nueva.</p>

    <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4" novalidate>
        @csrf
        <div>
            <label for="email" class="block text-sm font-medium text-slate-300 mb-1.5">Correo electrónico</label>
            <input type="email" name="email" id="email" value="{{ old('email') }}" class="nm-field" autocomplete="email" required
                   @error('email') aria-invalid="true" aria-describedby="error-email" @enderror>
            @error('email')<p class="mt-1.5 text-sm text-rose-300" id="error-email" role="alert">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="focus-ring w-full rounded-xl bg-nm-cyan hover:bg-cyan-400 transition-colors py-3 font-semibold text-white">Enviar enlace</button>
    </form>
@endsection

@section('pie')
    <p class="mt-6 text-sm text-center"><a href="{{ route('login') }}" class="focus-ring rounded text-nm-cyan hover:text-cyan-300">Volver al ingreso</a></p>
@endsection
