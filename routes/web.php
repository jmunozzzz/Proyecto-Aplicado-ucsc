<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AccesoController;
use App\Http\Controllers\ActividadController;
use App\Http\Controllers\ClaveController;
use App\Http\Controllers\ConfiguracionController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\EquipoController;
use App\Http\Controllers\CohorteController;
use App\Http\Controllers\EmpresaController;
use App\Http\Controllers\EmpresaContactoController;
use App\Http\Controllers\EmpresaIndicadorController;
use App\Http\Controllers\EmpresaLicenciaController;
use App\Http\Controllers\EmpresaOportunidadController;
use App\Http\Controllers\EmpresaPersonaController;
use App\Http\Controllers\EmpresaReporteController;
use App\Http\Controllers\EmpresaSystemeController;
use App\Http\Controllers\InscripcionController;
use App\Http\Controllers\NominaController;
use App\Http\Controllers\EmpresaPortalController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PortalInvitacionController;
use App\Http\Controllers\PersonaController;
use App\Http\Controllers\ProgramaController;
use App\Http\Controllers\VentaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CalendlyWebhookController;
use App\Http\Controllers\CuestionarioController;
use App\Http\Controllers\EvaluacionController;
use App\Http\Controllers\EvaluacionesEcController;
use App\Http\Controllers\ReunionController;
use App\Http\Controllers\SolicitudDatosAccionController;
use App\Http\Controllers\SolicitudDatosController;
use App\Http\Controllers\SolicitudReunionController;
use App\Http\Controllers\SystemeWebhookController;
use App\Http\Controllers\SystemeEventosController;
use App\Http\Controllers\ReglaAutomaticaController;

/*
|--------------------------------------------------------------------------
| Acceso al sistema administrativo (sin registro público)
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login',  [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('login.attempt');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Contraseñas: «Olvidé mi contraseña», restablecer y activar la invitación al equipo interno.
// Los enlaces van firmados con vencimiento y llevan un token de un solo uso (ClaveController).
Route::middleware('guest')->group(function () {
    Route::get('/olvide-mi-clave', [ClaveController::class, 'solicitarForm'])->name('password.request');
    Route::post('/olvide-mi-clave', [ClaveController::class, 'solicitar'])->middleware('throttle:5,1')->name('password.email');
});
Route::get('/restablecer/{usuario}/{token}', [ClaveController::class, 'mostrarRestablecer'])
    ->whereNumber('usuario')->middleware(['signed', 'throttle:20,1'])->name('password.reset');
Route::post('/restablecer/{usuario}/{token}', [ClaveController::class, 'restablecer'])
    ->whereNumber('usuario')->middleware(['signed', 'throttle:10,1'])->name('password.update');
Route::get('/equipo/activar/{usuario}/{token}', [ClaveController::class, 'mostrarActivacion'])
    ->whereNumber('usuario')->middleware(['signed', 'throttle:20,1'])->name('equipo.activar');
Route::post('/equipo/activar/{usuario}/{token}', [ClaveController::class, 'activar'])
    ->whereNumber('usuario')->middleware(['signed', 'throttle:10,1'])->name('equipo.activar.guardar');

/*
|--------------------------------------------------------------------------
| Web Routes — Neuro Management Landing Page
|--------------------------------------------------------------------------
*/

// Landing Page
Route::get('/', function (Request $request) {
    // Solicitud de reunión en curso del visitante (paso 2: elegir fecha y hora en Calendly)
    $publicId = $request->session()->get(SolicitudReunionController::SESION);
    $solicitudAgenda = $publicId
        ? \App\Models\SolicitudReunion::query()->with('reuniones')->where('public_id', $publicId)->first()
        : null;

    return view('landing.index', ['solicitudAgenda' => $solicitudAgenda]);
})->name('home');

// Videos de «Jorge en Acción». Se entregan desde Laravel con BinaryFileResponse, que responde
// a las peticiones por rangos (206 Partial Content) y permite adelantar el video. La URL no
// coincide con la ruta del archivo en public/, porque si coincidiera, el servidor de
// `php artisan serve` lo entregaría directamente y sin soporte de rangos.
Route::get('/media/jorge-en-accion/{video}.mp4', function (string $video) {
    return response()->file(public_path("videos/jorge-en-accion/{$video}.mp4"), [
        'Content-Type' => 'video/mp4',
        'Cache-Control' => 'public, max-age=604800',
    ]);
})->whereIn('video', ['video-1', 'video-2', 'video-3'])
  ->withoutMiddleware('web')
  ->name('jorge-en-accion.video');

// Videos de la sección «Casos y Resultados» (public/videos/casos), con el mismo soporte de rangos
Route::get('/media/casos/{video}.mp4', function (string $video) {
    return response()->file(public_path("videos/casos/{$video}.mp4"), [
        'Content-Type' => 'video/mp4',
        'Cache-Control' => 'public, max-age=604800',
    ]);
})->whereIn('video', ['caso-1', 'caso-2', 'caso-3'])
  ->withoutMiddleware('web')
  ->name('casos.video');

// Solicitud de reunión con Jorge Vargas (formulario de la landing → luego Calendly)
Route::post('/contacto', [SolicitudReunionController::class, 'store'])
    ->middleware('throttle:solicitud-reunion')
    ->name('contacto.send');

// Estado de la solicitud del visitante (la landing lo consulta tras reservar en Calendly)
Route::get('/agendamiento/{publicId}/estado', [SolicitudReunionController::class, 'estado'])
    ->whereUuid('publicId')
    ->middleware('throttle:estado-solicitud')
    ->name('agendamiento.estado');

// Descarta la solicitud en curso de la sesión para enviar otra (no borra la solicitud guardada)
Route::post('/agendamiento/nueva', function (Request $request) {
    $request->session()->forget(SolicitudReunionController::SESION);

    return redirect()->route('home')->withFragment('contacto');
})->name('agendamiento.nueva');

// Webhook de Calendly (invitee.created / invitee.canceled). Sin sesión ni CSRF: la autenticidad
// se comprueba con la firma Calendly-Webhook-Signature.
Route::post('/webhooks/calendly', CalendlyWebhookController::class)
    ->withoutMiddleware('web')
    ->name('webhooks.calendly');

/*
|--------------------------------------------------------------------------
| Área Administrativa (Requiere autenticación)
|--------------------------------------------------------------------------
*/
/*
|--------------------------------------------------------------------------
| Portal de RRHH (vista externa B2B)
|--------------------------------------------------------------------------
| Sin parámetros de empresa: portal.empresa la resuelve desde la cuenta en sesión.
*/
Route::prefix('portal')->name('portal.')->group(function () {
    // Activación desde la invitación: enlace firmado con vencimiento + token de un solo uso
    Route::get('/invitacion/{contacto}/{token}', [PortalInvitacionController::class, 'mostrar'])
        ->whereNumber('contacto')->middleware(['signed', 'throttle:20,1'])->name('invitacion');
    Route::post('/invitacion/{contacto}/{token}', [PortalInvitacionController::class, 'aceptar'])
        ->whereNumber('contacto')->middleware(['signed', 'throttle:10,1'])->name('invitacion.aceptar');

    Route::middleware(['auth', 'portal.empresa'])->group(function () {
        Route::get('/', [PortalController::class, 'inicio'])->name('inicio');
        Route::get('/colaboradores', [PortalController::class, 'colaboradores'])->name('colaboradores');
        Route::get('/colaboradores/exportar', [PortalController::class, 'exportar'])->middleware('throttle:20,1')->name('colaboradores.exportar');
        Route::get('/evaluaciones', [PortalController::class, 'evaluaciones'])->name('evaluaciones');
    });
});

/*
|--------------------------------------------------------------------------
| Evaluaciones por módulo (trabajadores, sin cuenta)
|--------------------------------------------------------------------------
| /evaluacion/{token}: enlace personal que llega por correo. /evaluacion/modulo/{cuestionario}/acceso:
| recuadro que se incrusta en la lección de Systeme.io para pedir que se reenvíe el enlace (sin CSRF,
| ver bootstrap/app.php: dentro de un iframe de otro dominio el navegador no envía la cookie de sesión).
*/
Route::prefix('evaluacion')->name('evaluacion.')->group(function () {
    // Límites con nombre (AppServiceProvider): por enlace y por correo, no por IP compartida
    Route::get('/modulo/{cuestionario}/acceso', [EvaluacionController::class, 'acceso'])
        ->whereNumber('cuestionario')->middleware('throttle:evaluacion-acceso')->name('acceso');
    Route::post('/modulo/{cuestionario}/acceso', [EvaluacionController::class, 'solicitarAcceso'])
        ->whereNumber('cuestionario')->middleware('throttle:evaluacion-acceso')->name('acceso.solicitar');

    Route::middleware('throttle:evaluacion')->where(['token' => '[A-Za-z0-9]{48}'])->group(function () {
        Route::get('/{token}', [EvaluacionController::class, 'show'])->name('show');
        Route::post('/{token}/comenzar', [EvaluacionController::class, 'comenzar'])->name('comenzar');
        Route::get('/{token}/preguntas/{numero}', [EvaluacionController::class, 'pregunta'])->whereNumber('numero')->name('pregunta');
        Route::post('/{token}/preguntas/{numero}', [EvaluacionController::class, 'responder'])->whereNumber('numero')->name('responder');
        Route::get('/{token}/confirmar', [EvaluacionController::class, 'confirmar'])->name('confirmar');
        Route::post('/{token}/enviar', [EvaluacionController::class, 'enviar'])->name('enviar');
        Route::post('/{token}/renovar', [EvaluacionController::class, 'renovar'])->middleware('throttle:evaluacion-renovar')->name('renovar');
    });
});

// Panel interno: una cuenta solo de Portal de RRHH es redirigida a su portal (panel.interno)
Route::middleware(['auth', 'panel.interno'])->group(function () {
    Route::get('/dashboard', function () {
        return view('admin.dashboard');
    })->name('dashboard');

    // Módulo: Personas / Alumnos
    Route::prefix('personas')
        ->name('personas.')
        ->middleware('can:view-personas')
        ->group(function () {
        Route::get('/',          [PersonaController::class, 'index'])->name('index');
        Route::get('/{persona}', [PersonaController::class, 'show'])->name('show');
    });

    // Módulo: Empresas (clientes y prospectos): lectura y edición solo para administradores activos
    Route::prefix('empresas')
        ->name('empresas.')
        ->middleware('can:manage-empresas')
        ->group(function () {
            Route::get('/', [EmpresaController::class, 'index'])->name('index');
            Route::get('/exportar', [EmpresaController::class, 'exportar'])->name('exportar');
            Route::get('/nueva', [EmpresaController::class, 'create'])->name('create');
            Route::post('/', [EmpresaController::class, 'store'])->name('store');
            Route::get('/{empresa}', [EmpresaController::class, 'show'])->whereNumber('empresa')->name('show');
            Route::get('/{empresa}/editar', [EmpresaController::class, 'edit'])->whereNumber('empresa')->name('edit');
            Route::patch('/{empresa}', [EmpresaController::class, 'update'])->whereNumber('empresa')->name('update');
            Route::delete('/{empresa}', [EmpresaController::class, 'destroy'])->whereNumber('empresa')->name('destroy');

            // Contactos comerciales (se desactivan, no se eliminan)
            Route::post('/{empresa}/contactos', [EmpresaContactoController::class, 'store'])->whereNumber('empresa')->name('contactos.store');
            Route::get('/{empresa}/contactos/{contacto}/editar', [EmpresaContactoController::class, 'edit'])->whereNumber(['empresa', 'contacto'])->name('contactos.edit');
            Route::patch('/{empresa}/contactos/{contacto}', [EmpresaContactoController::class, 'update'])->whereNumber(['empresa', 'contacto'])->name('contactos.update');
            // Acceso del contacto al Portal de RRHH (fase 5)
            Route::post('/{empresa}/contactos/{contacto}/portal', [EmpresaPortalController::class, 'invitar'])->whereNumber(['empresa', 'contacto'])->middleware('throttle:10,1')->name('contactos.portal.invitar');
            Route::delete('/{empresa}/contactos/{contacto}/portal', [EmpresaPortalController::class, 'quitar'])->whereNumber(['empresa', 'contacto'])->name('contactos.portal.quitar');

            // Oportunidades comerciales (tabla contrato; se cierran como perdidas, no se eliminan)
            Route::get('/{empresa}/oportunidades/nueva', [EmpresaOportunidadController::class, 'create'])->whereNumber('empresa')->name('oportunidades.create');
            Route::post('/{empresa}/oportunidades', [EmpresaOportunidadController::class, 'store'])->whereNumber('empresa')->name('oportunidades.store');
            Route::get('/{empresa}/oportunidades/{oportunidad}/editar', [EmpresaOportunidadController::class, 'edit'])->whereNumber(['empresa', 'oportunidad'])->name('oportunidades.edit');
            Route::patch('/{empresa}/oportunidades/{oportunidad}', [EmpresaOportunidadController::class, 'update'])->whereNumber(['empresa', 'oportunidad'])->name('oportunidades.update');

            // Indicadores de impacto (kpi_empresa)
            Route::get('/{empresa}/indicadores/nuevo', [EmpresaIndicadorController::class, 'create'])->whereNumber('empresa')->name('indicadores.create');
            Route::post('/{empresa}/indicadores', [EmpresaIndicadorController::class, 'store'])->whereNumber('empresa')->name('indicadores.store');
            Route::get('/{empresa}/indicadores/{indicador}/editar', [EmpresaIndicadorController::class, 'edit'])->whereNumber(['empresa', 'indicador'])->name('indicadores.edit');
            Route::patch('/{empresa}/indicadores/{indicador}', [EmpresaIndicadorController::class, 'update'])->whereNumber(['empresa', 'indicador'])->name('indicadores.update');
            Route::delete('/{empresa}/indicadores/{indicador}', [EmpresaIndicadorController::class, 'destroy'])->whereNumber(['empresa', 'indicador'])->name('indicadores.destroy');

            // Personas vinculadas por historial laboral (se cierran con fecha de término)
            Route::get('/{empresa}/personas/vincular', [EmpresaPersonaController::class, 'create'])->whereNumber('empresa')->name('personas.create');
            Route::post('/{empresa}/personas', [EmpresaPersonaController::class, 'store'])->whereNumber('empresa')->name('personas.store');
            Route::get('/{empresa}/personas/{vinculo}/editar', [EmpresaPersonaController::class, 'edit'])->whereNumber(['empresa', 'vinculo'])->name('personas.edit');
            Route::patch('/{empresa}/personas/{vinculo}', [EmpresaPersonaController::class, 'update'])->whereNumber(['empresa', 'vinculo'])->name('personas.update');

            // Reportes programados y sus destinatarios (el envío automático llega en la fase 6)
            Route::get('/{empresa}/reportes/nuevo', [EmpresaReporteController::class, 'create'])->whereNumber('empresa')->name('reportes.create');
            Route::post('/{empresa}/reportes', [EmpresaReporteController::class, 'store'])->whereNumber('empresa')->name('reportes.store');
            Route::get('/{empresa}/reportes/{reporte}/editar', [EmpresaReporteController::class, 'edit'])->whereNumber(['empresa', 'reporte'])->name('reportes.edit');
            Route::patch('/{empresa}/reportes/{reporte}', [EmpresaReporteController::class, 'update'])->whereNumber(['empresa', 'reporte'])->name('reportes.update');
            Route::delete('/{empresa}/reportes/{reporte}', [EmpresaReporteController::class, 'destroy'])->whereNumber(['empresa', 'reporte'])->name('reportes.destroy');

            // Cupos y licencias (fase 3): habilitar, suspender, revocar y reactivar con matrícula en Systeme.io por la cola
            Route::patch('/{empresa}/cupos/{cupo}', [EmpresaLicenciaController::class, 'configurar'])->whereNumber(['empresa', 'cupo'])->name('cupos.configurar');
            Route::post('/{empresa}/cupos/{cupo}/licencias', [EmpresaLicenciaController::class, 'habilitar'])->whereNumber(['empresa', 'cupo'])->name('licencias.habilitar');
            Route::patch('/{empresa}/licencias/{licencia}/suspender', [EmpresaLicenciaController::class, 'suspender'])->whereNumber(['empresa', 'licencia'])->name('licencias.suspender');
            Route::patch('/{empresa}/licencias/{licencia}/revocar', [EmpresaLicenciaController::class, 'revocar'])->whereNumber(['empresa', 'licencia'])->name('licencias.revocar');
            Route::patch('/{empresa}/licencias/{licencia}/reactivar', [EmpresaLicenciaController::class, 'reactivar'])->whereNumber(['empresa', 'licencia'])->name('licencias.reactivar');

            // Nóminas (fase 4): plantilla, subida con vista previa, confirmación en cola y errores en CSV
            Route::get('/{empresa}/nominas', [NominaController::class, 'index'])->whereNumber('empresa')->name('nominas.index');
            Route::get('/{empresa}/nominas/plantilla', [NominaController::class, 'plantilla'])->whereNumber('empresa')->name('nominas.plantilla');
            Route::post('/{empresa}/nominas', [NominaController::class, 'store'])->whereNumber('empresa')->middleware('throttle:20,1')->name('nominas.store');
            Route::get('/{empresa}/nominas/{carga}', [NominaController::class, 'show'])->whereNumber(['empresa', 'carga'])->name('nominas.show');
            Route::post('/{empresa}/nominas/{carga}/confirmar', [NominaController::class, 'confirmar'])->whereNumber(['empresa', 'carga'])->name('nominas.confirmar');
            Route::post('/{empresa}/nominas/{carga}/descartar', [NominaController::class, 'descartar'])->whereNumber(['empresa', 'carga'])->name('nominas.descartar');
            Route::get('/{empresa}/nominas/{carga}/errores', [NominaController::class, 'errores'])->whereNumber(['empresa', 'carga'])->name('nominas.errores');

            // Vinculación con Systeme.io (etiqueta corporativa vía cola; subcuenta como dato manual)
            Route::post('/{empresa}/systeme/vincular', [EmpresaSystemeController::class, 'vincular'])->whereNumber('empresa')->middleware('throttle:10,1')->name('systeme.vincular');
            Route::patch('/{empresa}/systeme/subcuenta', [EmpresaSystemeController::class, 'subcuenta'])->whereNumber('empresa')->name('systeme.subcuenta');
        });

    // Módulo: Programas / Cursos
    Route::prefix('programas')->name('programas.')->group(function () {
        Route::get('/',           [ProgramaController::class, 'index'])
            ->middleware('can:view-programas')
            ->name('index');
        Route::post('/sincronizar', [ProgramaController::class, 'sync'])
            ->middleware('can:manage-programas')
            ->name('sync');
        Route::get('/{programa}', [ProgramaController::class, 'show'])
            ->middleware('can:view-programas')
            ->name('show');
        Route::patch('/{programa}', [ProgramaController::class, 'update'])
            ->middleware('can:manage-programas')
            ->name('update');

        // Cuestionario de un módulo (uno por módulo; se responde al terminarlo)
        Route::prefix('/{programa}/modulos/{modulo}/cuestionario')
            ->name('cuestionario.')
            ->whereNumber(['programa', 'modulo'])
            ->group(function () {
                Route::middleware('can:view-programas')->group(function () {
                    Route::get('/', [CuestionarioController::class, 'show'])->name('show');
                    Route::get('/vista-previa', [CuestionarioController::class, 'vistaPrevia'])->name('vista-previa');
                });

                Route::middleware('can:manage-programas')->group(function () {
                    Route::post('/', [CuestionarioController::class, 'store'])->name('store');
                    Route::patch('/', [CuestionarioController::class, 'update'])->name('update');
                    Route::post('/publicar', [CuestionarioController::class, 'publicar'])->name('publicar');
                    Route::post('/despublicar', [CuestionarioController::class, 'despublicar'])->name('despublicar');
                    Route::get('/preguntas/nueva', [CuestionarioController::class, 'crearPregunta'])->name('preguntas.create');
                    Route::post('/preguntas', [CuestionarioController::class, 'guardarPregunta'])->name('preguntas.store');
                    Route::get('/preguntas/{pregunta}/editar', [CuestionarioController::class, 'editarPregunta'])->whereNumber('pregunta')->name('preguntas.edit');
                    Route::put('/preguntas/{pregunta}', [CuestionarioController::class, 'actualizarPregunta'])->whereNumber('pregunta')->name('preguntas.update');
                    Route::patch('/preguntas/{pregunta}/mover', [CuestionarioController::class, 'moverPregunta'])->whereNumber('pregunta')->name('preguntas.mover');
                    Route::delete('/preguntas/{pregunta}', [CuestionarioController::class, 'eliminarPregunta'])->whereNumber('pregunta')->name('preguntas.destroy');

                    // Enlaces personales de los participantes
                    Route::middleware('throttle:30,1')->group(function () {
                        Route::post('/enlaces', [CuestionarioController::class, 'enviarEnlace'])->name('enlaces.enviar');
                        Route::post('/enlaces/completaron', [CuestionarioController::class, 'enviarACompletaron'])->name('enlaces.completaron');
                        Route::post('/intentos/{intento}/reenviar', [CuestionarioController::class, 'reenviarEnlace'])->whereNumber('intento')->name('intentos.reenviar');
                        Route::post('/intentos/{intento}/habilitar', [CuestionarioController::class, 'habilitarIntento'])->whereNumber('intento')->name('intentos.habilitar');
                    });
                });
            });
    });

    // Resultados de Evolución Consciente (copia de solo lectura de la planilla de Google): datos personales, solo administradores
    Route::prefix('evaluaciones-ec')->name('evaluaciones-ec.')->group(function () {
        Route::get('/', [EvaluacionesEcController::class, 'index'])->middleware('can:view-personas')->name('index');
        Route::get('/panel', [EvaluacionesEcController::class, 'panel'])->middleware('can:view-personas')->name('panel');
        Route::get('/vista-empresa/{empresa}', [EvaluacionesEcController::class, 'vistaEmpresa'])->whereNumber('empresa')->middleware('can:view-personas')->name('vista-empresa');
        Route::post('/empresas', [EvaluacionesEcController::class, 'asociarEmpresas'])->middleware(['can:view-personas', 'throttle:20,1'])->name('empresas');
        Route::post('/sincronizar', [EvaluacionesEcController::class, 'sincronizar'])->middleware(['can:manage-programas', 'throttle:6,1'])->name('sincronizar');
    });

    // Módulo: Cohortes (ediciones de un programa): las acciones se autorizan con CohortePolicy
    Route::prefix('cohortes')
        ->name('cohortes.')
        ->middleware('can:manage-cohortes')
        ->group(function () {
            Route::get('/', [CohorteController::class, 'index'])->name('index');
            Route::get('/nueva', [CohorteController::class, 'create'])->name('create');
            Route::post('/', [CohorteController::class, 'store'])->name('store');
            Route::get('/{cohorte}', [CohorteController::class, 'show'])->whereNumber('cohorte')->name('show');
            Route::get('/{cohorte}/editar', [CohorteController::class, 'edit'])->whereNumber('cohorte')->name('edit');
            Route::patch('/{cohorte}', [CohorteController::class, 'update'])->whereNumber('cohorte')->name('update');
            Route::patch('/{cohorte}/estado', [CohorteController::class, 'estado'])->whereNumber('cohorte')->name('estado');
            Route::delete('/{cohorte}', [CohorteController::class, 'destroy'])->whereNumber('cohorte')->name('destroy');
        });

    // Módulo: Ventas e ingresos (solo lectura de pagos aprobados)
    Route::get('/ventas', [VentaController::class, 'index'])
        ->middleware('can:view-ventas')
        ->name('ventas.index');

    // Módulo: Inscripciones (Bandeja de inscripciones de Systeme.io)
    // Reuniones agendadas desde la landing (datos personales y seguimiento comercial): administradores activos
    Route::prefix('reuniones')
        ->name('reuniones.')
        ->middleware('can:manage-reuniones')
        ->group(function () {
            Route::get('/', [ReunionController::class, 'index'])->name('index');
            Route::get('/{solicitud}', [ReunionController::class, 'show'])->whereUuid('solicitud')->name('show');
            Route::patch('/{solicitud}/seguimiento', [ReunionController::class, 'actualizarSeguimiento'])->whereUuid('solicitud')->name('seguimiento');
            Route::post('/{solicitud}/persona', [ReunionController::class, 'crearPersona'])->whereUuid('solicitud')->name('persona.crear');
            Route::post('/{solicitud}/persona/vincular', [ReunionController::class, 'vincularPersona'])->whereUuid('solicitud')->name('persona.vincular');
            Route::post('/{solicitud}/reserva', [ReunionController::class, 'vincularReserva'])->whereUuid('solicitud')->name('reserva.vincular');
            Route::post('/reservas/{reunion}/cancelar', [ReunionController::class, 'cancelar'])->whereNumber('reunion')->name('cancelar');
        });

    // Gestión de accesos: quién tiene acceso a qué curso y por qué vía (fase 1) y dar o quitar a mano el
    // acceso directo, con historial (fase 2); historial unificado de accesos por cualquier vía (fase 3). Solo administradores activos; los cambios van por la cola de Systeme.io.
    Route::prefix('accesos')
        ->name('accesos.')
        ->middleware('can:manage-accesos')
        ->group(function () {
            Route::get('/', [AccesoController::class, 'index'])->name('index');
            Route::get('/problemas', [AccesoController::class, 'problemas'])->name('problemas');
            Route::get('/historial', [AccesoController::class, 'historial'])->name('historial');
            Route::get('/historial/exportar', [AccesoController::class, 'exportarHistorial'])->middleware('throttle:10,1')->name('historial.exportar');

            Route::get('/dar', [AccesoController::class, 'otorgarForm'])->name('otorgar');
            Route::post('/dar', [AccesoController::class, 'otorgar'])->middleware('throttle:20,1')->name('otorgar.store');
            Route::get('/directos/{inscripcion}/quitar', [AccesoController::class, 'retirarForm'])->whereNumber('inscripcion')->name('retirar');
            Route::post('/directos/{inscripcion}/quitar', [AccesoController::class, 'retirar'])
                ->whereNumber('inscripcion')->middleware('throttle:20,1')->name('retirar.store');

            Route::post('/operaciones/{operacion}/reintentar', [AccesoController::class, 'reintentar'])
                ->whereNumber('operacion')->middleware('throttle:20,1')->name('operaciones.reintentar');
            Route::post('/operaciones/{operacion}/cancelar', [AccesoController::class, 'cancelar'])
                ->whereNumber('operacion')->middleware('throttle:20,1')->name('operaciones.cancelar');
        });

    // Equipo y permisos: cuentas del equipo interno y matriz de permisos. Solo administradores activos.
    Route::prefix('equipo')
        ->name('equipo.')
        ->middleware('can:manage-equipo')
        ->group(function () {
            Route::get('/', [EquipoController::class, 'index'])->name('index');
            Route::get('/permisos', [EquipoController::class, 'permisos'])->name('permisos');
            Route::get('/invitar', [EquipoController::class, 'create'])->name('create');
            Route::post('/', [EquipoController::class, 'store'])->middleware('throttle:20,1')->name('store');
            Route::get('/{usuario}', [EquipoController::class, 'show'])->whereNumber('usuario')->name('show');
            Route::patch('/{usuario}/rol', [EquipoController::class, 'rol'])->whereNumber('usuario')->name('rol');
            Route::post('/{usuario}/desactivar', [EquipoController::class, 'desactivar'])->whereNumber('usuario')->name('desactivar');
            Route::post('/{usuario}/reactivar', [EquipoController::class, 'reactivar'])->whereNumber('usuario')->name('reactivar');
            Route::post('/{usuario}/reenviar', [EquipoController::class, 'reenviar'])->whereNumber('usuario')->middleware('throttle:10,1')->name('reenviar');
            Route::post('/{usuario}/restablecer', [EquipoController::class, 'restablecer'])->whereNumber('usuario')->middleware('throttle:10,1')->name('restablecer');
        });

    // Historial de actividad: quién hizo qué (auditoria_acceso). Solo administradores activos.
    Route::prefix('actividad')
        ->name('actividad.')
        ->middleware('can:view-actividad')
        ->group(function () {
            Route::get('/', [ActividadController::class, 'index'])->name('index');
            Route::get('/exportar', [ActividadController::class, 'exportar'])->middleware('throttle:10,1')->name('exportar');
        });

    // Pagos: todos los pagos, cobros de contratos con empresas y saldos por cobrar. Solo administradores.
    Route::prefix('pagos')
        ->name('pagos.')
        ->middleware('can:manage-pagos')
        ->group(function () {
            Route::get('/', [PagoController::class, 'index'])->name('index');
            Route::get('/por-cobrar', [PagoController::class, 'porCobrar'])->name('por-cobrar');
            Route::get('/exportar', [PagoController::class, 'exportar'])->middleware('throttle:10,1')->name('exportar');
            Route::get('/contratos/{contrato}/registrar', [PagoController::class, 'create'])->whereNumber('contrato')->name('create');
            Route::post('/contratos/{contrato}', [PagoController::class, 'store'])->whereNumber('contrato')->middleware('throttle:20,1')->name('store');
            Route::get('/{pago}', [PagoController::class, 'show'])->whereNumber('pago')->name('show');
            Route::post('/{pago}/anular', [PagoController::class, 'anular'])->whereNumber('pago')->middleware('throttle:20,1')->name('anular');
        });

    // Configuración: estado del sistema (solo lectura) y correo de prueba. Solo administradores activos.
    Route::prefix('configuracion')
        ->name('configuracion.')
        ->middleware('can:view-configuracion')
        ->group(function () {
            Route::get('/', [ConfiguracionController::class, 'index'])->name('index');
            Route::post('/correo-prueba', [ConfiguracionController::class, 'correoPrueba'])->middleware('throttle:3,1')->name('correo-prueba');
        });

    // Reglas automáticas (fase 6): etiquetas de Systeme.io → acciones
    Route::prefix('automatizacion/reglas')
        ->name('reglas.')
        ->middleware('can:manage-reglas')
        ->group(function () {
            Route::get('/', [ReglaAutomaticaController::class, 'index'])->name('index');
            Route::get('/nueva', [ReglaAutomaticaController::class, 'create'])->name('create');
            Route::post('/', [ReglaAutomaticaController::class, 'store'])->name('store');
            Route::get('/{regla}/editar', [ReglaAutomaticaController::class, 'edit'])->whereNumber('regla')->name('edit');
            Route::patch('/{regla}', [ReglaAutomaticaController::class, 'update'])->whereNumber('regla')->name('update');
            Route::patch('/{regla}/activa', [ReglaAutomaticaController::class, 'alternar'])->whereNumber('regla')->name('alternar');
            Route::post('/{regla}/probar', [ReglaAutomaticaController::class, 'probar'])->whereNumber('regla')->name('probar');
        });

    // Privacidad (Ley 21.719): solicitudes de derechos de los titulares y acciones sobre sus datos
    Route::prefix('privacidad/solicitudes')
        ->name('privacidad.solicitudes.')
        ->middleware('can:manage-privacidad')
        ->group(function () {
            Route::get('/', [SolicitudDatosController::class, 'index'])->name('index');
            Route::get('/nueva', [SolicitudDatosController::class, 'create'])->name('create');
            Route::post('/', [SolicitudDatosController::class, 'store'])->name('store');
            Route::get('/{solicitud}', [SolicitudDatosController::class, 'show'])->whereNumber('solicitud')->name('show');
            Route::patch('/{solicitud}/responsable', [SolicitudDatosController::class, 'asignar'])->whereNumber('solicitud')->name('asignar');
            Route::patch('/{solicitud}/identidad', [SolicitudDatosController::class, 'identidad'])->whereNumber('solicitud')->name('identidad');
            Route::patch('/{solicitud}/prorroga', [SolicitudDatosController::class, 'prorroga'])->whereNumber('solicitud')->name('prorroga');
            Route::patch('/{solicitud}/respuesta', [SolicitudDatosController::class, 'responder'])->whereNumber('solicitud')->name('responder');

            Route::get('/{solicitud}/exportar', [SolicitudDatosAccionController::class, 'exportar'])->whereNumber('solicitud')->name('exportar');
            Route::get('/{solicitud}/rectificar', [SolicitudDatosAccionController::class, 'rectificarForm'])->whereNumber('solicitud')->name('rectificar.form');
            Route::patch('/{solicitud}/rectificar', [SolicitudDatosAccionController::class, 'rectificar'])->whereNumber('solicitud')->name('rectificar');
            Route::post('/{solicitud}/bloqueo', [SolicitudDatosAccionController::class, 'bloquear'])->whereNumber('solicitud')->name('bloquear');
            Route::delete('/{solicitud}/bloqueo', [SolicitudDatosAccionController::class, 'desbloquear'])->whereNumber('solicitud')->name('desbloquear');
            Route::post('/{solicitud}/anonimizar', [SolicitudDatosAccionController::class, 'anonimizar'])->whereNumber('solicitud')->middleware('throttle:5,1')->name('anonimizar');
        });

    Route::prefix('inscripciones')
        ->name('inscripciones.')
        ->middleware('can:manage-inscripciones')
        ->group(function () {
            Route::get('/', [InscripcionController::class, 'index'])->name('index');
            Route::post('/sincronizar', [InscripcionController::class, 'sync'])->name('sync');
            Route::post('/importar-alumnos', [InscripcionController::class, 'importAlumnos'])->name('import-alumnos');
        });
});

// Webhooks de desarrolladores de Systeme.io (firmados): etiquetas → reglas automáticas, ventas → venta/pago
Route::post('/webhooks/systeme/eventos', SystemeEventosController::class)
    ->middleware('throttle:240,1')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->name('webhooks.systeme.eventos');

// Webhooks de las automatizaciones de Systeme.io (matrícula en curso, módulo completado, etc.)
Route::post('/webhooks/systeme', SystemeWebhookController::class)
    ->middleware('throttle:120,1')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->name('webhooks.systeme');
