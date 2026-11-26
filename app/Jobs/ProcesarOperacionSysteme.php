<?php

namespace App\Jobs;

use App\Services\Systeme\OperacionesSysteme;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Ejecuta una operación de `operacion_systeme`. Los reintentos (429, errores 5xx) los gestiona la
 * propia operación con `disponible_en`, por eso el trabajo se intenta una sola vez.
 */
class ProcesarOperacionSysteme implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 60;

    public function __construct(public int $operacionId)
    {
        $this->afterCommit();
    }

    public function handle(OperacionesSysteme $operaciones): void
    {
        $operaciones->ejecutar($this->operacionId);
    }
}
