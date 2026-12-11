<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Reintentos de la cola saliente hacia Systeme.io (requiere `php artisan schedule:run` cada minuto)
Schedule::command('systeme:procesar-operaciones')->everyMinute()->withoutOverlapping();

// Reportes programados de las empresas (fase 6): revisa cada minuto los turnos vencidos
Schedule::command('reportes:enviar')->everyMinute()->withoutOverlapping();

// Evaluaciones por módulo: recordatorio único a los 3 días del enlace si no se ha respondido
Schedule::command('evaluaciones:recordar')->hourly()->withoutOverlapping();

// Resultados de Evolución Consciente (Google Forms + Apps Script): copia de solo lectura cada 15 minutos
Schedule::command('ec:sincronizar')->everyFifteenMinutes()->withoutOverlapping();
