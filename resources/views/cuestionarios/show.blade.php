@extends('layouts.admin')

@php
    $publicado = $cuestionario?->publicado() ?? false;
    $preguntas = $cuestionario?->preguntas ?? collect();
    $puedeEditar = auth()->user()?->can('manage-programas') && $cuestionario && ! $publicado;
    $rutaModulo = ['programa' => $programa, 'modulo' => $modulo];
@endphp

@section('title', 'Cuestionario · ' . $modulo->titulo)
@section('page_title', 'Programas / Cursos')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Programas / Cursos', 'url' => route('programas.index')],
        ['label' => $programa->nombre, 'url' => route('programas.show', $programa)],
        ['label' => 'Cuestionario del módulo ' . $modulo->orden],
    ]" />
@endsection

@section('styles')
    @include('cuestionarios._estilos')
@endsection

@section('content')
<div class="space-y-6">

    {{-- ── Encabezado ── --}}
    <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs font-medium text-slate-400">{{ $programa->nombre }} · Módulo {{ $modulo->orden }}</p>
            <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight mt-1">{{ $modulo->titulo }}</h1>
            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-400">
                @if ($cuestionario)
                    <span class="badge badge-{{ $cuestionario->estado }}">{{ $cuestionario->estadoLabel() }}</span>
                    <span>{{ $preguntas->count() }} {{ $preguntas->count() === 1 ? 'pregunta' : 'preguntas' }} · {{ $total }} {{ $total === 1 ? 'punto' : 'puntos' }}</span>
                    @if ($publicado && $cuestionario->publicado_en)
                        <span>Publicado el {{ $cuestionario->publicado_en->timezone('America/Santiago')->format('d-m-Y H:i') }}</span>
                    @endif
                @else
                    <span class="badge badge-sin">Sin cuestionario</span>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <a href="{{ route('programas.show', $programa) }}" class="btn-sec admin-focus">
                <x-icon name="arrow-left" class="w-4 h-4" /> Volver al programa
            </a>
            @if ($cuestionario)
                <a href="{{ route('programas.cuestionario.vista-previa', $rutaModulo) }}" class="btn-sec admin-focus">
                    <x-icon name="eye" class="w-4 h-4" /> Vista previa
                </a>
                @can('manage-programas')
                    @if ($publicado)
                        <form method="POST" action="{{ route('programas.cuestionario.despublicar', $rutaModulo) }}"
                              onsubmit="return confirm('¿Volver el cuestionario a borrador para editarlo?');">
                            @csrf
                            <button type="submit" class="btn-sec admin-focus" @disabled($iniciados)
                                    @if ($iniciados) title="Ya hay personas que empezaron a responderlo" aria-describedby="aviso-iniciados" @endif>
                                <x-icon name="pencil-square" class="w-4 h-4" /> Despublicar para editar
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('programas.cuestionario.publicar', $rutaModulo) }}">
                            @csrf
                            <button type="submit" class="btn-pri admin-focus" @disabled($problemas !== [])>
                                <x-icon name="check-circle" class="w-4 h-4" /> Publicar
                            </button>
                        </form>
                    @endif
                @endcan
            @endif
        </div>
    </div>

    @if ($errors->any())
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-300 flex items-start gap-3" role="alert">
            <x-icon name="exclamation-triangle" class="w-5 h-5 shrink-0" />
            <ul class="space-y-0.5">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    @if (session('enlace_evaluacion'))
        <div class="panel p-4 border-cyan-500/30 text-sm text-slate-300" id="enlace-evaluacion">
            <p class="font-medium text-white">El correo no se envía de verdad en este entorno (MAIL_MAILER=log). Enlace personal para probar:</p>
            <div class="mt-2 flex flex-col sm:flex-row gap-2">
                <input type="text" readonly value="{{ session('enlace_evaluacion') }}" class="nm-input-dark font-mono text-xs" aria-label="Enlace personal" onclick="this.select()">
                <a href="{{ session('enlace_evaluacion') }}" target="_blank" rel="noopener noreferrer" class="btn-sec admin-focus shrink-0">Abrir <x-icon name="arrow-up-right" class="w-4 h-4" /></a>
            </div>
        </div>
    @endif

    @if (! $cuestionario)
        {{-- ── Sin cuestionario ── --}}
        <div class="panel p-8 text-center">
            <x-icon name="clipboard-list" class="w-9 h-9 mx-auto text-slate-600" />
            <h2 class="mt-3 text-base font-semibold text-white">Este módulo todavía no tiene cuestionario</h2>
            <p class="mt-1 text-sm text-slate-400 max-w-xl mx-auto">
                El trabajador lo responde al terminar el módulo, en un solo intento, y obtiene una nota de 1,0 a 7,0
                con {{ (int) $exigencia }} % de exigencia. La empresa ve solo la nota y si aprobó.
            </p>
            @can('manage-programas')
                @if ($modulo->systeme_presente === false)
                    <p class="mt-4 text-sm text-amber-300">Este módulo ya no está en Systeme.io: no se le puede crear un cuestionario.</p>
                @else
                    <form method="POST" action="{{ route('programas.cuestionario.store', $rutaModulo) }}" class="mt-5">
                        @csrf
                        <button type="submit" class="btn-pri admin-focus"><x-icon name="plus" class="w-4 h-4" /> Crear cuestionario</button>
                    </form>
                @endif
            @else
                <p class="mt-4 text-xs text-slate-500">Solo los administradores pueden crear cuestionarios.</p>
            @endcan
        </div>
    @else

        @if ($publicado)
            <div class="panel p-4 border-cyan-500/30 flex items-start gap-3 text-sm text-slate-300">
                <x-icon name="lock" class="w-5 h-5 text-cyan-300 shrink-0" />
                <span id="aviso-iniciados">
                    @if ($iniciados)
                        El cuestionario está publicado y ya hay personas que empezaron a responderlo: no se puede editar ni despublicar,
                        para no alterar sus notas.
                    @else
                        El cuestionario está publicado y no se puede editar. Para cambiarlo, despublícalo, haz los cambios y vuelve a publicarlo.
                        Cuando alguien empiece a responderlo ya no se podrá despublicar.
                    @endif
                </span>
            </div>
        @elseif ($problemas !== [])
            <div class="panel p-4 border-amber-500/30 flex items-start gap-3 text-sm text-amber-100" id="problemas-publicar">
                <x-icon name="exclamation-triangle" class="w-5 h-5 text-amber-300 shrink-0" />
                <div>
                    <p class="font-medium">Antes de publicar:</p>
                    <ul class="mt-1 list-disc list-inside text-amber-100/90">
                        @foreach ($problemas as $problema)<li>{{ ucfirst($problema) }}</li>@endforeach
                    </ul>
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">

            {{-- ── Preguntas ── --}}
            <section class="panel xl:col-span-2" aria-labelledby="preguntas-titulo">
                <div class="px-5 py-4 border-b border-slate-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h2 id="preguntas-titulo" class="text-sm font-semibold text-white">Preguntas</h2>
                        <p class="text-xs text-slate-400 mt-0.5">Alternativa única o verdadero/falso. Se corrigen solas.</p>
                    </div>
                    @if ($puedeEditar)
                        <a href="{{ route('programas.cuestionario.preguntas.create', $rutaModulo) }}" class="btn-pri admin-focus">
                            <x-icon name="plus" class="w-4 h-4" /> Agregar pregunta
                        </a>
                    @endif
                </div>

                @if ($preguntas->isEmpty())
                    <div class="py-12 px-6 text-center text-sm text-slate-400">
                        <p>Aún no hay preguntas.</p>
                        @if ($puedeEditar)<p class="text-xs text-slate-500 mt-1">Usa «Agregar pregunta» para crear la primera.</p>@endif
                    </div>
                @else
                    <ol class="p-4 sm:p-5 space-y-4">
                        @foreach ($preguntas as $pregunta)
                            <li class="pregunta-card p-4" id="pregunta-{{ $pregunta->id }}">
                                <div class="flex items-start justify-between gap-4">
                                    <div class="min-w-0">
                                        <p class="text-xs text-slate-400">
                                            Pregunta {{ $loop->iteration }} · {{ $pregunta->tipoLabel() }} ·
                                            {{ $pregunta->puntaje }} {{ $pregunta->puntaje === 1 ? 'punto' : 'puntos' }}
                                        </p>
                                        <p class="mt-1 text-sm sm:text-base text-white whitespace-pre-line">{{ $pregunta->enunciado }}</p>
                                    </div>

                                    @if ($puedeEditar)
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <form method="POST" action="{{ route('programas.cuestionario.preguntas.mover', $rutaModulo + ['pregunta' => $pregunta]) }}">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="direccion" value="subir">
                                                <button type="submit" class="icon-btn admin-focus" @disabled($loop->first)
                                                        aria-label="Subir la pregunta {{ $loop->iteration }}" title="Subir">
                                                    <x-icon name="arrow-up" class="w-4 h-4" />
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('programas.cuestionario.preguntas.mover', $rutaModulo + ['pregunta' => $pregunta]) }}">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="direccion" value="bajar">
                                                <button type="submit" class="icon-btn admin-focus" @disabled($loop->last)
                                                        aria-label="Bajar la pregunta {{ $loop->iteration }}" title="Bajar">
                                                    <x-icon name="arrow-down" class="w-4 h-4" />
                                                </button>
                                            </form>
                                            <a href="{{ route('programas.cuestionario.preguntas.edit', $rutaModulo + ['pregunta' => $pregunta]) }}"
                                               class="icon-btn admin-focus" aria-label="Editar la pregunta {{ $loop->iteration }}" title="Editar">
                                                <x-icon name="pencil-square" class="w-4 h-4" />
                                            </a>
                                            <form method="POST" action="{{ route('programas.cuestionario.preguntas.destroy', $rutaModulo + ['pregunta' => $pregunta]) }}"
                                                  onsubmit="return confirm('¿Eliminar la pregunta {{ $loop->iteration }}? No se puede deshacer.');">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="icon-btn peligro admin-focus"
                                                        aria-label="Eliminar la pregunta {{ $loop->iteration }}" title="Eliminar">
                                                    <x-icon name="trash" class="w-4 h-4" />
                                                </button>
                                            </form>
                                        </div>
                                    @endif
                                </div>

                                <ul class="mt-3 space-y-1" aria-label="Alternativas">
                                    @foreach ($pregunta->alternativas as $alternativa)
                                        <li class="alt-item {{ $alternativa->es_correcta ? 'correcta' : '' }}">
                                            @if ($alternativa->es_correcta)
                                                <x-icon name="check-circle" class="alt-marca text-emerald-400" />
                                                <span>{{ $alternativa->texto }} <span class="sr-only">(correcta)</span></span>
                                                <span class="ml-auto text-xs text-emerald-300 shrink-0" aria-hidden="true">Correcta</span>
                                            @else
                                                <span class="alt-marca rounded-full border border-slate-600" aria-hidden="true"></span>
                                                <span>{{ $alternativa->texto }}</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            {{-- ── Columna lateral ── --}}
            <div class="space-y-6">

                <section class="panel p-5" aria-labelledby="datos-titulo">
                    <h2 id="datos-titulo" class="text-sm font-semibold text-white">Datos del cuestionario</h2>
                    @if ($puedeEditar)
                        <form method="POST" action="{{ route('programas.cuestionario.update', $rutaModulo) }}" class="mt-4 space-y-4">
                            @csrf @method('PATCH')
                            <div>
                                <label for="titulo" class="block text-xs font-medium text-slate-400 mb-1.5">Título que verá el trabajador <span class="text-rose-300">*</span></label>
                                <input id="titulo" name="titulo" type="text" maxlength="255" required class="nm-input-dark"
                                       value="{{ old('titulo', $cuestionario->titulo) }}">
                            </div>
                            <div>
                                <label for="instrucciones" class="block text-xs font-medium text-slate-400 mb-1.5">Instrucciones</label>
                                <textarea id="instrucciones" name="instrucciones" rows="4" maxlength="2000" class="nm-input-dark"
                                          placeholder="Ej.: Lee cada pregunta con calma. Tienes un solo intento.">{{ old('instrucciones', $cuestionario->instrucciones) }}</textarea>
                            </div>
                            <button type="submit" class="btn-sec admin-focus w-full">Guardar datos</button>
                        </form>
                    @else
                        <dl class="mt-3">
                            <div class="regla"><dt>Título</dt><dd>{{ $cuestionario->titulo }}</dd></div>
                            <div class="regla"><dt>Instrucciones</dt><dd class="whitespace-pre-line">{{ $cuestionario->instrucciones ?? '—' }}</dd></div>
                        </dl>
                    @endif
                </section>

                <section class="panel p-5" aria-labelledby="reglas-titulo">
                    <h2 id="reglas-titulo" class="text-sm font-semibold text-white">Reglas de evaluación</h2>
                    <dl class="mt-3">
                        <div class="regla"><dt>Cuándo</dt><dd>Al terminar el módulo</dd></div>
                        <div class="regla"><dt>Intentos</dt><dd>1</dd></div>
                        <div class="regla"><dt>Escala</dt><dd>1,0 a 7,0</dd></div>
                        <div class="regla"><dt>Exigencia</dt><dd>{{ (int) $exigencia }} % para el 4,0</dd></div>
                        <div class="regla"><dt>Puntaje total</dt><dd>{{ $total }}</dd></div>
                        <div class="regla"><dt>Mínimo para aprobar</dt><dd>{{ $minimo !== null ? $minimo . ' de ' . $total . ' puntos' : '—' }}</dd></div>
                        <div class="regla"><dt>La empresa ve</dt><dd>Nota y si aprobó</dd></div>
                    </dl>

                    @if ($tabla !== [])
                        <details class="desplegable mt-4 border-t border-slate-800 pt-3">
                            <summary class="admin-focus flex items-center justify-between text-sm text-slate-300 hover:text-white">
                                Tabla de conversión de puntaje a nota
                                <x-icon name="chevron-down" class="chevron w-4 h-4 transition-transform" />
                            </summary>
                            <div class="mt-3 max-h-80 overflow-y-auto">
                                <table class="tabla-notas">
                                    <thead><tr><th scope="col">Puntaje</th><th scope="col">Logro</th><th scope="col">Nota</th></tr></thead>
                                    <tbody>
                                        @foreach ($tabla as $fila)
                                            <tr class="{{ \App\Services\Cuestionarios\EscalaNota::aprueba($fila['nota']) ? 'aprueba' : 'reprueba' }}">
                                                <td>{{ $fila['puntaje'] }}</td>
                                                <td>{{ number_format($fila['logro'], 1, ',', '') }} %</td>
                                                <td class="nota">{{ \App\Services\Cuestionarios\EscalaNota::formato($fila['nota']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @endif
                </section>
            </div>
        </div>

        @if ($publicado || $intentos->isNotEmpty())
            {{-- ── Participantes y resultados ── --}}
            <section class="panel" aria-labelledby="participantes-titulo">
                <div class="px-5 py-4 border-b border-slate-800 flex flex-col lg:flex-row lg:items-end lg:justify-between gap-4">
                    <div>
                        <h2 id="participantes-titulo" class="text-sm font-semibold text-white">Participantes y resultados</h2>
                        <p class="text-xs text-slate-400 mt-0.5">
                            El enlace personal se envía solo cuando Systeme.io avisa que la persona completó el módulo; vence a los
                            {{ \App\Services\Cuestionarios\GestionIntentos::DIAS_VIGENCIA }} días y, si no responde, a los
                            {{ \App\Services\Cuestionarios\GestionIntentos::DIAS_RECORDATORIO }} días recibe un recordatorio.
                            Al enviar, el contacto recibe en Systeme.io la etiqueta
                            «{{ \App\Services\Cuestionarios\GestionIntentos::nombreEtiqueta($cuestionario, true) }}» o «…Reprobado».
                        </p>
                    </div>
                    @can('manage-programas')
                        @if ($publicado)
                            <form method="POST" action="{{ route('programas.cuestionario.enlaces.enviar', $rutaModulo) }}" class="flex flex-col sm:flex-row gap-2 lg:w-[28rem]" novalidate>
                                @csrf
                                <label for="email-participante" class="sr-only">Correo del participante</label>
                                <input id="email-participante" type="email" name="email" required maxlength="255" class="nm-input-dark"
                                       placeholder="Correo del participante" value="{{ old('email') }}"
                                       @error('email') aria-invalid="true" @enderror>
                                <button type="submit" class="btn-sec admin-focus shrink-0"><x-icon name="envelope" class="w-4 h-4" /> Enviar enlace</button>
                            </form>
                        @endif
                    @endcan
                </div>

                @if ($sinEnlace > 0)
                    <div class="px-5 py-3.5 border-b border-slate-800 bg-amber-500/5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3" id="completaron-sin-enlace">
                        <p class="text-sm text-amber-100">
                            {{ $sinEnlace === 1 ? '1 persona completó' : "{$sinEnlace} personas completaron" }} este módulo y
                            {{ $sinEnlace === 1 ? 'aún no recibe' : 'aún no reciben' }} la evaluación (terminaron antes de que se publicara).
                        </p>
                        @can('manage-programas')
                            <form method="POST" action="{{ route('programas.cuestionario.enlaces.completaron', $rutaModulo) }}"
                                  onsubmit="return confirm('¿Enviar la evaluación por correo a {{ $sinEnlace }} {{ $sinEnlace === 1 ? 'persona' : 'personas' }}?');">
                                @csrf
                                <button type="submit" class="btn-sec admin-focus shrink-0"><x-icon name="envelope" class="w-4 h-4" /> Enviar a {{ $sinEnlace === 1 ? 'esa persona' : 'esas personas' }}</button>
                            </form>
                        @endcan
                    </div>
                @endif

                @if ($intentos->isEmpty())
                    <p class="py-10 px-6 text-center text-sm text-slate-400">Todavía nadie ha recibido esta evaluación.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="nm-table">
                            <thead>
                                <tr>
                                    <th scope="col">Participante</th>
                                    <th scope="col">Intento</th>
                                    <th scope="col">Estado</th>
                                    <th scope="col">Nota</th>
                                    <th scope="col">Último movimiento</th>
                                    @can('manage-programas')<th scope="col"><span class="sr-only">Acciones</span></th>@endcan
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($intentos as $intento)
                                    @php $esUltimo = in_array($intento->id, $ultimos, true); @endphp
                                    <tr>
                                        <td>
                                            <p class="text-white">{{ $intento->persona->nombres }} {{ $intento->persona->apellidos }}</p>
                                            <p class="text-xs text-slate-500">{{ $intento->persona->email }}</p>
                                        </td>
                                        <td>{{ $intento->numero }}.º</td>
                                        <td>
                                            {{ $intento->estadoLabel() }}
                                            @if ($intento->recordatorio_enviado_en && ! $intento->respondido())
                                                <p class="text-xs text-slate-500">Recordatorio enviado</p>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($intento->respondido())
                                                <span class="font-semibold {{ $intento->aprobado ? 'text-emerald-300' : 'text-rose-300' }}">
                                                    {{ \App\Services\Cuestionarios\EscalaNota::formato((float) $intento->nota) }}
                                                </span>
                                                <span class="text-xs text-slate-400">· {{ $intento->aprobado ? 'Aprobado' : 'No aprobado' }}</span>
                                            @else
                                                <span class="text-slate-500">—</span>
                                            @endif
                                        </td>
                                        <td class="text-xs text-slate-400 whitespace-nowrap">
                                            {{ ($intento->respondido_en ?? $intento->iniciado_en ?? $intento->correo_enviado_en ?? $intento->creado_en)->timezone('America/Santiago')->format('d-m-Y H:i') }}
                                        </td>
                                        @can('manage-programas')
                                            <td class="text-right whitespace-nowrap">
                                                @if ($esUltimo && ! $intento->respondido() && $publicado)
                                                    <form method="POST" action="{{ route('programas.cuestionario.intentos.reenviar', $rutaModulo + ['intento' => $intento]) }}" class="inline">
                                                        @csrf
                                                        <button type="submit" class="enlace-accion admin-focus">Reenviar enlace</button>
                                                    </form>
                                                @elseif ($esUltimo && $intento->respondido() && $publicado)
                                                    <form method="POST" action="{{ route('programas.cuestionario.intentos.habilitar', $rutaModulo + ['intento' => $intento]) }}" class="inline"
                                                          onsubmit="return confirm('¿Habilitar otro intento a {{ e($intento->persona->nombres) }}? Se le enviará un enlace nuevo y su nota será la del nuevo intento.');">
                                                        @csrf
                                                        <button type="submit" class="enlace-accion admin-focus">Habilitar otro intento</button>
                                                    </form>
                                                @endif
                                            </td>
                                        @endcan
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif

        @if ($publicado)
            {{-- ── Código para la lección de Systeme.io ── --}}
            @php
                $urlAcceso = route('evaluacion.acceso', $cuestionario);
                $codigoLeccion = '<iframe src="' . $urlAcceso . '" title="Evaluación del módulo" style="width:100%;height:330px;border:0;" loading="lazy"></iframe>';
            @endphp
            <section class="panel p-5" aria-labelledby="leccion-titulo">
                <h2 id="leccion-titulo" class="text-sm font-semibold text-white">Código para la lección de Systeme.io</h2>
                <p class="text-xs text-slate-400 mt-0.5 max-w-3xl">
                    En la última lección del módulo, agrega un bloque <strong class="text-slate-300">HTML</strong> y pega este código.
                    Muestra un recuadro donde el trabajador puede pedir que se le reenvíe su enlace personal.
                    El enlace le llega por correo al completar el módulo.
                </p>
                <div class="mt-3 flex flex-col sm:flex-row gap-2">
                    <textarea id="codigo-leccion" readonly rows="2" class="nm-input-dark font-mono text-xs" aria-label="Código HTML para la lección">{{ $codigoLeccion }}</textarea>
                    <button type="button" class="btn-sec admin-focus shrink-0" data-copiar="codigo-leccion">Copiar código</button>
                </div>
                <a href="{{ $urlAcceso }}" target="_blank" rel="noopener noreferrer" class="enlace-accion admin-focus inline-flex items-center gap-1 mt-3">
                    Ver el recuadro <x-icon name="arrow-up-right" class="w-3.5 h-3.5" />
                </a>
            </section>
        @endif
    @endif
</div>
@endsection

@section('scripts')
<script>
    document.querySelectorAll('[data-copiar]').forEach((boton) => {
        boton.addEventListener('click', async () => {
            const campo = document.getElementById(boton.dataset.copiar);
            try { await navigator.clipboard.writeText(campo.value); } catch { campo.select(); document.execCommand('copy'); }
            const texto = boton.textContent;
            boton.textContent = 'Copiado';
            setTimeout(() => { boton.textContent = texto; }, 1800);
        });
    });
</script>
@endsection
