<?php

namespace App\Support;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Última ejecución de cada tarea programada (routes/console.php), para la pantalla de Configuración:
 * cuándo empezó, cuándo terminó y si terminó bien. Se guarda en la caché (sin datos personales) y
 * nunca interrumpe la tarea.
 */
class RegistroTareas
{
    /** Tareas que se vigilan: comando → [nombre visible, minutos esperados entre ejecuciones]. */
    public const TAREAS = [
        'systeme:procesar-operaciones' => ['Cola de operaciones de Systeme.io', 1],
        'reportes:enviar'              => ['Envío de reportes programados', 1],
        'evaluaciones:recordar'        => ['Recordatorios de evaluaciones', 60],
        'ec:sincronizar'               => ['Sincronización de Evaluaciones EC', 15],
        'respaldo:base'                => ['Respaldo diario de la base de datos', 1440],
    ];

    /** Deja registro de cada ejecución de una tarea del calendario (routes/console.php). */
    public static function vigilar(Event $tarea, string $comando): Event
    {
        return $tarea
            ->before(fn () => self::inicio($comando))
            ->onSuccess(fn () => self::fin($comando, true))
            ->onFailure(fn () => self::fin($comando, false));
    }

    public static function inicio(string $comando): void
    {
        self::guardar($comando, ['inicio' => now()->toIso8601String()]);
    }

    public static function fin(string $comando, bool $ok): void
    {
        self::guardar($comando, ['fin' => now()->toIso8601String(), 'ok' => $ok]);
    }

    /** @return array{inicio: ?Carbon, fin: ?Carbon, ok: ?bool} */
    public static function ultima(string $comando): array
    {
        try {
            $datos = (array) Cache::get(self::clave($comando), []);
        } catch (Throwable) {
            $datos = [];
        }

        return [
            'inicio' => isset($datos['inicio']) ? Carbon::parse($datos['inicio']) : null,
            'fin'    => isset($datos['fin']) ? Carbon::parse($datos['fin']) : null,
            'ok'     => $datos['ok'] ?? null,
        ];
    }

    private static function guardar(string $comando, array $cambios): void
    {
        try {
            Cache::forever(self::clave($comando), array_merge((array) Cache::get(self::clave($comando), []), $cambios));
        } catch (Throwable) {
            // La vigilancia nunca interrumpe la tarea
        }
    }

    private static function clave(string $comando): string
    {
        return 'tareas:ultima:' . $comando;
    }
}
