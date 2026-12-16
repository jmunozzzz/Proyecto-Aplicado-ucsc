<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Regenera database/schema/mysql-schema.sql: la estructura completa de la base (tablas, vistas, triggers
 * y CHECK, sin datos) con la lista de migraciones ya aplicadas. En una base vacía, «php artisan migrate»
 * carga este archivo primero y después corre solo las migraciones nuevas.
 *
 * Es necesario porque el esquema original vino de un script SQL externo: las migraciones solas no
 * crean persona, empresa, programa, etc. Correrlo después de cada migración nueva y versionar el archivo.
 */
class EsquemaActualizar extends Command
{
    protected $signature = 'esquema:actualizar';

    protected $description = 'Vuelca la estructura de la base a database/schema (sin datos ni DEFINER)';

    public function handle(): int
    {
        // mysqldump/mysql deben estar en el PATH; en Windows con XAMPP se agrega la carpeta de RESPALDO_MYSQLDUMP
        $binario = (string) config('database.respaldo.binario');
        if (str_contains($binario, '/') || str_contains($binario, '\\')) {
            putenv('PATH=' . dirname($binario) . PATH_SEPARATOR . getenv('PATH'));
        }

        if ($this->call('schema:dump') !== self::SUCCESS) {
            return self::FAILURE;
        }

        $archivo = database_path('schema/' . config('database.default') . '-schema.sql');
        $sql = File::get($archivo);
        // Sin DEFINER: los triggers y vistas quedan a nombre del usuario que los crea (en el servidor no es root)
        $sql = preg_replace('~/\*!50017 DEFINER=`[^`]*`@`[^`]*`\s*\*/\s*~', '', $sql);
        $sql = preg_replace('~DEFINER=`[^`]*`@`[^`]*`\s*~', '', $sql);
        File::put($archivo, $sql);

        $this->info('Esquema actualizado: ' . str_replace(base_path() . DIRECTORY_SEPARATOR, '', $archivo)
            . ' (' . substr_count($sql, 'CREATE TABLE') . ' tablas, ' . preg_match_all('/\bTRIGGER\s+`?\w+`?\s+(BEFORE|AFTER)\b/i', $sql) . ' triggers).');

        return self::SUCCESS;
    }
}
