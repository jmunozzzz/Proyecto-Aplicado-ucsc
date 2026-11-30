<?php

namespace App\Services\Cuestionarios;

use InvalidArgumentException;

/**
 * Escala chilena de 1,0 a 7,0 con exigencia (por defecto 60 %): el logro igual a la exigencia es
 * la nota 4,0 (aprobación). Tramos lineales:
 *   logro < exigencia  → 1 + 3 × logro / exigencia
 *   logro ≥ exigencia  → 4 + 3 × (logro − exigencia) / (1 − exigencia)
 * La nota se redondea a un decimal.
 */
class EscalaNota
{
    public const NOTA_MIN = 1.0;
    public const NOTA_APROBACION = 4.0;
    public const NOTA_MAX = 7.0;

    public static function nota(int|float $puntaje, int|float $total, int|float $exigenciaPct = 60): float
    {
        if ($total <= 0) {
            throw new InvalidArgumentException('El puntaje total debe ser mayor que cero.');
        }
        if ($exigenciaPct <= 0 || $exigenciaPct >= 100) {
            throw new InvalidArgumentException('La exigencia debe estar entre 0 y 100 (sin incluirlos).');
        }

        $logro = max(0.0, min(1.0, $puntaje / $total));
        $exigencia = $exigenciaPct / 100;

        $nota = $logro < $exigencia
            ? 1 + 3 * $logro / $exigencia
            : 4 + 3 * ($logro - $exigencia) / (1 - $exigencia);

        // Se suma un margen mínimo para que 4,45 no quede en 4,4 por la representación binaria.
        return round($nota + 1e-9, 1);
    }

    public static function aprueba(float $nota): bool
    {
        return $nota >= self::NOTA_APROBACION;
    }

    /** Puntaje mínimo para obtener la nota 4,0. */
    public static function puntajeMinimoAprobacion(int $total, int|float $exigenciaPct = 60): int
    {
        for ($p = 0; $p <= $total; $p++) {
            if (self::aprueba(self::nota($p, $total, $exigenciaPct))) {
                return $p;
            }
        }

        return $total;
    }

    /**
     * Tabla de conversión puntaje → nota.
     *
     * @return list<array{puntaje: int, logro: float, nota: float}>
     */
    public static function tabla(int $total, int|float $exigenciaPct = 60): array
    {
        $filas = [];
        for ($p = $total; $p >= 0; $p--) {
            $filas[] = ['puntaje' => $p, 'logro' => round($p / $total * 100, 1), 'nota' => self::nota($p, $total, $exigenciaPct)];
        }

        return $filas;
    }

    public static function formato(float $nota): string
    {
        return number_format($nota, 1, ',', '');
    }
}
