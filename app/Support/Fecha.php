<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Fechas: la base guarda en UTC y el panel muestra la hora de Chile (config app.zona_visible).
 * - Fecha::local($valor) → Carbon en hora de Chile (acepta Carbon, texto de la base o null).
 * - Fecha::inicioDia('2026-12-16') / finDia(...) → límites UTC de ese día en Chile, para filtros.
 * En las vistas también existe el atajo $fecha->local().
 */
class Fecha
{
    public static function zona(): string
    {
        return (string) config('app.zona_visible', 'America/Santiago');
    }

    public static function local(CarbonInterface|string|null $valor): ?Carbon
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return Carbon::parse($valor instanceof CarbonInterface ? $valor : (string) $valor, 'UTC')->setTimezone(self::zona());
    }

    /** «d/m/Y H:i» en hora de Chile, o el texto alternativo. */
    public static function hora(CarbonInterface|string|null $valor, string $siVacio = '—'): string
    {
        return self::local($valor)?->format('d/m/Y H:i') ?? $siVacio;
    }

    /** Inicio (UTC) del día Y-m-d en hora de Chile; null si no es una fecha válida. */
    public static function inicioDia(?string $dia): ?Carbon
    {
        return self::dia($dia)?->startOfDay()->utc();
    }

    /** Inicio (UTC) del día siguiente al Y-m-d en Chile: usar con «<». */
    public static function finDia(?string $dia): ?Carbon
    {
        return self::dia($dia)?->addDay()->startOfDay()->utc();
    }

    private static function dia(?string $dia): ?Carbon
    {
        if ($dia === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dia)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $dia, self::zona());
        } catch (Throwable) {
            return null;
        }
    }
}
