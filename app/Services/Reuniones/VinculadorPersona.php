<?php

namespace App\Services\Reuniones;

use App\Models\Persona;
use App\Models\SolicitudReunion;

/**
 * Vincula una solicitud con Persona usando la misma regla que la sincronización con Systeme.io:
 * coincidencia por LOWER(TRIM(email)); si hay más de una persona con ese correo queda en conflicto
 * para revisión. Nunca crea ni modifica personas: el nombre completo del formulario se conserva en
 * la solicitud y, para crear una Persona, el panel pide nombres y apellidos por separado.
 */
class VinculadorPersona
{
    public function vincular(SolicitudReunion $solicitud): void
    {
        $coincidencias = Persona::query()
            ->whereRaw('LOWER(TRIM(email)) = ?', [strtolower(trim($solicitud->email))])
            ->limit(2)
            ->pluck('id');

        [$personaId, $estado] = match ($coincidencias->count()) {
            1 => [$coincidencias->first(), SolicitudReunion::VINCULADA],
            0 => [null, SolicitudReunion::SIN_COINCIDENCIA],
            default => [null, SolicitudReunion::CONFLICTO],
        };

        $solicitud->persona_id = $personaId;
        $solicitud->vinculacion_persona = $estado;
    }
}
