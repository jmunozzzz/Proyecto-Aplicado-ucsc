<?php

namespace App\Console\Commands;

use App\Services\Automatizacion\EnvioReportes;
use Illuminate\Console\Command;

/** Envía los reportes programados cuyo turno venció (programado cada minuto en routes/console.php). */
class EnviarReportes extends Command
{
    protected $signature = 'reportes:enviar';

    protected $description = 'Envía por correo los reportes programados vencidos y agenda el siguiente turno';

    public function handle(EnvioReportes $envio): int
    {
        $r = $envio->enviarPendientes();
        $this->info($r['procesados'] === 0
            ? 'No hay reportes por enviar.'
            : "Reportes procesados: {$r['procesados']} (enviados: {$r['enviados']}, fallidos: {$r['fallidos']}).");

        return self::SUCCESS;
    }
}
