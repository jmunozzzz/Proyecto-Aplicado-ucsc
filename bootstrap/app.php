<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectUsersTo(fn () => route('dashboard'));

        // Túnel local (ngrok): el agente reenvía desde 127.0.0.1 con X-Forwarded-*. Confiar solo en el propio
        // equipo permite que Laravel genere enlaces https con el dominio del túnel y vea la IP real del visitante
        // (los límites del formulario de contacto son por IP). En un hosting real, ajustar a la IP de su proxy.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        // Recuadro de evaluación incrustado en las lecciones de Systeme.io: dentro de un iframe de otro
        // dominio el navegador no envía la cookie de sesión, así que el token CSRF no se puede validar.
        // El formulario solo pide reenviar un enlace al correo registrado (no cambia nada ni revela datos).
        $middleware->validateCsrfTokens(except: ['evaluacion/modulo/*/acceso']);

        // Historial de actividad: acciones del panel que se auditan por ruta (config/actividad.php)
        $middleware->web(append: [\App\Http\Middleware\RegistrarActividad::class]);

        // Fase 5: aislamiento entre el Portal de RRHH (cuentas de una empresa) y el panel interno
        $middleware->alias([
            'portal.empresa' => \App\Http\Middleware\AsegurarPortalEmpresa::class,
            'panel.interno'  => \App\Http\Middleware\AsegurarPanelInterno::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Errores de base de datos al log sin los valores de la consulta (datos personales)
        $exceptions->report(function (\Illuminate\Database\QueryException $e) {
            \App\Support\ErroresSinDatos::reportar($e);

            return false;
        });
    })->create();
