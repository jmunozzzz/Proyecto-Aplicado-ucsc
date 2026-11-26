<?php

namespace App\Jobs;

use App\Services\Nominas\GestionCargasNomina;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Procesa una carga de nómina confirmada. Un solo intento: la carga registra su propio
 * resultado (completada, con errores o fallida) y no se reprocesa sola.
 */
class ProcesarCargaNomina implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 900;

    public function __construct(public int $cargaId)
    {
        $this->afterCommit();
    }

    public function handle(GestionCargasNomina $cargas): void
    {
        $cargas->procesar($this->cargaId);
    }
}
