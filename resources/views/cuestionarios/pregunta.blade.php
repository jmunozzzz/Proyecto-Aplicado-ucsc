@extends('layouts.admin')

@php
    $editando = $pregunta->exists;
    $titulo = $editando ? 'Editar pregunta ' . $numero : 'Nueva pregunta';
    $rutaModulo = ['programa' => $programa, 'modulo' => $modulo];
    $tipo = old('tipo', $pregunta->tipo);

    // Valores iniciales: lo enviado (si volvió con errores) o lo guardado.
    $guardadas = $editando ? $pregunta->alternativas->values() : collect();
    $esVf = $pregunta->tipo === \App\Models\CuestionarioPregunta::TIPO_VERDADERO_FALSO;
    $maxAlternativas = \App\Models\CuestionarioPregunta::MAX_ALTERNATIVAS;
    $minAlternativas = \App\Models\CuestionarioPregunta::MIN_ALTERNATIVAS;
    $textos = [];
    for ($i = 0; $i < $maxAlternativas; $i++) {
        $textos[$i] = old("alternativas.$i.texto", ! $esVf ? ($guardadas[$i]->texto ?? '') : '');
    }
    // Se muestran las filas hasta la última con texto (mínimo 2); el resto se agrega con «Agregar alternativa».
    $ultimaConTexto = collect($textos)->filter(fn ($t) => trim((string) $t) !== '')->keys()->max();
    $textos = array_slice($textos, 0, max($minAlternativas, $ultimaConTexto === null ? 0 : $ultimaConTexto + 1));
    $correctaGuardada = ! $esVf ? $guardadas->search(fn ($a) => $a->es_correcta) : false;
    $correcta = (string) old('correcta', $correctaGuardada === false ? '' : $correctaGuardada);
    $vfGuardada = $esVf ? ($guardadas->firstWhere('es_correcta', true)?->texto === 'Verdadero' ? 'verdadero' : 'falso') : '';
    $vf = old('vf_correcta', $vfGuardada);
    $letras = range('A', 'Z');
    $campo = fn (string $nombre) => $errors->has($nombre) ? 'aria-invalid=true aria-describedby=error-' . str_replace('.', '-', $nombre) : '';
@endphp

@section('title', $titulo . ' · ' . $modulo->titulo)
@section('page_title', 'Programas / Cursos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Programas / Cursos', 'url' => route('programas.index')],
        ['label' => $programa->nombre, 'url' => route('programas.show', $programa)],
        ['label' => 'Cuestionario del módulo ' . $modulo->orden, 'url' => route('programas.cuestionario.show', $rutaModulo)],
        ['label' => $titulo],
    ]" />
@endsection

@section('styles')
    @include('cuestionarios._estilos')
@endsection

@section('content')
<div class="space-y-6 max-w-3xl">

    <div>
        <p class="text-xs font-medium text-slate-400">{{ $cuestionario->titulo }}</p>
        <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight mt-1">{{ $titulo }}</h1>
        <p class="text-sm text-slate-400 mt-1">Los campos marcados con <span class="text-rose-300">*</span> son obligatorios.</p>
    </div>

    @if ($errors->any())
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-300" role="alert" id="errores-formulario">
            @if ($errors->has('cuestionario'))
                {{ $errors->first('cuestionario') }}
            @else
                Revisa {{ $errors->count() === 1 ? 'el campo marcado' : 'los ' . $errors->count() . ' campos marcados' }} antes de guardar.
            @endif
        </div>
    @endif

    <form method="POST" novalidate id="pregunta-form"
          action="{{ $editando ? route('programas.cuestionario.preguntas.update', $rutaModulo + ['pregunta' => $pregunta]) : route('programas.cuestionario.preguntas.store', $rutaModulo) }}"
          class="space-y-6">
        @csrf
        @if ($editando) @method('PUT') @endif

        <section class="panel p-5 space-y-4" aria-labelledby="pregunta-titulo">
            <h2 id="pregunta-titulo" class="text-sm font-semibold text-white">Pregunta</h2>

            <fieldset>
                <legend class="block text-xs font-medium text-slate-400 mb-2">Tipo <span class="text-rose-300">*</span></legend>
                <div class="flex flex-wrap gap-3">
                    @foreach (\App\Models\CuestionarioPregunta::TIPOS as $valor => $etiqueta)
                        <label class="inline-flex items-center gap-2 text-sm text-slate-200 px-3 py-2 rounded-lg border border-slate-700 cursor-pointer has-[:checked]:border-cyan-500 has-[:checked]:bg-cyan-500/10">
                            <input type="radio" name="tipo" value="{{ $valor }}" class="accent-cyan-500" @checked($tipo === $valor) data-tipo>
                            {{ $etiqueta }}
                        </label>
                    @endforeach
                </div>
                @error('tipo')<p class="campo-error" id="error-tipo">{{ $message }}</p>@enderror
            </fieldset>

            <div>
                <label for="enunciado" class="block text-xs font-medium text-slate-400 mb-1.5">Enunciado <span class="text-rose-300">*</span></label>
                <textarea id="enunciado" name="enunciado" rows="3" maxlength="1000" required class="nm-input-dark" {!! $campo('enunciado') !!}
                          placeholder="Ej.: ¿Qué hace un líder cuando su equipo está bajo estrés?">{{ old('enunciado', $pregunta->enunciado) }}</textarea>
                @error('enunciado')<p class="campo-error" id="error-enunciado">{{ $message }}</p>@enderror
            </div>

            <div class="max-w-[10rem]">
                <label for="puntaje" class="block text-xs font-medium text-slate-400 mb-1.5">Puntaje <span class="text-rose-300">*</span></label>
                <input id="puntaje" name="puntaje" type="number" min="1" max="{{ \App\Models\CuestionarioPregunta::MAX_PUNTAJE }}" step="1" required
                       class="nm-input-dark" value="{{ old('puntaje', $pregunta->puntaje ?? 1) }}" {!! $campo('puntaje') !!}>
                @error('puntaje')<p class="campo-error" id="error-puntaje">{{ $message }}</p>@else
                    <p class="campo-ayuda">Normalmente 1. Súbelo si la pregunta vale más.</p>
                @enderror
            </div>
        </section>

        {{-- ── Alternativa única ── --}}
        <section class="panel p-5" data-seccion="alternativa_unica" aria-labelledby="alt-titulo">
            <h2 id="alt-titulo" class="text-sm font-semibold text-white">Alternativas</h2>
            <p class="text-xs text-slate-400 mt-0.5">Entre {{ $minAlternativas }} y {{ $maxAlternativas }} alternativas. Marca la correcta.</p>

            <fieldset class="mt-4 space-y-2.5" data-alternativas data-min="{{ $minAlternativas }}" data-max="{{ $maxAlternativas }}">
                <legend class="sr-only">Alternativas y respuesta correcta</legend>
                @foreach ($textos as $i => $texto)
                    <div class="flex items-center gap-3" data-alternativa>
                        <label class="inline-flex items-center gap-1.5 text-xs text-slate-400 shrink-0 w-24 cursor-pointer">
                            <input type="radio" name="correcta" value="{{ $i }}" class="accent-emerald-500" @checked($correcta === (string) $i)
                                   aria-label="Marcar la alternativa {{ $letras[$i] }} como correcta" data-correcta>
                            Correcta
                        </label>
                        <span class="text-sm font-semibold text-slate-300 w-4" aria-hidden="true" data-letra>{{ $letras[$i] }}</span>
                        <input type="text" name="alternativas[{{ $i }}][texto]" maxlength="500" class="nm-input-dark"
                               value="{{ $texto }}" aria-label="Alternativa {{ $letras[$i] }}" placeholder="Alternativa {{ $letras[$i] }}" data-texto>
                        <button type="button" class="icon-btn peligro admin-focus shrink-0" data-quitar
                                aria-label="Eliminar la alternativa {{ $letras[$i] }}" title="Eliminar alternativa">
                            <x-icon name="trash" class="w-4 h-4" />
                        </button>
                    </div>
                @endforeach
            </fieldset>

            <div class="mt-3 flex flex-wrap items-center gap-3">
                <button type="button" class="btn-sec admin-focus" data-agregar>
                    <x-icon name="plus" class="w-4 h-4" /> Agregar alternativa
                </button>
                <p class="text-xs text-slate-500" data-contador aria-live="polite"></p>
            </div>
            @error('alternativas')<p class="campo-error" id="error-alternativas">{{ $message }}</p>@enderror
            @error('correcta')<p class="campo-error" id="error-correcta">{{ $message }}</p>@enderror
            @foreach ($errors->get('alternativas.*') as $mensajes)
                <p class="campo-error">{{ $mensajes[0] }}</p>
            @endforeach
        </section>

        {{-- ── Verdadero o falso ── --}}
        <section class="panel p-5" data-seccion="verdadero_falso" aria-labelledby="vf-titulo">
            <h2 id="vf-titulo" class="text-sm font-semibold text-white">Respuesta correcta</h2>
            <p class="text-xs text-slate-400 mt-0.5">El trabajador verá las opciones «Verdadero» y «Falso».</p>
            <fieldset class="mt-4 flex gap-3">
                <legend class="sr-only">La afirmación es</legend>
                @foreach (['verdadero' => 'Verdadero', 'falso' => 'Falso'] as $valor => $etiqueta)
                    <label class="inline-flex items-center gap-2 text-sm text-slate-200 px-4 py-2 rounded-lg border border-slate-700 cursor-pointer has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-500/10">
                        <input type="radio" name="vf_correcta" value="{{ $valor }}" class="accent-emerald-500" @checked($vf === $valor)>
                        {{ $etiqueta }}
                    </label>
                @endforeach
            </fieldset>
            @error('vf_correcta')<p class="campo-error" id="error-vf_correcta">{{ $message }}</p>@enderror
        </section>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-3">
            <a href="{{ route('programas.cuestionario.show', $rutaModulo) }}" class="btn-sec admin-focus">Cancelar</a>
            <button type="submit" class="btn-pri admin-focus">
                <x-icon name="check-circle" class="w-4 h-4" /> {{ $editando ? 'Guardar cambios' : 'Agregar pregunta' }}
            </button>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script>
    // Muestra solo la sección del tipo elegido (sin JavaScript se ven ambas y el servidor usa la del tipo).
    (function () {
        const radios = document.querySelectorAll('[data-tipo]');
        const actualizar = () => {
            const elegido = document.querySelector('[data-tipo]:checked')?.value;
            document.querySelectorAll('[data-seccion]').forEach((s) => { s.hidden = elegido !== undefined && s.dataset.seccion !== elegido; });
        };
        radios.forEach((r) => r.addEventListener('change', actualizar));
        actualizar();
    })();

    // Agregar y eliminar alternativas (entre data-min y data-max). Al cambiar la lista se renumeran
    // los nombres, las letras y el valor de «Correcta», que el servidor usa como índice.
    (function () {
        const lista = document.querySelector('[data-alternativas]');
        const agregar = document.querySelector('[data-agregar]');
        const contador = document.querySelector('[data-contador]');
        if (!lista || !agregar) return;
        const min = Number(lista.dataset.min), max = Number(lista.dataset.max);
        const filas = () => Array.from(lista.querySelectorAll('[data-alternativa]'));

        const renumerar = () => {
            filas().forEach((fila, i) => {
                const letra = String.fromCharCode(65 + i);
                fila.querySelector('[data-letra]').textContent = letra;
                const radio = fila.querySelector('[data-correcta]');
                radio.value = i;
                radio.setAttribute('aria-label', `Marcar la alternativa ${letra} como correcta`);
                const texto = fila.querySelector('[data-texto]');
                texto.name = `alternativas[${i}][texto]`;
                texto.setAttribute('aria-label', `Alternativa ${letra}`);
                texto.placeholder = `Alternativa ${letra}`;
                const quitar = fila.querySelector('[data-quitar]');
                quitar.setAttribute('aria-label', `Eliminar la alternativa ${letra}`);
                quitar.disabled = filas().length <= min;
            });
            const total = filas().length;
            agregar.disabled = total >= max;
            agregar.classList.toggle('opacity-40', total >= max);
            contador.textContent = total >= max ? `Máximo de ${max} alternativas.` : `${total} de ${max} alternativas.`;
        };

        agregar.addEventListener('click', () => {
            if (filas().length >= max) return;
            const nueva = filas()[0].cloneNode(true);
            nueva.querySelector('[data-correcta]').checked = false;
            nueva.querySelector('[data-texto]').value = '';
            lista.appendChild(nueva);
            renumerar();
            nueva.querySelector('[data-texto]').focus();
        });

        lista.addEventListener('click', (e) => {
            const boton = e.target.closest('[data-quitar]');
            if (!boton || filas().length <= min) return;
            const fila = boton.closest('[data-alternativa]');
            const siguiente = fila.nextElementSibling ?? fila.previousElementSibling;
            fila.remove();
            renumerar();
            siguiente?.querySelector('[data-texto]')?.focus();
        });

        renumerar();
    })();
</script>
@endsection
