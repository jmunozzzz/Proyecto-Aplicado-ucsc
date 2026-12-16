<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Support\RegistroTareas;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Reintentos de la cola saliente hacia Systeme.io (requiere `php artisan schedule:run` cada minuto)
RegistroTareas::vigilar(Schedule::command('systeme:procesar-operaciones')->everyMinute()->withoutOverlapping(), 'systeme:procesar-operaciones');

// Reportes programados de las empresas (fase 6): revisa cada minuto los turnos vencidos
RegistroTareas::vigilar(Schedule::command('reportes:enviar')->everyMinute()->withoutOverlapping(), 'reportes:enviar');

// Evaluaciones por módulo: recordatorio único a los 3 días del enlace si no se ha respondido
RegistroTareas::vigilar(Schedule::command('evaluaciones:recordar')->hourly()->withoutOverlapping(), 'evaluaciones:recordar');

// Resultados de Evolución Consciente (Google Forms + Apps Script): copia de solo lectura cada 15 minutos
RegistroTareas::vigilar(Schedule::command('ec:sincronizar')->everyFifteenMinutes()->withoutOverlapping(), 'ec:sincronizar');

// Respaldo de la base todos los días a las 03:00 de Chile (storage/app/private/respaldos, 14 días)
RegistroTareas::vigilar(Schedule::command('respaldo:base')->dailyAt('03:00')->timezone('America/Santiago')->withoutOverlapping(), 'respaldo:base');
