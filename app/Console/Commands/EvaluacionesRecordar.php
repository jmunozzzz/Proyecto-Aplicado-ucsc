<?php

namespace App\Console\Commands;

use App\Services\Cuestionarios\GestionIntentos;
use Illuminate\Console\Command;
use Throwable;

/**
 * Envía el recordatorio único de las evaluaciones por módulo que siguen sin responder a los
 * GestionIntentos::DIAS_RECORDATORIO días del enlace. Lo ejecuta el programador cada hora.
 * Los enlaces se arman con APP_URL (en producción debe ser el dominio público con https).
 */
class EvaluacionesRecordar extends Command
{
    protected $signature = 'evaluaciones:recordar {--limite=200 : Máximo de recordatorios por ejecución}';

    protected $description = 'Envía el recordatorio de las evaluaciones por módulo pendientes';

    public function handle(GestionIntentos $intentos): int
    {
        $enviados = 0;
        $fallidos = 0;

        foreach ($intentos->porRecordar()->orderBy('correo_enviado_en')->limit(max(1, (int) $this->option('limite')))->get() as $intento) {
            try {
                $enviados += $intentos->recordar($intento) ? 1 : 0;
            } catch (Throwable $e) {
                $fallidos++;
                report($e);
            }
        }

        $this->info("Recordatorios enviados: {$enviados}." . ($fallidos > 0 ? " Con error: {$fallidos}." : ''));

        return $fallidos > 0 ? self::FAILURE : self::SUCCESS;
    }
}
