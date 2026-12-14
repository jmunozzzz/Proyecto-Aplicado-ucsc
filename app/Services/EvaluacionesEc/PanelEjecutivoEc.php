<?php

namespace App\Services\EvaluacionesEc;

use App\Models\EcEmpresaPlanilla;
use App\Models\EcResultadoLiderazgo;
use App\Models\EcResultadoQuiz;
use App\Models\EcSincronizacion;
use App\Models\Empresa;
use App\Models\Persona;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Agregados del panel ejecutivo de Evolución Consciente (parte 7), calculados sobre la copia local
 * de la planilla (ec_resultado_quiz y ec_resultado_liderazgo, solo filas vigentes).
 *
 * Confidencialidad: todo promedio o distribución exige al menos MINIMO personas; con menos, el
 * bloque se marca como insuficiente y no se calcula nada. Nunca se devuelven correos ni datos de
 * una persona, y el Test de Liderazgo no tiene puntaje global (regla de la ficha técnica).
 *
 * datos(): vista interna de NeuroManagement (todas las empresas, filtro por el texto de la planilla).
 * paraEmpresa(): vista de una empresa cliente en su portal (ver filasDeEmpresa).
 */
class PanelEjecutivoEc
{
    public const MINIMO = 3;

    /** Días entre la medición inicial y la final (hoja "Avance 90 días"). */
    public const DIAS_FINAL = 60;

    /** Niveles del quiz sobre el puntaje 0–100, de menor a mayor. */
    public const NIVELES_QUIZ = [
        ['desde' => 0,  'nombre' => 'Reforzamiento prioritario'],
        ['desde' => 50, 'nombre' => 'En consolidación'],
        ['desde' => 70, 'nombre' => 'Dominio satisfactorio'],
        ['desde' => 90, 'nombre' => 'Dominio avanzado'],
    ];

    /** Rangos de lectura del Test de Liderazgo (puntaje redondeado), de menor a mayor. */
    public const RANGOS_LIDERAZGO = [
        ['desde' => 0,  'nombre' => 'Área prioritaria de acompañamiento'],
        ['desde' => 40, 'nombre' => 'Oportunidad de desarrollo'],
        ['desde' => 60, 'nombre' => 'Conducta favorable en consolidación'],
        ['desde' => 80, 'nombre' => 'Fortaleza declarada'],
    ];

    public const DIMENSIONES_LIDERAZGO = [
        'D01' => 'Representación del equipo',
        'D02' => 'Tolerancia a la incertidumbre',
        'D03' => 'Influencia y persuasión',
        'D04' => 'Estructuración y claridad de roles',
        'D05' => 'Delegación y autonomía',
        'D06' => 'Asunción del rol de liderazgo',
        'D07' => 'Consideración y escucha activa',
        'D08' => 'Orientación y exigencia por resultados',
        'D09' => 'Criterio y anticipación',
        'D10' => 'Integración y cohesión',
        'D11' => 'Relación con gerencia',
        'D12' => 'Conciliación de prioridades',
    ];

    public const SIN_EMPRESA = '_sin_empresa';

    /**
     * @param  ?string  $empresa  clave normalizada de la empresa (ver claveEmpresa) o null para todas
     */
    public function datos(?string $empresa = null, ?CarbonInterface $hoy = null): array
    {
        $hoy ??= now();

        $quizzes = EcResultadoQuiz::query()->vigentes()
            ->get(['id', 'correo', 'empresa_texto', 'modulo', 'medicion', 'fecha', 'puntaje', 'validacion', 'entrega', 'dimensiones']);
        $liderazgo = EcResultadoLiderazgo::query()->vigentes()
            ->get(['id', 'correo', 'empresa_texto', 'fecha', 'validacion', 'entrega', 'dimensiones']);

        $empresas = $this->empresas($quizzes->concat($liderazgo));
        $empresa = $empresa !== null && isset($empresas[$empresa]) ? $empresa : null;

        if ($empresa !== null) {
            $quizzes = $quizzes->filter(fn ($r) => $this->claveEmpresa($r->empresa_texto) === $empresa)->values();
            $liderazgo = $liderazgo->filter(fn ($r) => $this->claveEmpresa($r->empresa_texto) === $empresa)->values();
        }

        $flujo = ['quizzes' => $this->flujo($quizzes), 'liderazgo' => $this->flujo($liderazgo)];

        return [
            'minimo'        => self::MINIMO,
            'empresas'      => $empresas,
            'empresa'       => $empresa,
            'empresaNombre' => $empresa !== null ? $empresas[$empresa] : null,
            'resumen'       => [
                'personas_quiz'      => $this->personas($quizzes),
                'personas_liderazgo' => $this->personas($liderazgo),
                'pendientes'         => $flujo['quizzes']['pendientes'] + $flujo['liderazgo']['pendientes'],
                'entregados'         => $flujo['quizzes']['entregados'] + $flujo['liderazgo']['entregados'],
            ],
            'participacion' => $this->participacion($quizzes, $liderazgo, $empresas),
            'flujo'         => $flujo,
            'modulos'       => $this->modulos($quizzes),
            'avance'        => $this->avance($quizzes, $hoy),
            'liderazgo'     => $this->liderazgo($liderazgo),
        ];
    }

    /**
     * Vista de una empresa cliente (portal de RRHH): solo agregados de sus resultados, sin el estado
     * interno de aprobación de los informes.
     */
    public function paraEmpresa(Empresa $empresa, ?CarbonInterface $hoy = null): array
    {
        [$quizzes, $liderazgo] = $this->filasDeEmpresa($empresa->id);

        return [
            'minimo'    => self::MINIMO,
            'resumen'   => ['personas_quiz' => $this->personas($quizzes), 'personas_liderazgo' => $this->personas($liderazgo)],
            'modulos'   => $this->modulos($quizzes),
            'avance'    => $this->avance($quizzes, $hoy ?? now()),
            'liderazgo' => $this->liderazgo($liderazgo),
        ];
    }

    /**
     * Resultados vigentes que pertenecen a una empresa cliente:
     * - los de sus colaboradores (licencia en un cupo de la empresa o vínculo laboral vigente), y
     * - los sin persona vinculada, o de una persona que no es colaboradora de otra empresa, cuyo
     *   texto «Empresa» de la planilla está asociado a esta empresa (ec_empresa_planilla).
     * Nunca se incluyen personas anonimizadas ni con el tratamiento bloqueado.
     *
     * @return array{0: Collection, 1: Collection} quizzes y Test de Liderazgo
     */
    public function filasDeEmpresa(int $empresaId): array
    {
        $propias = array_fill_keys($this->personasDeEmpresas([$empresaId]), true);
        $claves = array_fill_keys(EcEmpresaPlanilla::query()->where('empresa_id', $empresaId)->pluck('clave')->all(), true);

        $candidatas = fn (Collection $filas) => $filas->filter(fn ($r) => ($r->persona_id !== null && isset($propias[(int) $r->persona_id]))
            || isset($claves[$this->claveEmpresa($r->empresa_texto)]));

        $quizzes = $candidatas(EcResultadoQuiz::query()->vigentes()
            ->get(['id', 'persona_id', 'correo', 'empresa_texto', 'modulo', 'medicion', 'fecha', 'puntaje', 'validacion', 'entrega', 'dimensiones']));
        $liderazgo = $candidatas(EcResultadoLiderazgo::query()->vigentes()
            ->get(['id', 'persona_id', 'correo', 'empresa_texto', 'fecha', 'validacion', 'entrega', 'dimensiones']));

        $vinculadas = $quizzes->concat($liderazgo)->pluck('persona_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $restringidas = $vinculadas === [] ? [] : Persona::query()->whereIn('id', $vinculadas)
            ->where(fn ($q) => $q->whereNotNull('anonimizada_en')->orWhereNotNull('bloqueada_en'))->pluck('id')->map(fn ($id) => (int) $id)->all();
        $deOtra = $this->personasDeEmpresas(null, array_values(array_diff($vinculadas, array_keys($propias))), $empresaId);
        $fuera = array_fill_keys(array_merge($restringidas, array_diff($deOtra, array_keys($propias))), true);

        $filtrar = fn (Collection $filas) => $filas->reject(fn ($r) => $r->persona_id !== null && isset($fuera[(int) $r->persona_id]))->values();

        return [$filtrar($quizzes), $filtrar($liderazgo)];
    }

    /**
     * Personas colaboradoras (licencia en un cupo de la empresa o vínculo laboral vigente).
     *
     * @param  ?list<int>  $empresas  null = cualquier empresa salvo $excepto
     * @param  ?list<int>  $personas  limitar a estas personas
     * @return list<int>
     */
    private function personasDeEmpresas(?array $empresas, ?array $personas = null, ?int $excepto = null): array
    {
        if ($personas === []) {
            return [];
        }
        $ids = collect();
        $acotar = function ($q, string $columnaEmpresa, string $columnaPersona) use ($empresas, $personas, $excepto) {
            $empresas !== null ? $q->whereIn($columnaEmpresa, $empresas) : $q->where($columnaEmpresa, '!=', $excepto);
            if ($personas !== null) {
                $q->whereIn($columnaPersona, $personas);
            }

            return $q;
        };

        if (Schema::hasTable('licencia') && Schema::hasTable('cupo_contrato')) {
            $ids = $ids->concat($acotar(DB::table('licencia as l')->join('cupo_contrato as c', 'c.id', '=', 'l.cupo_contrato_id'), 'c.empresa_id', 'l.persona_id')
                ->pluck('l.persona_id'));
        }
        if (Schema::hasTable('historial_laboral')) {
            $ids = $ids->concat($acotar(DB::table('historial_laboral')->whereNull('fecha_fin'), 'empresa_id', 'persona_id')->pluck('persona_id'));
        }

        return $ids->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Textos «Empresa» de la planilla con resultados vigentes y la empresa cliente asociada (para el
     * panel interno de asociación).
     *
     * @return list<array{clave: string, nombre: string, quizzes: int, liderazgo: int, empresa_id: ?int}>
     */
    public function empresasPlanilla(): array
    {
        $quizzes = EcResultadoQuiz::query()->vigentes()->get(['empresa_texto'])->countBy(fn ($r) => $this->claveEmpresa($r->empresa_texto));
        $liderazgo = EcResultadoLiderazgo::query()->vigentes()->get(['empresa_texto'])->countBy(fn ($r) => $this->claveEmpresa($r->empresa_texto));
        $asociadas = EcEmpresaPlanilla::query()->pluck('empresa_id', 'clave');
        $nombres = $this->empresas(EcResultadoQuiz::query()->vigentes()->get(['empresa_texto'])
            ->concat(EcResultadoLiderazgo::query()->vigentes()->get(['empresa_texto'])));

        return collect($nombres)->except(self::SIN_EMPRESA)->map(fn ($nombre, $clave) => [
            'clave'      => (string) $clave,
            'nombre'     => $nombre,
            'quizzes'    => (int) ($quizzes[$clave] ?? 0),
            'liderazgo'  => (int) ($liderazgo[$clave] ?? 0),
            'empresa_id' => isset($asociadas[$clave]) ? (int) $asociadas[$clave] : null,
        ])->values()->all();
    }

    /** Clave estable para agrupar el texto libre de empresa del formulario ("Meneghello " = "meneghello"). */
    public function claveEmpresa(?string $texto): string
    {
        $clave = Str::of((string) $texto)->ascii()->lower()->squish()->value();

        return $clave === '' ? self::SIN_EMPRESA : $clave;
    }

    /** @return array<string, string> clave => nombre más usado, ordenado por nombre */
    private function empresas(Collection $filas): array
    {
        return $filas->groupBy(fn ($r) => $this->claveEmpresa($r->empresa_texto))
            ->map(fn (Collection $g, string $clave) => $clave === self::SIN_EMPRESA
                ? 'Sin empresa'
                : (string) $g->map(fn ($r) => Str::squish((string) $r->empresa_texto))->countBy()->sortDesc()->keys()->first())
            ->sort(fn ($a, $b) => strcasecmp(Str::ascii($a), Str::ascii($b)))
            ->all();
    }

    private function correo($r): string
    {
        return mb_strtolower(trim((string) $r->correo));
    }

    private function personas(Collection $filas): int
    {
        return $filas->map(fn ($r) => $this->correo($r))->unique()->count();
    }

    /** @return list<array{empresa: string, personas_quiz: int, respuestas_quiz: int, personas_liderazgo: int}> */
    private function participacion(Collection $quizzes, Collection $liderazgo, array $empresas): array
    {
        $q = $quizzes->groupBy(fn ($r) => $this->claveEmpresa($r->empresa_texto));
        $l = $liderazgo->groupBy(fn ($r) => $this->claveEmpresa($r->empresa_texto));

        return collect($empresas)
            ->filter(fn ($nombre, $clave) => $q->has($clave) || $l->has($clave))
            ->map(fn ($nombre, $clave) => [
                'empresa'            => $nombre,
                'personas_quiz'      => $this->personas($q->get($clave, collect())),
                'respuestas_quiz'    => $q->get($clave, collect())->count(),
                'personas_liderazgo' => $this->personas($l->get($clave, collect())),
            ])->values()->all();
    }

    /**
     * Estado de los informes: pendientes de la aprobación de Jorge, aprobados que aún no salen y
     * entregados (columna Entrega con "Enviado…"/"Entregado…").
     *
     * @return array{pendientes: int, por_entregar: int, entregados: int, total: int}
     */
    private function flujo(Collection $filas): array
    {
        $entregado = fn ($r) => Str::of((string) $r->entrega)->ascii()->lower()->trim()->startsWith(['enviad', 'entregad']);
        $aprobados = $filas->filter(fn ($r) => $r->validacion === 'aprobado');
        $entregados = $aprobados->filter($entregado)->count();

        return [
            'pendientes'   => $filas->count() - $aprobados->count(),
            'por_entregar' => $aprobados->count() - $entregados,
            'entregados'   => $entregados,
            'total'        => $filas->count(),
        ];
    }

    /**
     * Resultados por módulo con la primera medición de cada persona (la final se ve en "avance").
     */
    private function modulos(Collection $quizzes): array
    {
        return $quizzes
            ->filter(fn ($r) => $r->medicion !== 'final' && $r->puntaje !== null)
            ->sortBy(fn ($r) => $r->fecha?->getTimestamp() ?? PHP_INT_MAX)
            ->unique(fn ($r) => $this->correo($r) . '|' . $r->modulo)
            ->groupBy('modulo')
            ->sortKeys()
            ->map(function (Collection $filas, string $modulo) {
                $n = $filas->count();
                $suficiente = $n >= self::MINIMO;

                return [
                    'modulo'      => $modulo,
                    'n'           => $n,
                    'suficiente'  => $suficiente,
                    'promedio'    => $suficiente ? $this->promedio($filas->map(fn ($r) => (float) $r->puntaje)) : null,
                    'niveles'     => $suficiente ? $this->distribucion($filas->map(fn ($r) => (float) $r->puntaje), self::NIVELES_QUIZ) : [],
                    'dimensiones' => $suficiente ? $this->dimensionesQuiz($filas) : [],
                ];
            })->values()->all();
    }

    /** Promedio por dimensión (0–20) de un grupo de quizzes, en el orden D1…D5. */
    private function dimensionesQuiz(Collection $filas): array
    {
        $acumulado = [];
        foreach ($filas as $r) {
            foreach ((array) $r->dimensiones as $d) {
                if (! is_array($d) || ! is_numeric($d['puntaje'] ?? null)) {
                    continue;
                }
                $clave = (string) ($d['codigo'] ?? $d['nombre'] ?? '');
                $acumulado[$clave] ??= ['codigo' => $clave, 'nombre' => $d['nombre'] ?? null, 'valores' => []];
                $acumulado[$clave]['nombre'] ??= $d['nombre'] ?? null;
                $acumulado[$clave]['valores'][] = (float) $d['puntaje'];
            }
        }
        ksort($acumulado, SORT_NATURAL);

        return array_values(array_map(fn ($a) => [
            'codigo'   => $a['codigo'],
            'nombre'   => $a['nombre'] ?: $a['codigo'],
            'n'        => count($a['valores']),
            'promedio' => count($a['valores']) >= self::MINIMO ? $this->promedio(collect($a['valores'])) : null,
        ], $acumulado));
    }

    /**
     * Medición a 90 días por módulo: pares inicial→final del mismo correo (la final posterior a la
     * inicial), cambio promedio total y por dimensión, y cuántas personas esperan la final.
     */
    private function avance(Collection $quizzes, CarbonInterface $hoy): array
    {
        return $quizzes
            ->filter(fn ($r) => $r->puntaje !== null)
            ->groupBy('modulo')
            ->sortKeys()
            ->map(function (Collection $filasModulo, string $modulo) use ($hoy) {
                $pares = [];
                $esperando = 0;
                $listos = 0;

                foreach ($filasModulo->groupBy(fn ($r) => $this->correo($r)) as $filas) {
                    $porFecha = $filas->sortBy(fn ($r) => $r->fecha?->getTimestamp() ?? 0);
                    $inicial = $porFecha->first(fn ($r) => $r->medicion !== 'final');
                    $final = $porFecha->last(fn ($r) => $r->medicion === 'final');

                    if ($inicial === null) {
                        continue;
                    }
                    if ($final !== null && ($inicial->fecha === null || $final->fecha === null || $final->fecha->gt($inicial->fecha))) {
                        $pares[] = [$inicial, $final];
                    } elseif ($final === null) {
                        $esperando++;
                        if ($inicial->fecha !== null && $inicial->fecha->diffInDays($hoy) >= self::DIAS_FINAL) {
                            $listos++;
                        }
                    }
                }

                $n = count($pares);
                $suficiente = $n >= self::MINIMO;
                $inicial = collect($pares)->map(fn ($p) => (float) $p[0]->puntaje);
                $final = collect($pares)->map(fn ($p) => (float) $p[1]->puntaje);

                return [
                    'modulo'      => $modulo,
                    'pares'       => $n,
                    'suficiente'  => $suficiente,
                    'esperando'   => $esperando,
                    'listos'      => $listos,
                    'inicial'     => $suficiente ? $this->promedio($inicial) : null,
                    'final'       => $suficiente ? $this->promedio($final) : null,
                    'cambio'      => $suficiente ? round($this->promedio($final) - $this->promedio($inicial), 1) : null,
                    'dimensiones' => $suficiente ? $this->dimensionesAvance($pares) : [],
                ];
            })
            ->filter(fn ($m) => $m['pares'] > 0 || $m['esperando'] > 0)
            ->values()->all();
    }

    /** @param  list<array{0: EcResultadoQuiz, 1: EcResultadoQuiz}>  $pares */
    private function dimensionesAvance(array $pares): array
    {
        $inicial = $this->dimensionesQuiz(collect(array_column($pares, 0)));
        $final = collect($this->dimensionesQuiz(collect(array_column($pares, 1))))->keyBy('codigo');

        return array_values(array_filter(array_map(function ($d) use ($final) {
            $f = $final->get($d['codigo']);
            if ($d['promedio'] === null || $f === null || $f['promedio'] === null) {
                return null;
            }

            return ['codigo' => $d['codigo'], 'nombre' => $d['nombre'], 'inicial' => $d['promedio'], 'final' => $f['promedio'],
                'cambio' => round($f['promedio'] - $d['promedio'], 1)];
        }, $inicial)));
    }

    /**
     * Test de Liderazgo del grupo: promedio y distribución por rango en cada dimensión D01–D12,
     * con la respuesta más reciente de cada persona. Sin puntaje global.
     */
    private function liderazgo(Collection $filas): array
    {
        $filas = $filas->sortByDesc(fn ($r) => $r->fecha?->getTimestamp() ?? 0)->unique(fn ($r) => $this->correo($r))->values();
        $n = $filas->count();
        $suficiente = $n >= self::MINIMO;

        $nombres = self::DIMENSIONES_LIDERAZGO;
        foreach ((array) EcSincronizacion::ultimaExitosa()?->dimensiones_liderazgo as $d) {
            if (isset($nombres[$d['codigo'] ?? '']) && filled($d['nombre'] ?? null)) {
                $nombres[$d['codigo']] = $d['nombre'];
            }
        }

        $dimensiones = [];
        if ($suficiente) {
            foreach ($nombres as $codigo => $nombre) {
                $valores = $filas->map(fn ($r) => ((array) $r->dimensiones)[$codigo] ?? null)->filter(fn ($v) => is_numeric($v))->map(fn ($v) => (float) $v)->values();
                $ok = $valores->count() >= self::MINIMO;
                $dimensiones[] = [
                    'codigo'       => $codigo,
                    'nombre'       => $nombre,
                    'n'            => $valores->count(),
                    'promedio'     => $ok ? $this->promedio($valores) : null,
                    'distribucion' => $ok ? $this->distribucion($valores->map(fn ($v) => round($v)), self::RANGOS_LIDERAZGO) : [],
                ];
            }
        }

        return ['n' => $n, 'suficiente' => $suficiente, 'dimensiones' => $dimensiones];
    }

    private function promedio(Collection $valores): float
    {
        return round((float) $valores->avg(), 1);
    }

    /**
     * @param  list<array{desde: int, nombre: string}>  $tramos  de menor a mayor
     * @return list<array{nombre: string, cantidad: int, porcentaje: float}>
     */
    private function distribucion(Collection $valores, array $tramos): array
    {
        $total = max(1, $valores->count());
        $conteo = array_fill(0, count($tramos), 0);
        foreach ($valores as $v) {
            for ($i = count($tramos) - 1; $i >= 0; $i--) {
                if ($v >= $tramos[$i]['desde']) {
                    $conteo[$i]++;
                    break;
                }
            }
        }

        return array_map(fn ($t, $c) => ['nombre' => $t['nombre'], 'cantidad' => $c, 'porcentaje' => round($c * 100 / $total, 1)], $tramos, $conteo);
    }
}
