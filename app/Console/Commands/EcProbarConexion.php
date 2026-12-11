<?php

namespace App\Console\Commands;

use App\Services\EvaluacionesEc\ClienteEvaluacionesEc;
use App\Services\EvaluacionesEc\EvaluacionesEcException;
use Illuminate\Console\Command;

/**
 * Comprueba la lectura del doGet de Evolución Consciente. Muestra solo conteos (por módulo, por
 * estado de validación) y nombres de columnas o dimensiones: ningún correo ni dato de una persona.
 */
class EcProbarConexion extends Command
{
    protected $signature = 'ec:probar-conexion';

    protected $description = 'Prueba la lectura de los resultados de Evolución Consciente (doGet de Apps Script)';

    public function handle(ClienteEvaluacionesEc $cliente): int
    {
        try {
            $datos = $cliente->obtener();
        } catch (EvaluacionesEcException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $conteo = fn (array $filas, string $campo) => collect($filas)->countBy(fn ($f) => trim((string) ($f[$campo] ?? '')) ?: '(vacío)')
            ->sortKeys()->map(fn ($n, $k) => "{$k}: {$n}")->implode(' · ');

        $quizzes = $datos['quizzes']['filas'];
        $this->info('Quizzes activos: ' . count($quizzes));
        if ($quizzes !== []) {
            $this->line('  Por módulo: ' . $conteo($quizzes, 'modulo'));
            $this->line('  Por medición: ' . $conteo($quizzes, 'medicion'));
            $this->line('  Por validación: ' . $conteo($quizzes, 'validacion'));
        }
        $this->line('  Columnas de dimensiones: ' . (implode(' | ', $datos['quizzes']['encabezados_dimensiones']) ?: '(ninguna)'));

        $liderazgo = $datos['liderazgo']['filas'];
        $this->newLine();
        $this->info('Test de Liderazgo activos: ' . count($liderazgo));
        if ($liderazgo !== []) {
            $this->line('  Por validación: ' . $conteo($liderazgo, 'validacion'));
        }
        $this->line('  Dimensiones: ' . (collect($datos['liderazgo']['dimensiones'])->map(fn ($d) => trim(($d['codigo'] ?? '') . ' ' . ($d['nombre'] ?? '')))->implode(' | ') ?: '(ninguna)'));

        $this->newLine();
        $this->info('Conexión correcta (solo lectura). Datos generados por Apps Script: ' . ($datos['generado_en'] ?: '—'));

        return self::SUCCESS;
    }
}
