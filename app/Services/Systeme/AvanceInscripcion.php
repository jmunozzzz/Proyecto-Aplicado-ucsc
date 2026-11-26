<?php

namespace App\Services\Systeme;

use App\Models\Inscripcion;
use App\Models\Persona;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Avance de una inscripción a partir de los módulos completados informados por Systeme.io.
 *
 *   avance_pct = módulos completados del programa ÷ módulos del programa presentes en Systeme × 100
 *
 * Se cuentan módulos (no lecciones), cada uno una sola vez, con tope de 100 y 2 decimales.
 * `ultimo_avance_en` y `ultimo_ingreso` toman la fecha del último módulo completado: Systeme.io no
 * informa los inicios de sesión, así que `ultimo_ingreso` es la «última actividad registrada».
 * Una inscripción «inscrito» pasa a «activo»; nunca se marca «aprobado» aquí (depende de nota y asistencia).
 */
class AvanceInscripcion
{
    /** Busca la inscripción vigente de la persona en el programa y recalcula su avance. */
    public function recalcularParaPersonaYPrograma(int $personaId, int $programaId): ?Inscripcion
    {
        $inscripcion = Inscripcion::query()
            ->select('inscripcion.*')
            ->join('cohorte', 'cohorte.id', '=', 'inscripcion.cohorte_id')
            ->where('inscripcion.persona_id', $personaId)
            ->where('cohorte.programa_id', $programaId)
            ->where('inscripcion.estado', '!=', 'retirado')
            // Prioriza la matrícula vinculada a Systeme y, entre varias, la más reciente
            ->orderByRaw('CASE WHEN inscripcion.id_systeme_inscripcion IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('inscripcion.fecha')
            ->orderByDesc('inscripcion.id')
            ->lockForUpdate()
            ->first();

        return $inscripcion ? $this->recalcular($inscripcion, $programaId) : null;
    }

    public function recalcular(Inscripcion $inscripcion, ?int $programaId = null): Inscripcion
    {
        $programaId ??= (int) DB::table('cohorte')->where('id', $inscripcion->cohorte_id)->value('programa_id');

        $modulosPresentes = DB::table('modulo')->where('programa_id', $programaId)->where('systeme_presente', true);
        $total = (clone $modulosPresentes)->count();
        if ($total === 0) {
            // Programa aún sin estructura sincronizada: no se puede calcular un porcentaje.
            return $inscripcion;
        }

        $completados = DB::table('modulo_completado as mc')
            ->join('modulo as m', 'm.id', '=', 'mc.modulo_id')
            ->where('m.programa_id', $programaId)
            ->where('m.systeme_presente', true)
            ->where('mc.persona_id', $inscripcion->persona_id);

        $cantidad = (int) (clone $completados)->distinct()->count('mc.modulo_id');
        $ultimo = (clone $completados)->max('mc.completado_en');

        // Enlaza los módulos de este programa con la inscripción
        DB::table('modulo_completado')
            ->whereNull('inscripcion_id')
            ->where('persona_id', $inscripcion->persona_id)
            ->whereIn('modulo_id', DB::table('modulo')->where('programa_id', $programaId)->select('id'))
            ->update(['inscripcion_id' => $inscripcion->id]);

        $inscripcion->avance_pct = number_format(min(100, round($cantidad / $total * 100, 2)), 2, '.', '');

        if ($ultimo !== null) {
            $ultimo = Carbon::parse($ultimo);
            $inscripcion->ultimo_avance_en = $ultimo;
            if ($inscripcion->ultimo_ingreso === null || $ultimo->gt($inscripcion->ultimo_ingreso)) {
                $inscripcion->ultimo_ingreso = $ultimo;
            }
        }

        if ($cantidad > 0 && $inscripcion->estado === 'inscrito') {
            $inscripcion->estado = 'activo';
        }

        $inscripcion->save();

        return $inscripcion;
    }

    /**
     * Vincula a la persona los módulos que llegaron antes de conocerla (por su ID de contacto de
     * Systeme) y recalcula el avance en cada programa afectado.
     */
    public function vincularPendientesDePersona(Persona $persona): void
    {
        if ($persona->id_systeme_contacto === null || $persona->id_systeme_contacto === '') {
            return;
        }

        DB::table('modulo_completado')
            ->whereNull('persona_id')
            ->where('id_systeme_contacto', (string) $persona->id_systeme_contacto)
            ->update(['persona_id' => $persona->id]);

        $programas = DB::table('modulo_completado as mc')
            ->join('modulo as m', 'm.id', '=', 'mc.modulo_id')
            ->where('mc.persona_id', $persona->id)
            ->distinct()
            ->pluck('m.programa_id');

        foreach ($programas as $programaId) {
            $this->recalcularParaPersonaYPrograma($persona->id, (int) $programaId);
        }
    }

    /**
     * Para cuando se crea una inscripción (p. ej. carga de nóminas, fase 4): aplica los módulos que
     * la persona ya hubiera completado.
     */
    public function alCrearInscripcion(Inscripcion $inscripcion): Inscripcion
    {
        $persona = Persona::find($inscripcion->persona_id);
        if ($persona !== null && $persona->id_systeme_contacto !== null) {
            DB::table('modulo_completado')
                ->whereNull('persona_id')
                ->where('id_systeme_contacto', (string) $persona->id_systeme_contacto)
                ->update(['persona_id' => $persona->id]);
        }

        return $this->recalcular($inscripcion);
    }
}
