<?php

namespace App\Support;

/** Formato y lectura de importes: «1.500.000 CLP», «1.250,50 USD». Nunca mezcla monedas. */
class Dinero
{
    public static function sinDecimales(string $moneda): bool
    {
        return in_array(strtoupper($moneda), (array) config('services.systeme.ventas_monedas_sin_decimales', ['CLP']), true);
    }

    public static function formato(string|float|int|null $valor, string $moneda): string
    {
        return self::numero($valor, $moneda) . ' ' . $moneda;
    }

    /** Solo el número («1.500.000», «1.250,50»), para cuando la moneda se muestra aparte. */
    public static function numero(string|float|int|null $valor, string $moneda): string
    {
        return number_format((float) $valor, self::sinDecimales($moneda) ? 0 : 2, ',', '.');
    }

    /**
     * Lee lo que escribe una persona: «1.500.000», «1500000», «1.250,50» o «1250.50».
     * Devuelve el número con punto decimal o null si no es un importe.
     */
    public static function leer(?string $texto, string $moneda): ?string
    {
        $t = preg_replace('/[\s$]/u', '', (string) $texto);
        if ($t === '' || ! preg_match('/^\d[\d.,]*$/', $t)) {
            return null;
        }

        if (self::sinDecimales($moneda)) {
            // Sin decimales: los puntos y comas solo pueden ser separadores de miles
            if (preg_match('/[.,]\d{1,2}$/', $t)) {
                return null;
            }
            $t = str_replace(['.', ','], '', $t);
        } elseif (str_contains($t, ',')) {
            $t = str_replace(',', '.', str_replace('.', '', $t));
        } elseif (substr_count($t, '.') > 1) {
            $t = str_replace('.', '', $t);
        }

        return is_numeric($t) ? bcadd($t, '0', 2) : null;
    }
}
