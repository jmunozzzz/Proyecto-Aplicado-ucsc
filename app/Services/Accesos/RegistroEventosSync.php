<?php

namespace App\Services\Accesos;

use App\Models\AccesoEventoSync;
use App\Models\InscripcionSysteme;
use App\Models\OperacionSysteme;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Deja en `acceso_evento_sync` las altas y bajas de matrícula que la sincronización con Systeme.io
 * detecta y que no salieron de la App NM (las de la App ya tienen su historial).
 * Nunca interrumpe la sincronización.
 */
class RegistroEventosSync
{
    private ?bool $disponible = null;

    /**
     * @param  bool  $creada  la matrícula no existía en la bandeja local
     * @param  bool|null  $activaAntes  estado de acceso anterior (null si es nueva)
     */
    public function registrar(InscripcionSysteme $matricula, bool $creada, ?bool $activaAntes): void
    {
        $activaAhora = (bool) $matricula->systeme_activo;

        // Una matrícula nueva que ya llega inactiva tuvo su alta y luego su baja
        $alta = $creada || ($activaAntes === false && $activaAhora);
        $baja = ! $activaAhora && ($creada || $activaAntes === true);

        if ((! $alta && ! $baja) || ! $this->disponible()) {
            return;
        }

        try {
            $base = [
                'inscripcion_systeme_id' => $matricula->id,
                'persona_id'             => $matricula->persona_id,
                'programa_id'            => $matricula->programa_id,
                'detectado_en'           => now(),
            ];

            // Alta: la fecha real es la de la matrícula en Systeme.io cuando es nueva
            if ($alta && ! $this->explicada($matricula, 'matricular')) {
                $fechaReal = $creada ? $matricula->fecha_matricula : null;
                AccesoEventoSync::query()->create($base + [
                    'accion'           => AccesoEventoSync::ACCION_ALTA,
                    'fecha_aproximada' => $fechaReal === null,
                    'ocurrido_en'      => $fechaReal ?? now(),
                ]);
            }

            if ($baja && ! $this->explicada($matricula, 'dar_de_baja_matricula')) {
                AccesoEventoSync::query()->create($base + [
                    'accion'           => AccesoEventoSync::ACCION_BAJA,
                    'fecha_aproximada' => true,
                    'ocurrido_en'      => now(),
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('No se pudo registrar el cambio de acceso detectado en Systeme.io', [
                'inscripcion_systeme' => $matricula->id, 'causa' => class_basename($e),
            ]);
        }
    }

    /** Una operación completada de la cola ya explica el cambio (la alta o baja salió de la App NM). */
    private function explicada(InscripcionSysteme $matricula, string $tipo): bool
    {
        return OperacionSysteme::query()
            ->where('tipo', $tipo)
            ->where('estado', OperacionSysteme::ESTADO_COMPLETADA)
            ->where('respuesta->enrollment_id', (string) $matricula->id_systeme_inscripcion)
            ->exists();
    }

    private function disponible(): bool
    {
        return $this->disponible ??= Schema::hasTable('acceso_evento_sync');
    }
}
