<?php

namespace App\Services\Cohortes;

use App\Models\Cohorte;
use App\Models\Licencia;
use Illuminate\Support\Facades\DB;

/**
 * Cupos ocupados de una cohorte:
 * - inscripciones vigentes (todas salvo «retirado»: quien aprobó o reprobó también usó su cupo), y
 * - licencias activas de los cupos de contrato vinculados a la cohorte que aún no tienen
 *   inscripción (p. ej. habilitadas antes de asignar la cohorte al cupo).
 */
class OcupacionCohorte
{
    /** Estados de inscripción que liberan el cupo. */
    public const ESTADOS_QUE_LIBERAN = ['retirado'];

    /**
     * @param  iterable<int>  $cohorteIds
     * @return array<int, array{inscritos: int, licencias_pendientes: int, ocupados: int}>
     */
    public function de(iterable $cohorteIds): array
    {
        $ids = collect($cohorteIds)->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $inscritos = DB::table('inscripcion')
            ->whereIn('cohorte_id', $ids)->whereNotIn('estado', self::ESTADOS_QUE_LIBERAN)
            ->groupBy('cohorte_id')->select('cohorte_id', DB::raw('count(*) as total'))
            ->pluck('total', 'cohorte_id');

        $pendientes = DB::table('licencia')
            ->join('cupo_contrato', 'cupo_contrato.id', '=', 'licencia.cupo_contrato_id')
            ->whereIn('cupo_contrato.cohorte_id', $ids)
            ->where('licencia.estado', Licencia::ESTADO_ACTIVA)->whereNull('licencia.inscripcion_id')
            ->groupBy('cupo_contrato.cohorte_id')->select('cupo_contrato.cohorte_id', DB::raw('count(*) as total'))
            ->pluck('total', 'cohorte_id');

        return $ids->mapWithKeys(function (int $id) use ($inscritos, $pendientes) {
            $i = (int) ($inscritos[$id] ?? 0);
            $p = (int) ($pendientes[$id] ?? 0);

            return [$id => ['inscritos' => $i, 'licencias_pendientes' => $p, 'ocupados' => $i + $p]];
        })->all();
    }

    /**
     * @return array{inscritos: int, licencias_pendientes: int, ocupados: int, cupos: int|null, disponibles: int|null}
     */
    public function para(Cohorte $cohorte): array
    {
        $o = $this->de([$cohorte->id])[$cohorte->id];
        $cupos = $cohorte->cupos;

        return $o + [
            'cupos'       => $cupos,
            'disponibles' => $cupos === null ? null : max(0, $cupos - $o['ocupados']),
        ];
    }
}
