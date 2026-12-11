<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Genera el token compartido con el doGet de Apps Script y lo guarda en el .env como
 * EC_APPS_SCRIPT_TOKEN. Lo muestra una vez para copiarlo en Apps Script → Configuración del
 * proyecto → Propiedades del script → APP_NM_TOKEN. Si ya existe, no lo reemplaza sin --reemplazar.
 */
class EcGenerarToken extends Command
{
    protected $signature = 'ec:generar-token {--reemplazar : Reemplaza el token existente (el anterior deja de servir)}';

    protected $description = 'Genera el token para leer el doGet de Evolución Consciente y lo guarda en el .env';

    public function handle(): int
    {
        $ruta = $this->laravel->environmentFilePath();
        $contenido = is_file($ruta) ? (string) file_get_contents($ruta) : '';
        $existe = preg_match('/^EC_APPS_SCRIPT_TOKEN=(.+)$/m', $contenido, $m) === 1 && trim($m[1]) !== '';

        if ($existe && ! $this->option('reemplazar')) {
            $this->warn('Ya hay un EC_APPS_SCRIPT_TOKEN en el .env. Para crear otro usa --reemplazar (deberás cambiarlo también en Apps Script).');

            return self::FAILURE;
        }

        $token = bin2hex(random_bytes(32));
        $linea = 'EC_APPS_SCRIPT_TOKEN=' . $token;
        $contenido = preg_match('/^EC_APPS_SCRIPT_TOKEN=.*$/m', $contenido)
            ? preg_replace('/^EC_APPS_SCRIPT_TOKEN=.*$/m', $linea, $contenido)
            : rtrim($contenido, "\r\n") . PHP_EOL . PHP_EOL . '# Token del doGet de Evolución Consciente (igual a APP_NM_TOKEN en Apps Script)' . PHP_EOL . $linea . PHP_EOL;
        file_put_contents($ruta, $contenido);

        $this->info('Token guardado en el .env (EC_APPS_SCRIPT_TOKEN).');
        $this->line('Cópialo en Apps Script → Configuración del proyecto → Propiedades del script, con el nombre APP_NM_TOKEN:');
        $this->newLine();
        $this->line($token);
        $this->newLine();
        $this->line('No lo compartas por chat ni correo. Si se filtra, genera otro con --reemplazar y actualízalo en Apps Script.');

        return self::SUCCESS;
    }
}
