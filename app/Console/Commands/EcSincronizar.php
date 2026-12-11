<?php

namespace App\Console\Commands;

use App\Models\EcSincronizacion;
use App\Services\EvaluacionesEc\SincronizacionEc;
use Illuminate\Console\Command;

/**
 * Copia los resultados de Evolución Consciente (doGet de Apps Script) a App NM.
 * Lo ejecuta el programador cada 15 minutos; también hay un botón en el panel.
 */
class EcSincronizar extends Command
{
    protected $signature = 'ec:sincronizar';

    protected $description = 'Sincroniza los resultados de Evolución Consciente desde la planilla de Google (solo lectura)';

    public function handle(SincronizacionEc $sincronizacion): int
    {
        $registro = $sincronizacion->sincronizar('programada');

        if ($registro->estado !== EcSincronizacion::ESTADO_OK) {
            $this->error('Sincronización fallida: ' . $registro->error);

            return self::FAILURE;
        }

        $this->info("Sincronizado. Quizzes vigentes: {$registro->quizzes} · Liderazgo vigentes: {$registro->liderazgo}.");
        $this->line("Nuevos: {$registro->nuevos} · Actualizados: {$registro->actualizados} · Retirados: {$registro->retirados} · Sin vincular a una persona: {$registro->sin_vincular}.");
        if ($registro->excluidos > 0) {
            $this->warn("Omitidas {$registro->excluidos} filas de personas que pidieron la supresión de sus datos; hay que borrarlas en la planilla: "
                . implode(', ', $registro->excluidos_ids ?? []) . '.');
        }

        return self::SUCCESS;
    }
}
