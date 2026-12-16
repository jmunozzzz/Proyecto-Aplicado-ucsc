<?php

namespace App\Services\Cuestionarios;

use App\Models\Cohorte;
use App\Models\Cuestionario;
use App\Models\CuestionarioIntento;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Notas de las evaluaciones por módulo para el Portal de RRHH (la empresa ve solo nota y si aprobó).
 *
 * - Cuentan los cuestionarios publicados de los módulos presentes del programa, y también los
 *   despublicados que ya tienen resultados.
 * - De cada persona y cuestionario vale el último intento respondido.
 * - Nota final = promedio simple de las notas de los módulos:
 *     · «parcial» mientras falten evaluaciones (promedio de las rendidas);
 *     · «final» cuando rindió todas, o cuando su cohorte finalizó (las no rendidas cuentan como 1,0).
 *   Aprueba el programa con nota final ≥ 4,0.
 */
class NotasEvaluacion
{
    /** Un promedio de notas se muestra a la empresa solo con al menos esta cantidad de personas. */
    public const MINIMO_PROMEDIO = 3;

    public const SIN_EVALUACIONES = 'sin_evaluaciones';
    public const PENDIENTE = 'pendiente';
    public const PARCIAL = 'parcial';
    public const FINAL = 'final';

    public const ESTADOS = [
        self::SIN_EVALUACIONES => 'Sin evaluaciones',
        self::PENDIENTE        => 'Pendiente',
        self::PARCIAL          => 'Parcial',
        self::FINAL            => 'Final',
    ];

    /**
     * Agrega a cada fila (persona_id, programa_id, cohorte_estado) la clave «evaluacion».
     *
     * @param  Collection<int, array<string, mixed>>  $filas
     * @return Collection<int, array<string, mixed>>
     */
    public function completar(Collection $filas): Collection
    {
        $programas = $filas->pluck('programa_id')->filter()->unique()->values();
        if ($programas->isEmpty()) {
            return $filas->map(fn ($f) => $f + ['evaluacion' => $this->resumen([], [], false)]);
        }

        // Cuestionarios por programa, en el orden de los módulos
        $cuestionarios = Cuestionario::query()
            ->join('modulo as m', 'm.id', '=', 'cuestionario.modulo_id')
            ->whereIn('m.programa_id', $programas)
            ->where(fn ($q) => $q->whereNull('m.systeme_presente')->orWhere('m.systeme_presente', true))
            ->where(fn ($q) => $q->where('cuestionario.estado', Cuestionario::ESTADO_PUBLICADO)
                ->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('cuestionario_intento as ci')
                    ->whereColumn('ci.cuestionario_id', 'cuestionario.id')->whereNotNull('ci.respondido_en')))
            ->orderBy('m.orden')
            ->get(['cuestionario.id', 'm.programa_id', 'm.orden', 'm.titulo as modulo_titulo'])
            ->groupBy('programa_id');

        // Último intento respondido de cada persona en cada cuestionario
        $resultados = [];
        $ids = $cuestionarios->flatten()->pluck('id');
        if ($ids->isNotEmpty()) {
            CuestionarioIntento::query()
                ->whereIn('cuestionario_id', $ids)
                ->whereIn('persona_id', $filas->pluck('persona_id')->unique())
                ->whereNotNull('respondido_en')
                ->orderBy('numero')
                ->get(['persona_id', 'cuestionario_id', 'nota', 'aprobado'])
                ->each(function ($i) use (&$resultados) {
                    $resultados[$i->persona_id][$i->cuestionario_id] = ['nota' => (float) $i->nota, 'aprobado' => (bool) $i->aprobado];
                });
        }

        return $filas->map(function ($f) use ($cuestionarios, $resultados) {
            $delPrograma = $cuestionarios->get($f['programa_id'] ?? 0, collect())->all();
            $cerrada = ($f['cohorte_estado'] ?? null) === Cohorte::ESTADO_FINALIZADA;

            return $f + ['evaluacion' => $this->resumen($delPrograma, $resultados[$f['persona_id']] ?? [], $cerrada)];
        });
    }

    /**
     * Indicadores por programa y módulo, sobre las filas recibidas (normalmente las licencias activas).
     *
     * @return Collection<string, list<array{orden: int, titulo: string, rendidas: int, promedio: float|null, aprobacion: float|null}>>
     */
    public function porModulo(Collection $filas): Collection
    {
        return $filas->filter(fn ($f) => ($f['evaluacion']['total'] ?? 0) > 0)
            ->groupBy('programa')
            ->map(function (Collection $grupo) {
                $modulos = [];
                foreach ($grupo as $f) {
                    foreach ($f['evaluacion']['modulos'] as $m) {
                        $modulos[$m['orden']] ??= ['orden' => $m['orden'], 'titulo' => $m['titulo'], 'notas' => [], 'aprobadas' => 0];
                        if ($m['nota'] !== null) {
                            $modulos[$m['orden']]['notas'][] = $m['nota'];
                            $modulos[$m['orden']]['aprobadas'] += $m['aprobado'] ? 1 : 0;
                        }
                    }
                }
                ksort($modulos);

                return array_values(array_map(fn ($m) => [
                    'orden'      => $m['orden'],
                    'titulo'     => $m['titulo'],
                    'rendidas'   => count($m['notas']),
                    // Con menos de MINIMO_PROMEDIO personas el promedio revelaría notas individuales
                    'promedio'   => count($m['notas']) < self::MINIMO_PROMEDIO ? null : round(array_sum($m['notas']) / count($m['notas']), 1),
                    'aprobacion' => $m['notas'] === [] ? null : round($m['aprobadas'] / count($m['notas']) * 100, 1),
                ], $modulos));
            })
            ->sortKeys();
    }

    /**
     * Lo que ve RRHH de un colaborador: si aprobó, no su nota.
     * «Aprobado», «No aprobado», «En curso · 2 de 4» o «Pendiente · 0 de 4».
     */
    public static function resultado(array $evaluacion): string
    {
        return match ($evaluacion['estado']) {
            self::FINAL => $evaluacion['aprobado'] ? 'Aprobado' : 'No aprobado',
            self::PARCIAL => "En curso · {$evaluacion['rendidas']} de {$evaluacion['total']}",
            self::PENDIENTE => "Pendiente · 0 de {$evaluacion['total']}",
            default => '—',
        };
    }

    /** Resultado de un módulo para RRHH: «Aprobado», «No aprobado» o «Pendiente». */
    public static function resultadoModulo(array $modulo): string
    {
        return $modulo['aprobado'] === null ? 'Pendiente' : ($modulo['aprobado'] ? 'Aprobado' : 'No aprobado');
    }

    public static function etiqueta(array $evaluacion): string
    {
        return match ($evaluacion['estado']) {
            self::PARCIAL => "Parcial · {$evaluacion['rendidas']} de {$evaluacion['total']}",
            self::PENDIENTE => "Pendiente · 0 de {$evaluacion['total']}",
            default => self::ESTADOS[$evaluacion['estado']],
        };
    }

    /**
     * @param  list<object>  $cuestionarios  (id, orden, modulo_titulo) del programa
     * @param  array<int, array{nota: float, aprobado: bool}>  $resultados  por cuestionario_id
     * @return array{total: int, rendidas: int, aprobadas: int, estado: string, nota: float|null, aprobado: bool|null, modulos: list<array{orden: int, titulo: string, nota: float|null, aprobado: bool|null}>}
     */
    private function resumen(array $cuestionarios, array $resultados, bool $cohorteFinalizada): array
    {
        $modulos = [];
        foreach ($cuestionarios as $c) {
            $r = $resultados[$c->id] ?? null;
            $modulos[] = ['orden' => (int) $c->orden, 'titulo' => (string) $c->modulo_titulo, 'nota' => $r['nota'] ?? null, 'aprobado' => $r['aprobado'] ?? null];
        }

        $total = count($modulos);
        $notas = array_values(array_filter(array_column($modulos, 'nota'), fn ($n) => $n !== null));
        $rendidas = count($notas);

        if ($total === 0) {
            $estado = self::SIN_EVALUACIONES;
            $nota = null;
        } elseif ($rendidas === $total || $cohorteFinalizada) {
            $estado = self::FINAL;
            $faltantes = $total - $rendidas;
            $nota = round((array_sum($notas) + $faltantes * EscalaNota::NOTA_MIN) / $total + 1e-9, 1);
        } elseif ($rendidas === 0) {
            $estado = self::PENDIENTE;
            $nota = null;
        } else {
            $estado = self::PARCIAL;
            $nota = round(array_sum($notas) / $rendidas + 1e-9, 1);
        }

        return [
            'total'     => $total,
            'rendidas'  => $rendidas,
            'aprobadas' => count(array_filter($modulos, fn ($m) => $m['aprobado'] === true)),
            'estado'    => $estado,
            'nota'      => $nota,
            'aprobado'  => $estado === self::FINAL ? EscalaNota::aprueba($nota) : null,
            'modulos'   => $modulos,
        ];
    }
}
