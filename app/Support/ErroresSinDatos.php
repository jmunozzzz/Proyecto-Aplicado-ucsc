<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * Los errores de base de datos de Laravel incluyen los valores de la consulta (correos, RUT,
 * teléfonos…). Este registro guarda el SQL con «?» en lugar de los valores y quita del mensaje
 * del motor los textos entre comillas (p. ej. «Duplicate entry 'ana@…' for key»).
 */
class ErroresSinDatos
{
    public static function reportar(QueryException $e): void
    {
        Log::error('Error de base de datos: ' . self::mensaje($e), [
            'sql'    => $e->getSql(),
            'codigo' => $e->errorInfo[1] ?? $e->getCode(),
            'en'     => self::origen($e),
        ]);
    }

    /** Mensaje del motor sin valores: lo que va entre comillas simples se reemplaza por «?». */
    public static function mensaje(QueryException $e): string
    {
        $mensaje = (string) ($e->errorInfo[2] ?? $e->getPrevious()?->getMessage() ?? 'sin detalle');

        return preg_replace("/'(?:[^'\\\\]|\\\\.)*'/u", "'?'", $mensaje);
    }

    /** Primer archivo de la aplicación en la traza (sin vendor), para ubicar el error. */
    private static function origen(QueryException $e): ?string
    {
        foreach ($e->getTrace() as $paso) {
            $archivo = $paso['file'] ?? '';
            if ($archivo !== '' && ! str_contains($archivo, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)) {
                return str_replace(base_path() . DIRECTORY_SEPARATOR, '', $archivo) . ':' . ($paso['line'] ?? '?');
            }
        }

        return null;
    }
}
