<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Respaldo completo de la base MySQL/MariaDB (tablas, vistas y triggers) en un .sql.gz con fecha,
 * en storage/app/private/respaldos (fuera de public y del repositorio). Borra los de más de --dias.
 *
 * Contiene datos personales: en el servidor, copiar además fuera de la máquina (otro disco o
 * almacenamiento externo cifrado). Restaurar: gunzip -c archivo.sql.gz | mysql -u usuario -p base
 */
class RespaldoBase extends Command
{
    protected $signature = 'respaldo:base {--dias= : Días que se conservan los respaldos (por defecto RESPALDO_DIAS o 14)}';

    protected $description = 'Respalda la base de datos en un archivo .sql.gz y borra los respaldos antiguos';

    public function handle(): int
    {
        $conexion = config('database.default');
        $cfg = config("database.connections.{$conexion}");
        if (! in_array($cfg['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            $this->error("El respaldo es para MySQL/MariaDB; la conexión «{$conexion}» usa {$cfg['driver']}.");

            return self::FAILURE;
        }

        $carpeta = (string) config('database.respaldo.carpeta');
        File::ensureDirectoryExists($carpeta, 0700);
        $archivo = $carpeta . DIRECTORY_SEPARATOR . $cfg['database'] . '-' . now()->format('Y-m-d_His') . '.sql.gz';

        try {
            $tamano = $this->volcar($cfg, $archivo);
        } catch (Throwable $e) {
            File::delete($archivo);
            Log::error('Respaldo de la base fallido: ' . $e->getMessage());
            $this->error('No se pudo respaldar: ' . $e->getMessage());

            return self::FAILURE;
        }

        $borrados = $this->borrarAntiguos($carpeta, (int) ($this->option('dias') ?? config('database.respaldo.dias')));
        Log::info('Respaldo de la base creado', ['archivo' => basename($archivo), 'bytes' => $tamano, 'borrados' => $borrados]);
        $this->info(sprintf('Respaldo creado: %s (%s KB). Respaldos antiguos borrados: %d.', basename($archivo), number_format($tamano / 1024, 0, ',', '.'), $borrados));

        return self::SUCCESS;
    }

    /** Ejecuta mysqldump y comprime su salida a medida que llega. Devuelve el tamaño del archivo. */
    private function volcar(array $cfg, string $archivo): int
    {
        $comando = [
            (string) config('database.respaldo.binario'),
            '--host=' . $cfg['host'], '--port=' . $cfg['port'], '--user=' . $cfg['username'],
            '--single-transaction', '--quick', '--routines', '--triggers', '--events', '--hex-blob',
            '--default-character-set=utf8mb4', '--tz-utc',
            $cfg['database'],
        ];
        if (filled($cfg['unix_socket'] ?? null)) {
            $comando[] = '--socket=' . $cfg['unix_socket'];
        }

        // La contraseña va por variable de entorno, no en la línea de comandos (visible en la lista de procesos)
        $proceso = new Process($comando, null, ['MYSQL_PWD' => (string) $cfg['password']], null, 3600);
        $gz = gzopen($archivo, 'wb6');
        $final = '';
        $errores = '';
        $proceso->run(function (string $tipo, string $datos) use ($gz, &$final, &$errores) {
            if ($tipo === Process::OUT) {
                gzwrite($gz, $datos);
                $final = substr($final . $datos, -200);
            } else {
                $errores .= $datos;
            }
        });
        gzclose($gz);

        if (! $proceso->isSuccessful()) {
            throw new \RuntimeException(trim($errores) ?: 'mysqldump terminó con código ' . $proceso->getExitCode());
        }
        // mysqldump termina con «-- Dump completed»: si falta, el archivo quedó cortado
        if (! str_contains($final, 'Dump completed')) {
            throw new \RuntimeException('el archivo quedó incompleto');
        }

        return (int) filesize($archivo);
    }

    private function borrarAntiguos(string $carpeta, int $dias): int
    {
        if ($dias < 1) {
            return 0;
        }
        $limite = now()->subDays($dias)->getTimestamp();
        $borrados = 0;
        foreach (File::glob($carpeta . DIRECTORY_SEPARATOR . '*.sql.gz') as $f) {
            if (File::lastModified($f) < $limite) {
                File::delete($f);
                $borrados++;
            }
        }

        return $borrados;
    }
}
