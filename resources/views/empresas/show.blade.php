@extends('layouts.admin')

@section('title', 'Empresa · ' . $empresa->razon_social)
@section('page_title', 'Empresa')

@section('breadcrumbs')
    <x-admin.breadcrumbs :items="[
        ['label' => 'Inicio', 'url' => route('dashboard')],
        ['label' => 'Empresas', 'url' => route('empresas.index')],
        ['label' => $empresa->razon_social],
    ]" />
@endsection

@section('styles')
    @include('empresas._estilos')
@endsection

@section('content')
@php
    $vigentes = $empresa->historialLaboral->whereNull('fecha_fin');
    $anteriores = $empresa->historialLaboral->whereNotNull('fecha_fin');
    $contactosActivos = $empresa->contactos->where('activo', true)->count();
    // Montos: CLP sin decimales; otras monedas con 2
    $monto = fn ($valor, ?string $moneda) => \App\Support\Dinero::formato($valor, (string) $moneda);
    $numero = fn ($valor) => rtrim(rtrim(number_format((float) $valor, 4, ',', '.'), '0'), ',');
    $porcentaje = fn (?float $p) => $p === null ? '—' : ($p > 0 ? '+' : '') . number_format($p, 1, ',', '.') . ' %';
    $errContacto = $errors->getBag('contacto');
@endphp
<div class="space-y-6">

    {{-- ── Encabezado ── --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div class="flex items-start gap-4 min-w-0">
            <span class="w-12 h-12 rounded-xl bg-nm-cyan/10 border border-nm-cyan/20 flex items-center justify-center text-nm-cyan shrink-0" aria-hidden="true">
                <x-icon name="building-office" class="w-6 h-6" />
            </span>
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold font-jakarta text-white tracking-tight break-words">{{ $empresa->razon_social }}</h1>
                <p class="text-sm text-slate-400 mt-1 tabular-nums">
                    RUT {{ $empresa->rutFormateado() }}@if ($empresa->nombre_fantasia) · {{ $empresa->nombre_fantasia }}@endif
                </p>
                <p class="mt-2"><span class="badge badge-{{ $empresa->estado }}" id="estado-empresa">{{ $empresa->estadoLabel() }}</span></p>
            </div>
        </div>
        <a href="{{ route('empresas.edit', $empresa) }}" class="btn-sec admin-focus shrink-0 self-start" id="empresa-editar">Editar empresa</a>
    </div>

    @if ($errors->getBag('portal')->any())
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-300" role="alert" id="error-portal">{{ $errors->getBag('portal')->first() }}</div>
    @endif

    @if ($errors->has('eliminar'))
        <div class="panel p-4 border-rose-500/30 text-sm text-rose-300" role="alert">{{ $errors->first('eliminar') }}</div>
    @endif

    @if (session('aviso'))
        <div class="panel p-4 border-amber-500/30 flex items-start gap-3 text-sm text-amber-100" role="alert" id="aviso-empresa">
            <x-icon name="exclamation-triangle" class="w-5 h-5 text-amber-300 shrink-0" />
            <span>{{ session('aviso') }}</span>
        </div>
    @endif

    {{-- ── Alertas SENCE (solo empresas que usan la franquicia) ── --}}
    @if ($alertasSence !== [])
        <section class="panel p-4 border-amber-500/30" aria-labelledby="sence-titulo" id="alertas-sence">
            <div class="flex items-start gap-3">
                <x-icon name="exclamation-triangle" class="w-5 h-5 text-amber-300 shrink-0 mt-0.5" />
                <div class="min-w-0">
                    <h2 id="sence-titulo" class="text-sm font-semibold text-amber-100">Pendientes para la franquicia SENCE</h2>
                    <ul class="mt-1.5 space-y-1 text-sm text-slate-300 list-disc pl-4">
                        @foreach ($alertasSence as $alerta)
                            <li>{{ $alerta }}</li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-xs text-slate-400">Sin código SENCE del curso y folio de la acción de capacitación, la empresa no puede descontar el costo de la franquicia.</p>
                </div>
            </div>
        </section>
    @endif

    <div class="grid lg:grid-cols-3 gap-4 sm:gap-6 items-start">

        <div class="lg:col-span-1 space-y-4 sm:space-y-6">
        {{-- ── Datos de la empresa ── --}}
        <section class="panel p-5" aria-labelledby="datos-titulo">
            <h2 id="datos-titulo" class="text-sm font-semibold text-white">Datos de la empresa</h2>
            <dl class="mt-4 space-y-3">
                <div class="dato"><dt>Razón social</dt><dd>{{ $empresa->razon_social }}</dd></div>
                <div class="dato"><dt>Nombre de fantasía</dt><dd>{{ $empresa->nombre_fantasia ?? '—' }}</dd></div>
                <div class="dato"><dt>RUT</dt><dd class="tabular-nums">{{ $empresa->rutFormateado() }}</dd></div>
                <div class="dato"><dt>Rubro</dt><dd>{{ $empresa->rubro?->nombre ?? '—' }}</dd></div>
                <div class="dato"><dt>Tamaño</dt><dd>{{ $empresa->tamanoLabel() }}</dd></div>
                <div class="dato"><dt>Ubicación</dt><dd>{{ $empresa->ciudad }}, {{ $empresa->region }}</dd></div>
                <div class="dato"><dt>Origen</dt><dd>{{ $empresa->origen ?? '—' }}</dd></div>
                <div class="dato"><dt>Franquicia SENCE</dt><dd>{{ $empresa->usa_franquicia_sence ? 'Sí, la utiliza' : 'No' }}</dd></div>
                <div class="dato"><dt>Fecha de alta</dt><dd class="tabular-nums">{{ $empresa->fecha_alta?->local()->format('d/m/Y') ?? '—' }}</dd></div>
            </dl>

            <h3 class="mt-5 pt-5 border-t border-slate-800 text-xs font-medium text-slate-400">Objetivos y dolores</h3>
            @if ($empresa->objetivos_y_dolores)
                <p class="mt-1.5 text-sm text-slate-300 leading-relaxed whitespace-pre-line">{{ $empresa->objetivos_y_dolores }}</p>
            @else
                <p class="mt-1 text-sm text-slate-400">Sin registrar.</p>
            @endif

            <h3 class="mt-5 text-xs font-medium text-slate-400">Etiquetas</h3>
            @if (! empty($empresa->etiquetas))
                <ul class="mt-2 flex flex-wrap gap-2" aria-label="Etiquetas">
                    @foreach ($empresa->etiquetas as $etiqueta)
                        <li class="tag">{{ $etiqueta }}</li>
                    @endforeach
                </ul>
            @else
                <p class="mt-1 text-sm text-slate-400">Sin etiquetas.</p>
            @endif
        </section>

        {{-- ── Systeme.io: etiqueta corporativa (vía API) y subcuenta (dato manual) ── --}}
        @php
            $errSysteme = $errors->getBag('systeme');
            $opEstado = $operacionSysteme?->estado;
        @endphp
        <section class="panel p-5" aria-labelledby="systeme-titulo" id="systeme-empresa">
            <h2 id="systeme-titulo" class="text-sm font-semibold text-white">Systeme.io</h2>

            @if ($empresa->vinculadaConSysteme())
                <p class="mt-3 flex items-center gap-2 text-sm text-emerald-300" data-systeme="vinculada">
                    <x-icon name="check-circle" class="w-4 h-4 shrink-0" /> Vinculada
                </p>
                <dl class="mt-3 space-y-3">
                    <div class="dato"><dt>Etiqueta corporativa</dt><dd><span class="tag">{{ $empresa->systeme_tag_nombre }}</span></dd></div>
                    <div class="dato"><dt>ID de la etiqueta</dt><dd class="tabular-nums">{{ $empresa->systeme_tag_id }}</dd></div>
                    @if ($empresa->systeme_vinculada_en)
                        <div class="dato"><dt>Vinculada el</dt><dd class="tabular-nums">{{ $empresa->systeme_vinculada_en->timezone('America/Santiago')->format('d/m/Y H:i') }}</dd></div>
                    @endif
                </dl>
                <p class="mt-3 text-xs text-slate-500">Los colaboradores cargados en la nómina recibirán esta etiqueta en Systeme.io.</p>
            @elseif (in_array($opEstado, ['pendiente', 'en_proceso'], true))
                <p class="mt-3 flex items-center gap-2 text-sm text-amber-200" data-systeme="pendiente">
                    <x-icon name="clock" class="w-4 h-4 shrink-0" /> Vinculación en cola
                </p>
                <p class="mt-1 text-xs text-slate-400">
                    Etiqueta «{{ $operacionSysteme->payload['nombre'] ?? '' }}». Se envía cuando corre el proceso de la cola (<code class="text-slate-300">php artisan queue:work</code>).
                    @if ($operacionSysteme->intentos > 0) Intentos: {{ $operacionSysteme->intentos }}. @endif
                </p>
            @else
                <p class="mt-2 text-sm text-slate-400">Sin vincular. Se buscará la etiqueta en Systeme.io y, si no existe, se creará.</p>
                @if ($opEstado === 'fallida')
                    <p class="mt-2 text-xs text-rose-300" role="alert" data-systeme="fallida">
                        El último intento falló{{ $operacionSysteme->codigo_http ? ' (HTTP ' . $operacionSysteme->codigo_http . ')' : '' }}: {{ $operacionSysteme->ultimo_error }}
                    </p>
                @endif
                <form method="POST" action="{{ route('empresas.systeme.vincular', $empresa) }}" class="mt-3 space-y-2" novalidate>
                    @csrf
                    <label for="systeme-etiqueta" class="block text-xs font-medium text-slate-400">Nombre de la etiqueta</label>
                    <input type="text" name="etiqueta" id="systeme-etiqueta" class="nm-input-dark" maxlength="100" required
                           value="{{ old('etiqueta', $empresa->etiquetaSystemeSugerida()) }}"
                           @if ($errSysteme->has('etiqueta')) aria-invalid="true" aria-describedby="error-systeme-etiqueta" @endif>
                    @if ($errSysteme->has('etiqueta'))<p class="campo-error" id="error-systeme-etiqueta">{{ $errSysteme->first('etiqueta') }}</p>@endif
                    <button type="submit" class="btn-sec admin-focus w-full" id="systeme-vincular">
                        {{ $opEstado === 'fallida' ? 'Reintentar vinculación' : 'Vincular con Systeme.io' }}
                    </button>
                </form>
            @endif

            {{-- Subcuenta: la API pública no la expone, se registra a mano --}}
            <details class="mt-4 pt-4 border-t border-slate-800 group" @if ($errSysteme->has('id_systeme_subcuenta')) open @endif>
                <summary class="cursor-pointer list-none flex items-center justify-between gap-2 text-xs font-medium text-slate-400 hover:text-slate-200 admin-focus rounded">
                    <span>Subcuenta: <span class="text-slate-200 tabular-nums">{{ $empresa->id_systeme_subcuenta ?? 'sin registrar' }}</span></span>
                    <span class="enlace-accion">Editar</span>
                </summary>
                <form method="POST" action="{{ route('empresas.systeme.subcuenta', $empresa) }}" class="mt-3 space-y-2" novalidate>
                    @csrf
                    @method('PATCH')
                    <label for="systeme-subcuenta" class="block text-xs font-medium text-slate-400">ID de la subcuenta en Systeme.io</label>
                    <input type="text" name="id_systeme_subcuenta" id="systeme-subcuenta" class="nm-input-dark" maxlength="255"
                           value="{{ old('id_systeme_subcuenta', $empresa->id_systeme_subcuenta) }}"
                           @if ($errSysteme->has('id_systeme_subcuenta')) aria-invalid="true" aria-describedby="error-systeme-subcuenta" @endif>
                    @if ($errSysteme->has('id_systeme_subcuenta'))<p class="campo-error" id="error-systeme-subcuenta">{{ $errSysteme->first('id_systeme_subcuenta') }}</p>@endif
                    <p class="campo-ayuda">Déjalo vacío si la empresa no tiene subcuenta.</p>
                    <button type="submit" class="btn-sec admin-focus w-full">Guardar subcuenta</button>
                </form>
            </details>
        </section>
        </div>

        <div class="lg:col-span-2 space-y-4 sm:space-y-6">

            {{-- ── Oportunidades comerciales ── --}}
            <section class="panel p-5" aria-labelledby="oportunidades-titulo" id="oportunidades-empresa">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="oportunidades-titulo" class="text-sm font-semibold text-white">Oportunidades comerciales</h2>
                    <a href="{{ route('empresas.oportunidades.create', $empresa) }}" class="btn-sec admin-focus !h-9 text-xs">
                        <span aria-hidden="true">+</span> Nueva oportunidad
                    </a>
                </div>

                @if ($empresa->contratos->isEmpty())
                    <p class="mt-3 text-sm text-slate-400">Sin oportunidades registradas. Registra la primera propuesta para hacer seguimiento del cierre.</p>
                @else
                    {{-- Resumen por moneda: nunca se suman monedas distintas --}}
                    <div class="mt-4 grid sm:grid-cols-2 gap-3">
                        @foreach ($embudo as $moneda => $r)
                            <div class="rounded-lg border border-slate-800 px-4 py-3" data-embudo="{{ $moneda }}">
                                <p class="text-xs text-slate-400">En curso ({{ $r['abiertas'] }})</p>
                                <p class="mt-0.5 text-lg font-semibold text-white tabular-nums">{{ $monto($r['abierto'], $moneda) }}</p>
                                <p class="mt-1 text-xs text-slate-400">Ganado ({{ $r['ganadas'] }}): <span class="text-emerald-300 tabular-nums">{{ $monto($r['ganado'], $moneda) }}</span></p>
                            </div>
                        @endforeach
                    </div>

                    <ul class="mt-4 divide-y divide-slate-800">
                        @foreach ($empresa->contratos as $c)
                            <li class="py-3 flex flex-col sm:flex-row sm:items-start gap-2 sm:gap-4" data-oportunidad="{{ $c->id }}">
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-medium text-white">{{ $c->programa?->nombre ?? 'Programa no disponible' }}</p>
                                    <p class="text-xs text-slate-400 mt-0.5 tabular-nums">
                                        {{ $c->participantes }} {{ $c->participantes === 1 ? 'participante' : 'participantes' }}
                                        · propuesta {{ $c->fecha_propuesta?->format('d/m/Y') }}
                                        @if ($c->fecha_cierre) · cierre {{ $c->fecha_cierre->format('d/m/Y') }} @endif
                                        @if ($vendedor = $c->vendedorNombre()) · {{ $vendedor }} @endif
                                    </p>
                                    @if ($c->motivo_perdida)
                                        <p class="text-xs text-rose-300/90 mt-1">Motivo: {{ $c->motivo_perdida }}</p>
                                    @endif
                                    @if (($s = ($saldosContratos ?? collect())->get($c->id)) && bccomp($s['valor'], '0', 2) > 0)
                                        <p class="text-xs mt-1 tabular-nums" data-cobro="{{ $c->id }}">
                                            <span class="text-emerald-300">Pagado {{ $monto($s['pagado'], $c->moneda) }}</span>
                                            @if (bccomp($s['saldo'], '0', 2) > 0)
                                                · <span class="text-amber-200">saldo {{ $monto($s['saldo'], $c->moneda) }}</span>
                                            @else
                                                · <span class="text-slate-400">pagado completo</span>
                                            @endif
                                            @can('manage-pagos')
                                                · <a href="{{ route('pagos.index', ['empresa' => $empresa->id]) }}" class="text-nm-cyan hover:text-cyan-300 admin-focus rounded">ver pagos</a>
                                            @endcan
                                        </p>
                                    @endif
                                </div>
                                <div class="flex sm:flex-col items-center sm:items-end gap-x-4 gap-y-1 shrink-0">
                                    <span class="text-sm font-semibold text-slate-100 tabular-nums">{{ $monto($c->valor, $c->moneda) }}</span>
                                    <span class="badge badge-{{ $c->etapa }}">{{ $c->etapaLabel() }}</span>
                                    <a href="{{ route('empresas.oportunidades.edit', [$empresa, $c]) }}" class="enlace-accion admin-focus"
                                       aria-label="Editar oportunidad de {{ $c->programa?->nombre }}">Editar</a>
                                    @if ($c->etapa === \App\Models\Contrato::ETAPA_GANADA && Route::has('pagos.create'))
                                        @can('manage-pagos')
                                            <a href="{{ route('pagos.create', $c->id) }}" class="enlace-accion admin-focus"
                                               aria-label="Registrar un pago del contrato de {{ $c->programa?->nombre }}">Registrar pago</a>
                                        @endcan
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @include('empresas._cupos')

            {{-- ── Nóminas (carga masiva CSV) ── --}}
            <section class="panel p-5" aria-labelledby="nominas-titulo" id="nominas-empresa">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="nominas-titulo" class="text-sm font-semibold text-white">Nóminas</h2>
                        <p class="text-xs text-slate-400 mt-0.5">Carga masiva de colaboradores en CSV, con vista previa antes de procesar.</p>
                    </div>
                    <a href="{{ route('empresas.nominas.index', $empresa) }}" class="btn-sec admin-focus !h-9 text-xs" id="ir-nominas">
                        <span aria-hidden="true">+</span> Cargar nómina
                    </a>
                </div>
                @if ($cargasRecientes->isEmpty())
                    <p class="mt-3 text-sm text-slate-400">Aún no se han cargado nóminas.</p>
                @else
                    <ul class="mt-3 divide-y divide-slate-800">
                        @foreach ($cargasRecientes as $c)
                            <li class="py-2.5 flex flex-wrap items-center justify-between gap-2 text-sm" data-carga="{{ $c->id }}">
                                <a href="{{ route('empresas.nominas.show', [$empresa, $c]) }}" class="text-slate-200 hover:text-white break-all">{{ $c->nombre_original }}</a>
                                <span class="flex items-center gap-3 text-xs text-slate-400 tabular-nums">
                                    {{ $c->creada_en->timezone('America/Santiago')->format('d/m/Y') }} · {{ $c->total_filas }} filas
                                    @include('empresas.nominas._estado', ['carga' => $c])
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    <a href="{{ route('empresas.nominas.index', $empresa) }}" class="mt-2 inline-block enlace-accion admin-focus">Ver historial completo</a>
                @endif
            </section>

            {{-- ── Contactos ── --}}
            <section class="panel p-5" aria-labelledby="contactos-titulo" id="contactos-empresa">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 id="contactos-titulo" class="text-sm font-semibold text-white">Contactos</h2>
                    <p class="text-xs text-slate-400">{{ $contactosActivos }} {{ $contactosActivos === 1 ? 'activo' : 'activos' }} de {{ $empresa->contactos->count() }}</p>
                </div>

                @if ($empresa->contactos->isEmpty())
                    <p class="mt-3 text-sm text-slate-400">Sin contactos registrados.</p>
                @else
                    <ul class="mt-4 divide-y divide-slate-800">
                        @foreach ($empresa->contactos as $contacto)
                            <li class="py-3 flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-4 {{ $contacto->activo ? '' : 'opacity-70' }}" data-contacto="{{ $contacto->id }}">
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-medium text-white">{{ $contacto->nombre }} <span class="text-slate-400 font-normal">· {{ $contacto->cargo }}</span></p>
                                    <p class="text-xs text-slate-400 mt-0.5 break-all">
                                        <a href="mailto:{{ $contacto->email }}" class="hover:text-white">{{ $contacto->email }}</a>
                                        · <a href="tel:{{ preg_replace('/[^0-9+]/', '', $contacto->telefono) }}" class="hover:text-white tabular-nums">{{ $contacto->telefono }}</a>
                                    </p>
                                    @if (! empty($rolesContactos[$contacto->id]))
                                        <ul class="mt-1.5 flex flex-wrap gap-1.5" aria-label="Roles de {{ $contacto->nombre }}">
                                            @foreach ($rolesContactos[$contacto->id] as $rol)
                                                <li class="tag" data-rol="{{ $rol }}">{{ \App\Models\ContactoEmpresa::ROLES[$rol] }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    {{-- Portal de RRHH (fase 5) --}}
                                    @php
                                        $estadoPortal = $contacto->estadoPortal();
                                        $puedePortal = $contacto->activo && array_intersect($rolesContactos[$contacto->id] ?? [], \App\Models\ContactoEmpresa::ROLES_PORTAL) !== [];
                                        $enlace = session('enlace_invitacion');
                                    @endphp
                                    @if ($puedePortal || $estadoPortal !== 'sin_acceso')
                                        <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs" data-portal="{{ $estadoPortal }}">
                                            <span class="text-slate-400">Portal:
                                                <span class="text-slate-200">{{ ['sin_acceso' => 'sin acceso', 'invitado' => 'invitado el ' . $contacto->portal_invitado_en?->timezone('America/Santiago')->format('d/m/Y H:i'), 'activo' => 'activo desde el ' . $contacto->portal_activado_en?->timezone('America/Santiago')->format('d/m/Y'), 'desactivado' => 'acceso retirado'][$estadoPortal] }}</span>
                                            </span>
                                            @if ($puedePortal)
                                                <form method="POST" action="{{ route('empresas.contactos.portal.invitar', [$empresa, $contacto]) }}">
                                                    @csrf
                                                    <button type="submit" class="enlace-accion admin-focus">{{ $estadoPortal === 'sin_acceso' ? 'Invitar al portal' : 'Reenviar invitación' }}</button>
                                                </form>
                                            @endif
                                            @if (in_array($estadoPortal, ['invitado', 'activo'], true))
                                                <form method="POST" action="{{ route('empresas.contactos.portal.quitar', [$empresa, $contacto]) }}"
                                                      onsubmit="return confirm('{{ addslashes($contacto->nombre) }} ya no podrá entrar al portal. ¿Continuar?')">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="text-rose-300 hover:text-rose-200 font-medium admin-focus rounded">Quitar acceso</button>
                                                </form>
                                            @endif
                                        </div>
                                        @if (is_array($enlace) && (int) $enlace['contacto'] === $contacto->id)
                                            <div class="mt-2 rounded-lg border border-amber-500/30 bg-amber-500/5 p-2.5 text-xs" id="enlace-invitacion">
                                                <p class="text-amber-100">Los correos no se envían en este entorno (MAIL_MAILER=log). Enlace de activación para compartir:</p>
                                                <div class="mt-1.5 flex gap-2">
                                                    <input type="text" readonly value="{{ $enlace['url'] }}" class="nm-input-dark !min-h-0 !py-1 text-xs" aria-label="Enlace de invitación" onfocus="this.select()">
                                                    <button type="button" class="btn-sec admin-focus !h-8 text-xs shrink-0" onclick="navigator.clipboard?.writeText(this.previousElementSibling.value); this.textContent='Copiado'">Copiar</button>
                                                </div>
                                            </div>
                                        @endif
                                    @endif
                                </div>
                                <div class="flex items-center gap-4 shrink-0">
                                    <span class="badge badge-{{ $contacto->activo ? 'activo' : 'inactivo' }}">{{ $contacto->activo ? 'Activo' : 'Inactivo' }}</span>
                                    <a href="{{ route('empresas.contactos.edit', [$empresa, $contacto]) }}" class="enlace-accion admin-focus"
                                       aria-label="Editar contacto {{ $contacto->nombre }}">Editar</a>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif

                {{-- Alta rápida de contacto (abierta si hubo errores) --}}
                <details class="mt-4 pt-4 border-t border-slate-800 group" @if ($errContacto->any()) open @endif>
                    <summary class="cursor-pointer list-none inline-flex items-center gap-1.5 text-sm font-medium text-cyan-300 hover:text-cyan-200 admin-focus rounded">
                        <span aria-hidden="true" class="group-open:rotate-45 transition-transform">+</span> Agregar contacto
                    </summary>
                    <form method="POST" action="{{ route('empresas.contactos.store', $empresa) }}" class="mt-4 grid sm:grid-cols-2 gap-3" novalidate>
                        @csrf
                        @foreach ([
                            ['nombre', 'Nombre', 'text', 'name', ''],
                            ['cargo', 'Cargo', 'text', 'organization-title', 'Ej: Gerente de Personas'],
                            ['email', 'Correo', 'email', 'email', 'nombre@empresa.cl'],
                            ['telefono', 'Teléfono', 'tel', 'tel', '+56 9 1234 5678'],
                        ] as [$campo, $etiqueta, $tipo, $auto, $ejemplo])
                            <div>
                                <label for="contacto-{{ $campo }}" class="block text-xs font-medium text-slate-400 mb-1.5">{{ $etiqueta }} <span class="text-rose-300">*</span></label>
                                <input type="{{ $tipo }}" name="{{ $campo }}" id="contacto-{{ $campo }}" class="nm-input-dark" maxlength="255" required
                                       autocomplete="{{ $auto }}" placeholder="{{ $ejemplo }}"
                                       value="{{ $errContacto->any() ? old($campo) : '' }}"
                                       @if ($errContacto->has($campo)) aria-invalid="true" aria-describedby="error-contacto-{{ $campo }}" @endif>
                                @if ($errContacto->has($campo))<p class="campo-error" id="error-contacto-{{ $campo }}">{{ $errContacto->first($campo) }}</p>@endif
                            </div>
                        @endforeach
                        <fieldset class="sm:col-span-2">
                            <legend class="text-xs font-medium text-slate-400 mb-2">Roles</legend>
                            <div class="flex flex-wrap gap-x-5 gap-y-2">
                                @foreach (\App\Models\ContactoEmpresa::ROLES as $clave => $etiqueta)
                                    <label class="inline-flex items-center gap-2 text-sm text-slate-200 cursor-pointer">
                                        <input type="checkbox" name="roles[]" value="{{ $clave }}" class="w-4 h-4 accent-cyan-500"
                                               @checked($errContacto->any() && in_array($clave, (array) old('roles', []), true))>
                                        {{ $etiqueta }}
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <div class="sm:col-span-2 flex justify-end">
                            <button type="submit" class="btn-pri admin-focus">Guardar contacto</button>
                        </div>
                    </form>
                </details>
            </section>

            {{-- ── Reportes programados ── --}}
            <section class="panel p-5" aria-labelledby="reportes-titulo" id="reportes-empresa">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="reportes-titulo" class="text-sm font-semibold text-white">Reportes programados</h2>
                        <p class="text-xs text-slate-400 mt-0.5">Qué se informa a la empresa, cada cuánto y a quién. El envío automático se habilitará más adelante.</p>
                    </div>
                    <a href="{{ route('empresas.reportes.create', $empresa) }}" class="btn-sec admin-focus !h-9 text-xs">
                        <span aria-hidden="true">+</span> Nuevo reporte
                    </a>
                </div>

                @if ($empresa->reportesProgramados->isEmpty())
                    <p class="mt-3 text-sm text-slate-400">Sin reportes configurados.</p>
                @else
                    <ul class="mt-4 divide-y divide-slate-800">
                        @foreach ($empresa->reportesProgramados as $reporte)
                            <li class="py-3 flex flex-col sm:flex-row sm:items-start gap-2 sm:gap-4" data-reporte="{{ $reporte->id }}">
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-medium text-white">{{ $reporte->nombre }}</p>
                                    <p class="text-xs text-slate-400 mt-0.5">
                                        {{ $reporte->tipoLabel() }} · {{ $reporte->frecuenciaLabel() }}
                                        @if ($reporte->proxima_ejecucion)
                                            · próximo {{ $reporte->proxima_ejecucion->timezone($reporte->zona_horaria)->format('d/m/Y H:i') }}
                                        @endif
                                    </p>
                                    <p class="text-xs text-slate-400 mt-0.5">
                                        @if ($reporte->destinatarios->isEmpty())
                                            Sin destinatarios
                                        @else
                                            Para: {{ $reporte->destinatarios->pluck('nombre')->join(', ', ' y ') }}
                                        @endif
                                    </p>
                                    @if ($ultimo = $reporte->envios->first())
                                        <p class="text-xs mt-0.5 {{ $ultimo->estado === 'fallido' ? 'text-rose-300' : 'text-slate-500' }}" data-ultimo-envio="{{ $ultimo->estado }}">
                                            Último envío: {{ $ultimo->programado_para->timezone($reporte->zona_horaria)->format('d/m/Y H:i') }} · {{ mb_strtolower($ultimo->estadoLabel()) }}@if ($ultimo->estado === 'enviado') a {{ $ultimo->destinatarios }} {{ $ultimo->destinatarios === 1 ? 'persona' : 'personas' }}@endif
                                        </p>
                                    @endif
                                </div>
                                <div class="flex items-center gap-4 shrink-0">
                                    <span class="badge badge-{{ $reporte->activo ? 'activo' : 'inactivo' }}">{{ $reporte->activo ? 'Activo' : 'Pausado' }}</span>
                                    <a href="{{ route('empresas.reportes.edit', [$empresa, $reporte]) }}" class="enlace-accion admin-focus"
                                       aria-label="Editar reporte {{ $reporte->nombre }}">Editar</a>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- ── Indicadores de impacto ── --}}
            <section class="panel p-5" aria-labelledby="indicadores-titulo" id="indicadores-empresa">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="indicadores-titulo" class="text-sm font-semibold text-white">Indicadores de impacto</h2>
                    <a href="{{ route('empresas.indicadores.create', $empresa) }}" class="btn-sec admin-focus !h-9 text-xs">
                        <span aria-hidden="true">+</span> Nuevo indicador
                    </a>
                </div>

                @if ($empresa->kpis->isEmpty())
                    <p class="mt-3 text-sm text-slate-400">Sin indicadores. Registra una medición inicial (antes de la intervención) y luego la final para ver la variación y el retorno.</p>
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach ($empresa->kpis as $kpi)
                            @php $variacion = $kpi->variacionPorcentual(); $roi = $kpi->roiPorcentual(); @endphp
                            <li class="rounded-lg border border-slate-800 p-4" data-indicador="{{ $kpi->id }}">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="text-sm font-medium text-white">{{ $kpi->indicador }} <span class="text-slate-400 font-normal">({{ $kpi->unidad }})</span></p>
                                        @if ($kpi->cohorte)
                                            <p class="text-xs text-slate-400 mt-0.5">{{ $kpi->cohorte->programa?->nombre }} · {{ $kpi->cohorte->nombre }}</p>
                                        @endif
                                    </div>
                                    <a href="{{ route('empresas.indicadores.edit', [$empresa, $kpi]) }}" class="enlace-accion admin-focus"
                                       aria-label="Editar indicador {{ $kpi->indicador }}">Editar</a>
                                </div>
                                <dl class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-3">
                                    <div class="dato"><dt>Antes · {{ $kpi->fecha_antes?->format('d/m/Y') }}</dt><dd class="tabular-nums">{{ $numero($kpi->valor_antes) }}</dd></div>
                                    <div class="dato"><dt>Después{{ $kpi->fecha_despues ? ' · ' . $kpi->fecha_despues->format('d/m/Y') : '' }}</dt>
                                        <dd class="tabular-nums">{{ $kpi->tieneMedicionFinal() ? $numero($kpi->valor_despues) : 'Pendiente' }}</dd></div>
                                    <div class="dato"><dt>Variación</dt><dd class="tabular-nums">{{ $porcentaje($variacion) }}</dd></div>
                                    <div class="dato"><dt>Retorno (ROI)</dt><dd class="tabular-nums">{{ $porcentaje($roi) }}</dd></div>
                                </dl>
                                @if ($kpi->beneficio_monetario !== null || $kpi->costo_intervencion !== null)
                                    <p class="mt-2 text-xs text-slate-400 tabular-nums">
                                        Beneficio {{ $kpi->beneficio_monetario !== null ? $monto($kpi->beneficio_monetario, $kpi->moneda) : '—' }}
                                        · costo {{ $kpi->costo_intervencion !== null ? $monto($kpi->costo_intervencion, $kpi->moneda) : '—' }}
                                    </p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-3 text-xs text-slate-500">Variación: cambio entre la medición inicial y la final. Retorno: (beneficio − costo) ÷ costo.</p>
                @endif
            </section>

            {{-- ── Personas vinculadas por historial laboral ── --}}
            <section class="panel p-5" aria-labelledby="personas-titulo" id="personas-empresa">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="personas-titulo" class="text-sm font-semibold text-white">Personas vinculadas</h2>
                        <p class="text-xs text-slate-400 mt-0.5">{{ $vigentes->count() }} {{ $vigentes->count() === 1 ? 'vigente' : 'vigentes' }} · {{ $anteriores->count() }} {{ $anteriores->count() === 1 ? 'anterior' : 'anteriores' }}</p>
                    </div>
                    <a href="{{ route('empresas.personas.create', $empresa) }}" class="btn-sec admin-focus !h-9 text-xs">
                        <span aria-hidden="true">+</span> Vincular persona
                    </a>
                </div>

                @if ($empresa->historialLaboral->isEmpty())
                    <p class="mt-3 text-sm text-slate-400">Ninguna persona tiene esta empresa en su historial laboral.</p>
                @else
                    <ul class="mt-4 divide-y divide-slate-800">
                        @foreach ($empresa->historialLaboral as $hl)
                            <li class="py-3 flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-4" data-vinculo="{{ $hl->id }}">
                                <div class="flex-1 min-w-0">
                                    @if ($hl->persona)
                                        @can('view-personas')
                                            <a href="{{ route('personas.show', $hl->persona) }}" class="text-sm font-medium text-white hover:text-cyan-200">{{ $hl->persona->nombres }} {{ $hl->persona->apellidos }}</a>
                                        @else
                                            <span class="text-sm font-medium text-white">{{ $hl->persona->nombres }} {{ $hl->persona->apellidos }}</span>
                                        @endcan
                                    @else
                                        <span class="text-sm text-slate-400">Persona no disponible</span>
                                    @endif
                                    <p class="text-xs text-slate-400 mt-0.5">{{ $hl->cargo }}@if ($hl->area) · {{ $hl->area }}@endif · {{ \App\Models\HistorialLaboral::NIVELES[$hl->nivel_jerarquico] ?? $hl->nivel_jerarquico }}</p>
                                </div>
                                <div class="flex items-center gap-4 shrink-0">
                                    <p class="text-xs text-slate-400 tabular-nums whitespace-nowrap">
                                        {{ $hl->fecha_inicio?->format('m/Y') ?? '?' }} – {{ $hl->fecha_fin?->format('m/Y') ?? 'actual' }}
                                    </p>
                                    <a href="{{ route('empresas.personas.edit', [$empresa, $hl]) }}" class="enlace-accion admin-focus"
                                       aria-label="Editar vínculo de {{ $hl->persona?->nombres }} {{ $hl->persona?->apellidos }}">Editar</a>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>

    {{-- ── Eliminar empresa: solo sin registros asociados ── --}}
    <section class="panel p-5 border-rose-500/20" aria-labelledby="eliminar-titulo" id="eliminar-empresa">
        <h2 id="eliminar-titulo" class="text-sm font-semibold text-white">Eliminar empresa</h2>
        @if ($dependencias === [])
            <div class="mt-2 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <p class="text-sm text-slate-400">No tiene registros asociados. La eliminación es permanente y no se puede deshacer.</p>
                <form method="POST" action="{{ route('empresas.destroy', $empresa) }}"
                      onsubmit="return confirm('Se eliminará {{ addslashes($empresa->razon_social) }} de forma permanente. ¿Continuar?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-peligro admin-focus w-full sm:w-auto" id="empresa-eliminar">Eliminar empresa</button>
                </form>
            </div>
        @else
            <p class="mt-2 text-sm text-slate-400">
                No se puede eliminar porque tiene
                {{ implode(', ', $dependencias) }}.
                Si ya no trabajas con ella, cámbiala a «Ex cliente».
            </p>
        @endif
    </section>
</div>
@endsection
