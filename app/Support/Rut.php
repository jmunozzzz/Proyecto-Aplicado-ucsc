<?php

namespace App\Support;

/**
 * RUT chileno: normalización al formato que exige la tabla `empresa`
 * (CHECK `rut` regexp '^[0-9]{7,8}-[0-9K]$'), validación del dígito verificador
 * (módulo 11) y formato de presentación con puntos.
 */
final class Rut
{
    /** "12.345.678-k", "12345678k" o " 12345678-K " → "12345678-K". Devuelve el texto tal cual si no tiene forma de RUT. */
    public static function normalizar(?string $rut): string
    {
        $limpio = strtoupper((string) preg_replace('/[^0-9kK]/', '', (string) $rut));

        if (strlen($limpio) < 2) {
            return trim((string) $rut);
        }

        return substr($limpio, 0, -1) . '-' . substr($limpio, -1);
    }

    /** Formato y dígito verificador válidos (espera el RUT ya normalizado). */
    public static function esValido(string $rut): bool
    {
        if (! preg_match('/^([0-9]{7,8})-([0-9K])$/', $rut, $m)) {
            return false;
        }

        return self::digitoVerificador($m[1]) === $m[2];
    }

    public static function digitoVerificador(string $cuerpo): string
    {
        $suma = 0;
        $factor = 2;
        for ($i = strlen($cuerpo) - 1; $i >= 0; $i--) {
            $suma += (int) $cuerpo[$i] * $factor;
            $factor = $factor === 7 ? 2 : $factor + 1;
        }
        $resto = 11 - ($suma % 11);

        return match ($resto) {
            11 => '0',
            10 => 'K',
            default => (string) $resto,
        };
    }

    /** "12345678-K" → "12.345.678-K" (solo presentación). */
    public static function formatear(?string $rut): string
    {
        if (! is_string($rut) || ! preg_match('/^([0-9]{7,8})-([0-9K])$/', $rut, $m)) {
            return (string) $rut;
        }

        return number_format((int) $m[1], 0, ',', '.') . '-' . $m[2];
    }
}
