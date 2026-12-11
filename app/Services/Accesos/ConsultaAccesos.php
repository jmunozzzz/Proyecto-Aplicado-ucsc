<?php

namespace App\Services\Accesos;

use App\Models\AccesoMovimiento;
use App\Models\InscripcionSysteme;
use App\Models\OperacionSysteme;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vista unificada del acceso de cada persona a cada curso (Gestión de accesos, fase 1: lectura).
 *
 * Una fila = una persona en un curso, con dos orígenes posibles (más los accesos dados a mano aún
 * sin confirmar, que se muestran como «systeme» pendientes):
 *  - «licencia»: la persona tiene una licencia de empresa para ese programa. Se muestra la licencia
 *    más relevante (la activa o, si no hay, la más reciente) y el estado sale de la licencia.
 *  - «systeme»: matrícula directa en Systeme.io (`inscripcion_systeme`) sin licencia para ese
 *    programa. El estado sale de `systeme_activo`.
 *
 * Por qué el estado de una licencia no se toma de `inscripcion_systeme`: hasta que se confirma la
 * baja (o la próxima sincronización la trae con `active: false`), la fila de una matrícula ya dada
 * de baja puede seguir «activa». Solo se cruza la matrícula exacta de la licencia
 * (`licencia.id_systeme_inscripcion`): si Systeme.io la informa inactiva, el acceso es inconsistente.
 */
class ConsultaAccesos
{
    public const ESTADO_ACTIVO = 'activo';
    public const ESTADO_PENDIENTE = 'pendiente';
    public const ESTADO_SUSPENDIDO = 'suspendido';
    public const ESTADO_REVOCADO = 'revocado';
    public const ESTADO_INACTIVO = 'inactivo';
    public const ESTADO_INCONSISTENTE = 'inconsistente';

    public const ESTADOS = [
        self::ESTADO_ACTIVO        => 'Activo',
        self::ESTADO_PENDIENTE     => 'Pendiente en Systeme',
        self::ESTADO_SUSPENDIDO    => 'Suspendido',
        self::ESTADO_REVOCADO      => 'Revocado',
        self::ESTADO_INACTIVO      => 'Inactivo en Systeme',
        self::ESTADO_INCONSISTENTE => 'Inconsistente',
    ];

    public const ORIGEN_LICENCIA = 'licencia';
    public const ORIGEN_SYSTEME = 'systeme';

    public const ORIGENES = [
        self::ORIGEN_SYSTEME  => 'Directo (Systeme)',
        self::ORIGEN_LICENCIA => 'Empresa (licencia)',
    ];

    /** Operaciones de la cola que afectan el acceso de una persona a un curso. */
    public const TIPOS_OPERACION = ['buscar_o_crear_contacto', 'matricular', 'dar_de_baja_matricula'];

    /** Una operación pendiente o en proceso por más de este tiempo se considera atascada. */
    public const MINUTOS_ATASCO = 60;

    /** Columnas por las que se puede ordenar el listado. */
    private const ORDENES = [
        'persona'      => 'p.apellidos',
        'curso'        => 'pr.nombre',
        'estado'       => 'a.estado',
        'fecha'        => 'a.fecha_matricula',
        'sincronizado' => 'a.sincronizado_en',
    ];

    private const TABLAS = ['inscripcion_systeme', 'licencia', 'cupo_contrato', 'inscripcion', 'persona', 'programa', 'empresa', 'cohorte', 'operacion_systeme', 'acceso_movimiento'];

    public function disponible(): bool
    {
        foreach (self::TABLAS as $tabla) {
            if (! Schema::hasTable($tabla)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array{q?: ?string, programa?: ?string, cohorte?: ?string, empresa?: ?string, origen?: ?string, estado?: ?string, sort?: ?string, dir?: ?string}  $filtros
     */
    public function listar(array $filtros, int $porPagina = 20): LengthAwarePaginator
    {
        return $this->consulta($filtros)->paginate($porPagina)->withQueryString();
    }

    /**
     * Filas filtradas y ordenadas, con nombres de persona, programa, empresa y cohorte.
     *
     * @param  array<string, mixed>  $filtros
     */
    public function consulta(array $filtros = []): Builder
    {
        $query = DB::query()
            ->fromSub($this->filas(), 'a')
            ->leftJoin('persona as p', 'p.id', '=', 'a.persona_id')
            ->leftJoin('programa as pr', 'pr.id', '=', 'a.programa_id')
            ->leftJoin('empresa as e', 'e.id', '=', 'a.empresa_id')
            ->leftJoin('cohorte as co', 'co.id', '=', 'a.cohorte_id')
            ->select([
                'a.*',
                'p.nombres', 'p.apellidos',
                'pr.nombre as programa_nombre',
                'e.razon_social as empresa_nombre',
                'co.nombre as cohorte_nombre',
            ]);

        $texto = trim((string) ($filtros['q'] ?? ''));
        if ($texto !== '') {
            $like = "%{$texto}%";
            $query->where(function (Builder $q) use ($like) {
                $q->where('p.nombres', 'like', $like)
                    ->orWhere('p.apellidos', 'like', $like)
                    ->orWhere('a.email', 'like', $like);
            });
        }

        foreach (['programa' => 'a.programa_id', 'cohorte' => 'a.cohorte_id'] as $clave => $columna) {
            $valor = (string) ($filtros[$clave] ?? '');
            if (ctype_digit($valor)) {
                $query->where($columna, (int) $valor);
            }
        }

        $empresa = (string) ($filtros['empresa'] ?? '');
        if ($empresa === 'sin_empresa') {
            $query->whereNull('a.empresa_id');
        } elseif (ctype_digit($empresa)) {
            $query->where('a.empresa_id', (int) $empresa);
        }

        $origen = (string) ($filtros['origen'] ?? '');
        if (array_key_exists($origen, self::ORIGENES)) {
            $query->where('a.origen', $origen);
        }

        $estado = (string) ($filtros['estado'] ?? '');
        if (array_key_exists($estado, self::ESTADOS)) {
            $query->where('a.estado', $estado);
        }

        $orden = self::ORDENES[(string) ($filtros['sort'] ?? '')] ?? self::ORDENES['fecha'];
        $direccion = ($filtros['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($orden, $direccion)
            ->orderBy('a.origen')
            ->orderByDesc('a.fuente_id');
    }

    /**
     * Totales por estado y número de problemas que requieren atención.
     *
     * @return array<string, int>
     */
    public function totales(): array
    {
        $porEstado = DB::query()
            ->fromSub($this->filas(), 'a')
            ->selectRaw('a.estado, COUNT(*) as n')
            ->groupBy('a.estado')
            ->pluck('n', 'estado');

        $totales = ['total' => (int) $porEstado->sum()];
        foreach (array_keys(self::ESTADOS) as $estado) {
            $totales[$estado] = (int) ($porEstado[$estado] ?? 0);
        }
        $totales['problemas'] = $this->operacionesConProblemas()->count()
            + $totales[self::ESTADO_INCONSISTENTE]
            + $this->activosSinVincularQuery()->count();

        return $totales;
    }

    /** Operaciones de acceso fallidas o atascadas, las más recientes primero. */
    public function operacionesConProblemas(int $limite = 100): Collection
    {
        return OperacionSysteme::query()
            ->with(['persona:id,nombres,apellidos,email', 'empresa:id,razon_social'])
            ->where(function ($q) {
                $q->whereIn('tipo', self::TIPOS_OPERACION)
                    ->orWhereIn('referencia_tipo', GestionAccesosDirectos::REFERENCIAS);
            })
            ->where(function ($q) {
                $q->where('estado', OperacionSysteme::ESTADO_FALLIDA)
                    ->orWhere(function ($q) {
                        $q->whereIn('estado', [OperacionSysteme::ESTADO_PENDIENTE, OperacionSysteme::ESTADO_EN_PROCESO])
                            ->where('creada_en', '<=', now()->subMinutes(self::MINUTOS_ATASCO));
                    });
            })
            ->orderByRaw('CASE WHEN estado = ? THEN 0 ELSE 1 END', [OperacionSysteme::ESTADO_FALLIDA])
            ->orderByDesc('actualizada_en')
            ->orderByDesc('id')
            ->limit($limite)
            ->get();
    }

    /** Accesos de licencia que Systeme.io informa en un estado distinto al de la licencia. */
    public function inconsistentes(int $limite = 100): Collection
    {
        return $this->consulta(['estado' => self::ESTADO_INCONSISTENTE])->limit($limite)->get();
    }

    /** Matrículas activas en Systeme.io sin una persona local vinculada. */
    public function activosSinVincular(int $limite = 100): Collection
    {
        return $this->activosSinVincularQuery()
            ->orderByDesc('sincronizado_en')
            ->orderByDesc('id')
            ->limit($limite)
            ->get();
    }

    public function esOperacionDeAcceso(OperacionSysteme $operacion): bool
    {
        return in_array($operacion->tipo, self::TIPOS_OPERACION, true)
            || in_array($operacion->referencia_tipo, GestionAccesosDirectos::REFERENCIAS, true);
    }

    private function activosSinVincularQuery()
    {
        return InscripcionSysteme::query()
            ->where('systeme_activo', true)
            ->where(function ($q) {
                $q->whereNull('persona_id')
                    ->orWhere('vinculacion_estado', '!=', InscripcionSysteme::VINCULACION_VINCULADA);
            });
    }

    /** Unión de las filas de los tres tipos con columnas normalizadas (mismo orden en cada parte). */
    private function filas(): Builder
    {
        return $this->filasSysteme()
            ->unionAll($this->filasLicencia())
            ->unionAll($this->filasOtorgamiento());
    }

    /** Estados de operación que todavía pueden llegar a Systeme.io, para SQL. */
    private function enCursoSql(): string
    {
        return "'" . implode("','", GestionAccesosDirectos::OPERACION_EN_CURSO) . "'";
    }

    /** Hay un acceso directo dado a mano y aún sin confirmar para la persona y programa de la fila `$alias`. */
    private function otorgamientoEnCurso(Builder $q, string $alias): void
    {
        $q->selectRaw('1')
            ->from('acceso_movimiento as mx')
            ->join('operacion_systeme as ox', 'ox.id', '=', 'mx.operacion_id')
            ->whereColumn('mx.persona_id', "{$alias}.persona_id")
            ->whereColumn('mx.programa_id', "{$alias}.programa_id")
            ->where('mx.accion', AccesoMovimiento::ACCION_OTORGAR)
            ->whereRaw('ox.estado IN (' . $this->enCursoSql() . ')');
    }

    private function licenciaDe(Builder $q, string $alias): void
    {
        $q->selectRaw('1')
            ->from('licencia as lx')
            ->join('cupo_contrato as cx', 'cx.id', '=', 'lx.cupo_contrato_id')
            ->whereColumn('lx.persona_id', "{$alias}.persona_id")
            ->whereColumn('cx.programa_id', "{$alias}.programa_id");
    }

    /**
     * Matrículas directas: las de una persona y programa sin ninguna licencia. Si una persona tiene
     * varias matrículas del mismo curso, se muestra una (la activa o, si no hay, la más reciente);
     * una inactiva se oculta mientras haya una matrícula manual en curso para ese curso.
     */
    private function filasSysteme(): Builder
    {
        return DB::table('inscripcion_systeme as s')
            ->leftJoin('inscripcion as i', 'i.id', '=', 's.inscripcion_id')
            ->whereNotExists(fn (Builder $q) => $this->licenciaDe($q, 's'))
            ->where(function (Builder $q) {
                $q->whereNull('s.persona_id')
                    ->orWhereNull('s.programa_id')
                    ->orWhereNotExists(function (Builder $q) {
                        $q->selectRaw('1')
                            ->from('inscripcion_systeme as s2')
                            ->whereColumn('s2.persona_id', 's.persona_id')
                            ->whereColumn('s2.programa_id', 's.programa_id')
                            ->whereRaw('((s2.systeme_activo = 1 AND s.systeme_activo = 0) OR (s2.id > s.id AND (s2.systeme_activo = 1 OR s.systeme_activo = 0)))');
                    });
            })
            ->where(function (Builder $q) {
                $q->where('s.systeme_activo', true)
                    ->orWhereNotExists(fn (Builder $q) => $this->otorgamientoEnCurso($q, 's'));
            })
            ->select([
                DB::raw("'matricula' as tipo_fila"),
                DB::raw("'" . self::ORIGEN_SYSTEME . "' as origen"),
                's.id as fuente_id',
                's.persona_id',
                's.programa_id',
                's.email_contacto as email',
                's.curso_nombre_systeme as curso_systeme',
                DB::raw('NULL as licencia_id'),
                's.id_systeme_inscripcion as id_matricula',
                's.id as inscripcion_systeme_id',
                'i.empresa_id',
                'i.cohorte_id',
                // Systeme.io no informa la fecha de matrícula: si falta, la primera vez que se sincronizó
                DB::raw('COALESCE(s.fecha_matricula, s.primera_sincronizacion_en) as fecha_matricula'),
                's.sincronizado_en',
                DB::raw("CASE WHEN EXISTS (SELECT 1 FROM operacion_systeme ob WHERE ob.tipo = 'dar_de_baja_matricula'
                    AND ob.referencia_tipo = 'inscripcion_systeme' AND ob.referencia_id = s.id
                    AND ob.estado IN (" . $this->enCursoSql() . ')) THEN 1 ELSE 0 END as baja_en_curso'),
                DB::raw("CASE WHEN s.systeme_activo = 1 THEN '" . self::ESTADO_ACTIVO . "' ELSE '" . self::ESTADO_INACTIVO . "' END as estado"),
            ]);
    }

    /** Licencias: una por persona y programa (la activa o, si no hay, la más reciente). */
    private function filasLicencia(): Builder
    {
        return DB::table('licencia as l')
            ->join('cupo_contrato as c', 'c.id', '=', 'l.cupo_contrato_id')
            ->leftJoin('persona as lp', 'lp.id', '=', 'l.persona_id')
            ->leftJoin('inscripcion as i', 'i.id', '=', 'l.inscripcion_id')
            ->leftJoin('inscripcion_systeme as s', 's.id_systeme_inscripcion', '=', 'l.id_systeme_inscripcion')
            ->whereNotExists(function (Builder $q) {
                // Otra licencia de la misma persona y programa con más prioridad
                $q->selectRaw('1')
                    ->from('licencia as l2')
                    ->join('cupo_contrato as c2', 'c2.id', '=', 'l2.cupo_contrato_id')
                    ->whereColumn('l2.persona_id', 'l.persona_id')
                    ->whereColumn('c2.programa_id', 'c.programa_id')
                    ->whereRaw("((l2.estado = 'activa' AND l.estado <> 'activa') OR (l2.id > l.id AND (l2.estado = 'activa' OR l.estado <> 'activa')))");
            })
            ->select([
                DB::raw("'licencia' as tipo_fila"),
                DB::raw("'" . self::ORIGEN_LICENCIA . "' as origen"),
                'l.id as fuente_id',
                'l.persona_id',
                'c.programa_id',
                'lp.email',
                's.curso_nombre_systeme as curso_systeme',
                'l.id as licencia_id',
                'l.id_systeme_inscripcion as id_matricula',
                DB::raw('NULL as inscripcion_systeme_id'),
                'c.empresa_id',
                DB::raw('COALESCE(i.cohorte_id, c.cohorte_id) as cohorte_id'),
                DB::raw('COALESCE(s.fecha_matricula, l.habilitada_en) as fecha_matricula'),
                's.sincronizado_en',
                // Suspendida o revocada con la matrícula aún sin dar de baja
                DB::raw("CASE WHEN l.estado <> 'activa' AND l.id_systeme_inscripcion IS NOT NULL THEN 1 ELSE 0 END as baja_en_curso"),
                DB::raw("CASE
                    WHEN l.estado = 'suspendida' THEN '" . self::ESTADO_SUSPENDIDO . "'
                    WHEN l.estado = 'revocada' THEN '" . self::ESTADO_REVOCADO . "'
                    WHEN l.id_systeme_inscripcion IS NULL THEN '" . self::ESTADO_PENDIENTE . "'
                    WHEN s.id IS NOT NULL AND s.systeme_activo = 0 THEN '" . self::ESTADO_INCONSISTENTE . "'
                    ELSE '" . self::ESTADO_ACTIVO . "'
                END as estado"),
            ]);
    }

    /**
     * Accesos directos dados a mano cuya matrícula Systeme.io aún no confirma (se muestran como
     * pendientes). Al confirmarse, la cola registra la matrícula y la fila pasa a ser una «matricula».
     */
    private function filasOtorgamiento(): Builder
    {
        return DB::table('acceso_movimiento as m')
            ->join('operacion_systeme as o', 'o.id', '=', 'm.operacion_id')
            ->leftJoin('persona as mp', 'mp.id', '=', 'm.persona_id')
            ->where('m.accion', AccesoMovimiento::ACCION_OTORGAR)
            ->whereRaw('o.estado IN (' . $this->enCursoSql() . ')')
            ->whereNotExists(fn (Builder $q) => $this->licenciaDe($q, 'm'))
            ->whereNotExists(function (Builder $q) {
                $q->selectRaw('1')
                    ->from('inscripcion_systeme as sx')
                    ->whereColumn('sx.persona_id', 'm.persona_id')
                    ->whereColumn('sx.programa_id', 'm.programa_id')
                    ->where('sx.systeme_activo', true);
            })
            ->whereNotExists(function (Builder $q) {
                // Solo el movimiento más reciente de esa persona y curso
                $q->selectRaw('1')
                    ->from('acceso_movimiento as m2')
                    ->whereColumn('m2.persona_id', 'm.persona_id')
                    ->whereColumn('m2.programa_id', 'm.programa_id')
                    ->whereColumn('m2.id', '>', 'm.id');
            })
            ->select([
                DB::raw("'otorgamiento' as tipo_fila"),
                DB::raw("'" . self::ORIGEN_SYSTEME . "' as origen"),
                'm.id as fuente_id',
                'm.persona_id',
                'm.programa_id',
                'mp.email',
                DB::raw('NULL as curso_systeme'),
                DB::raw('NULL as licencia_id'),
                DB::raw('NULL as id_matricula'),
                DB::raw('NULL as inscripcion_systeme_id'),
                DB::raw('NULL as empresa_id'),
                DB::raw('NULL as cohorte_id'),
                'm.ocurrido_en as fecha_matricula',
                DB::raw('NULL as sincronizado_en'),
                DB::raw('0 as baja_en_curso'),
                DB::raw("'" . self::ESTADO_PENDIENTE . "' as estado"),
            ]);
    }
}
