<?php

namespace App\Console\Commands;

use App\Services\Systeme\OperacionesSysteme;
use Illuminate\Console\Command;

/**
 * Respaldo del programador: vuelve a despachar las operaciones de Systeme.io vencidas
 * (reintentos tras 429/5xx) y rescata las que quedaron «en_proceso» por un corte del worker.
 */
class SystemeProcesarOperaciones extends Command
{
    protected $signature = 'systeme:procesar-operaciones {--limite=100 : Máximo de operaciones a despachar}';

    protected $description = 'Despacha a la cola las operaciones pendientes hacia Systeme.io';

    public function handle(OperacionesSysteme $operaciones): int
    {
        $n = $operaciones->despacharPendientes(max(1, (int) $this->option('limite')));
        $this->info($n === 0 ? 'No hay operaciones pendientes.' : "Operaciones despachadas: {$n}.");

        return self::SUCCESS;
    }
}
