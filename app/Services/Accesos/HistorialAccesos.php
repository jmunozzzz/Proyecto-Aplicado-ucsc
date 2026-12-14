<?php

namespace App\Services\Accesos;

use App\Models\Empresa;
use App\Models\OperacionSysteme;
use App\Models\Persona;
use App\Models\Programa;
use App\Models\Usuario;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de accesos (fase 3): una sola línea de tiempo con cada vez que alguien obtuvo o perdió
 * acceso a un curso, venga de donde venga. Une, sin copiar datos:
 *
 * - manual:    acceso directo dado o quitado desde Gestión de accesos (acceso_movimiento).
 * - licencia:  licencia de empresa habilitada, reactivada, suspendida o revocada (licencia_movimiento),
 *              a mano, por carga de nómina o por una regla automática.
 * - operacion: matrícula o baja encolada por otra vía (reglas automáticas, privacidad); las de
 *              acceso_movimiento y licencia ya salen en su propia fila.
 * - systeme:   alta o baja hecha directamente en Systeme.io, detectada en la sincronización (acceso_evento_sync).
 *
 * Cada fila: fecha, persona, curso, empresa (si aplica), sentido (otorgar o retirar), acción original,
 * motivo, responsable (null = sistema) y operación de Systeme.io con su estado.
 */
class HistorialAccesos
{
    public const ORIGENES = [
        'manual'    => 'Gestión de accesos',
        'licencia'  => 'Licencia de empresa',
        'operacion' => 'Regla u otra vía',
        'systeme'   => 'Directo en Systeme.io',
    ];

    public const SENTIDOS = [
        'otorgar' => 'Obtuvo acceso',
        'retirar' => 'Perdió acceso',
    ];

    /** Acción original de cada fuente → texto visible. */
    public const ACCIONES = [
        'manual:otorgar'             => 'Acceso directo dado',
        'manual:retirar'             => 'Acceso directo quitado',
        'licencia:habilitar'         => 'Licencia habilitada',
        'licencia:reactivar'         => 'Licencia reactivada',
        'licencia:suspender'         => 'Licencia suspendida',
        'licencia:revocar'           => 'Licencia revocada',
        'operacion:matricular'       => 'Matrícula en Systeme.io',
        'operacion:dar_de_baja_matricula' => 'Baja de matrícula en Systeme.io',
        'systeme:alta'               => 'Matrícula hecha en Systeme.io',
        'systeme:baja'               => 'Baja hecha en Systeme.io',
    ];

    /** Operaciones de la cola que ya salen en la fila de su propia fuente. */
    private const REFERENCIAS_CON_HISTORIAL = ['acceso_movimiento', 'licencia', 'inscripcion_systeme'];

    /** Tipos de referencia de una operación → por qué se encoló (fuente «operacion»). */
    public const VIAS_OPERACION = [
        ''                => 'Regla automática',
        'solicitud_datos' => 'Solicitud de privacidad',
    ];

    public const POR_PAGINA = 25;

    public function disponible(): bool
    {
        return Schema::hasTable('acceso_movimiento') && Schema::hasTable('operacion_systeme');
    }

    /**
     * @param  array{q?: ?string, persona?: mixed, programa?: mixed, empresa?: mixed, origen?: ?string, sentido?: ?string, responsable?: mixed, desde?: ?string, hasta?: ?string}  $filtros
     */
    public function listar(array $filtros, int $porPagina = self::POR_PAGINA): LengthAwarePaginator
    {
        $pagina = $this->consulta($filtros)->paginate($porPagina)->withQueryString();
        $pagina->setCollection($this->hidratar($pagina->getCollection()));

        return $pagina;
    }

    /** Todas las filas filtradas, por tandas (para exportar). */
    public function recorrer(array $filtros, callable $porFila, int $tanda = 500): int
    {
        $total = 0;
        $this->consulta($filtros)->chunk($tanda, function (Collection $filas) use ($porFila, &$total) {
            foreach ($this->hidratar($filas) as $fila) {
                $porFila($fila);
                $total++;
            }
        });

        return $total;
    }

    public function contar(array $filtros): int
    {
        return $this->consulta($filtros)->count();
    }

    /** Últimos movimientos de una persona o de un curso (para sus fichas). */
    public function recientes(array $filtros, int $limite = 10): Collection
    {
        if (! $this->disponible()) {
            return collect();
        }

        return $this->hidratar($this->consulta($filtros)->limit($limite)->get());
    }

    /** Personas que han hecho cambios (para el filtro «Responsable»). */
    public function responsables(): Collection
    {
        $ids = collect([
            DB::table('acceso_movimiento')->whereNotNull('usuario_id')->distinct()->pluck('usuario_id'),
            Schema::hasTable('licencia_movimiento') ? DB::table('licencia_movimiento')->whereNotNull('responsable_id')->distinct()->pluck('responsable_id') : collect(),
        ])->flatten()->unique()->values();

        return Usuario::query()->with('persona')->whereIn('id', $ids)->get()
            ->map(fn (Usuario $u) => ['id' => $u->id, 'nombre' => $u->nombreVisible()])
            ->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    // ── Consulta unificada ──

    private function consulta(array $filtros): Builder
    {
        $partes = array_filter([
            $this->desdeManual(),
            $this->desdeLicencias(),
            $this->desdeOperaciones(),
            $this->desdeSysteme(),
        ]);

        $union = array_shift($partes);
        foreach ($partes as $parte) {
            $union->unionAll($parte);
        }

        $q = DB::query()->fromSub($union, 'h');
        $this->filtrar($q, $filtros);

        return $q->orderByDesc('h.ocurrido_en')->orderByDesc('h.fuente')->orderByDesc('h.fuente_id');
    }

    private function desdeManual(): Builder
    {
        return DB::table('acceso_movimiento as m')->select([
            DB::raw("'manual' as fuente"), 'm.id as fuente_id', 'm.ocurrido_en', 'm.persona_id', 'm.programa_id',
            DB::raw('NULL as empresa_id'), 'm.accion as sentido', 'm.accion as accion', 'm.motivo',
            'm.usuario_id', 'm.operacion_id', DB::raw('NULL as via'), DB::raw('0 as fecha_aproximada'),
        ]);
    }

    private function desdeLicencias(): ?Builder
    {
        if (! Schema::hasTable('licencia_movimiento') || ! Schema::hasTable('licencia') || ! Schema::hasTable('cupo_contrato')) {
            return null;
        }

        return DB::table('licencia_movimiento as lm')
            ->join('licencia as l', 'l.id', '=', 'lm.licencia_id')
            ->join('cupo_contrato as c', 'c.id', '=', 'l.cupo_contrato_id')
            ->select([
                DB::raw("'licencia' as fuente"), 'lm.id as fuente_id', 'lm.ocurrido_en', 'l.persona_id', 'c.programa_id',
                'c.empresa_id', DB::raw("CASE WHEN lm.accion IN ('habilitar','reactivar') THEN 'otorgar' ELSE 'retirar' END as sentido"),
                'lm.accion', 'lm.motivo', 'lm.responsable_id as usuario_id', 'lm.operacion_systeme_id as operacion_id',
                DB::raw('NULL as via'), DB::raw('0 as fecha_aproximada'),
            ]);
    }

    private function desdeOperaciones(): Builder
    {
        $q = DB::table('operacion_systeme as o')
            ->whereIn('o.tipo', ['matricular', 'dar_de_baja_matricula'])
            ->where(fn ($w) => $w->whereNull('o.referencia_tipo')->orWhereNotIn('o.referencia_tipo', self::REFERENCIAS_CON_HISTORIAL))
            // Curso: el de la matrícula (course_id) o el de la matrícula dada de baja (enrollment_id)
            ->leftJoin('programa as po', 'po.id_systeme_curso', '=', 'o.payload->course_id');

        if (Schema::hasTable('inscripcion_systeme')) {
            $q->leftJoin('inscripcion_systeme as io', 'io.id_systeme_inscripcion', '=', 'o.payload->enrollment_id');
            $programa = DB::raw('COALESCE(po.id, io.programa_id) as programa_id');
            $persona = DB::raw('COALESCE(o.persona_id, io.persona_id) as persona_id');
        } else {
            $programa = 'po.id as programa_id';
            $persona = 'o.persona_id';
        }

        return $q->select([
            DB::raw("'operacion' as fuente"), 'o.id as fuente_id', 'o.creada_en as ocurrido_en', $persona, $programa,
            'o.empresa_id', DB::raw("CASE WHEN o.tipo = 'matricular' THEN 'otorgar' ELSE 'retirar' END as sentido"),
            'o.tipo as accion', DB::raw('NULL as motivo'), 'o.solicitada_por as usuario_id', 'o.id as operacion_id',
            'o.referencia_tipo as via', DB::raw('0 as fecha_aproximada'),
        ]);
    }

    private function desdeSysteme(): ?Builder
    {
        if (! Schema::hasTable('acceso_evento_sync')) {
            return null;
        }

        return DB::table('acceso_evento_sync as e')->select([
            DB::raw("'systeme' as fuente"), 'e.id as fuente_id', 'e.ocurrido_en', 'e.persona_id', 'e.programa_id',
            DB::raw('NULL as empresa_id'), DB::raw("CASE WHEN e.accion = 'alta' THEN 'otorgar' ELSE 'retirar' END as sentido"),
            'e.accion', DB::raw('NULL as motivo'), DB::raw('NULL as usuario_id'), DB::raw('NULL as operacion_id'),
            DB::raw('NULL as via'), 'e.fecha_aproximada',
        ]);
    }

    private function filtrar(Builder $q, array $f): void
    {
        if ($texto = trim((string) ($f['q'] ?? ''))) {
            // Sin distinguir mayúsculas aunque la columna tenga intercalación binaria
            $like = '%' . mb_strtolower($texto) . '%';
            $nombreCompleto = DB::getDriverName() === 'sqlite' ? "(nombres || ' ' || apellidos)" : "CONCAT(nombres, ' ', apellidos)";
            $q->whereIn('h.persona_id', fn ($s) => $s->select('id')->from('persona')->where(fn ($w) => $w
                ->whereRaw("LOWER({$nombreCompleto}) like ?", [$like])
                ->orWhereRaw('LOWER(email) like ?', [$like])));
        }

        foreach (['persona' => 'persona_id', 'programa' => 'programa_id', 'empresa' => 'empresa_id'] as $filtro => $columna) {
            if (ctype_digit((string) ($f[$filtro] ?? ''))) {
                $q->where("h.{$columna}", (int) $f[$filtro]);
            }
        }

        if (isset(self::ORIGENES[$f['origen'] ?? ''])) {
            $q->where('h.fuente', $f['origen']);
        }
        if (isset(self::SENTIDOS[$f['sentido'] ?? ''])) {
            $q->where('h.sentido', $f['sentido']);
        }

        $responsable = (string) ($f['responsable'] ?? '');
        if ($responsable === 'sistema') {
            $q->whereNull('h.usuario_id');
        } elseif (ctype_digit($responsable)) {
            $q->where('h.usuario_id', (int) $responsable);
        }

        if ($desde = $this->fecha($f['desde'] ?? null)) {
            $q->where('h.ocurrido_en', '>=', $desde->startOfDay());
        }
        if ($hasta = $this->fecha($f['hasta'] ?? null)) {
            $q->where('h.ocurrido_en', '<=', $hasta->endOfDay());
        }
    }

    private function fecha(mixed $valor): ?Carbon
    {
        if (! is_string($valor) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $valor);
        } catch (\Throwable) {
            return null;
        }
    }

    // ── Filas listas para mostrar ──

    /** @return Collection<int, object> */
    private function hidratar(Collection $filas): Collection
    {
        $ids = fn (string $c) => $filas->pluck($c)->filter()->unique()->values();

        $personas = Persona::query()->whereIn('id', $ids('persona_id'))->get(['id', 'nombres', 'apellidos', 'email'])->keyBy('id');
        $programas = Programa::query()->whereIn('id', $ids('programa_id'))->get(['id', 'nombre'])->keyBy('id');
        $empresas = Empresa::query()->whereIn('id', $ids('empresa_id'))->get(['id', 'razon_social'])->keyBy('id');
        $usuarios = Usuario::query()->with('persona')->whereIn('id', $ids('usuario_id'))->get()->keyBy('id');
        $operaciones = OperacionSysteme::query()->whereIn('id', $ids('operacion_id'))->get(['id', 'tipo', 'estado', 'ultimo_error'])->keyBy('id');

        return $filas->map(function ($f) use ($personas, $programas, $empresas, $usuarios, $operaciones) {
            $fuente = $f->fuente;
            $usuario = $f->usuario_id ? $usuarios->get($f->usuario_id) : null;

            return (object) [
                'clave'            => $fuente . '-' . $f->fuente_id,
                'fuente'           => $fuente,
                'origen'           => self::ORIGENES[$fuente] ?? $fuente,
                'via'              => $fuente === 'operacion' ? (self::VIAS_OPERACION[(string) $f->via] ?? 'Otra operación') : null,
                'ocurrido_en'      => $f->ocurrido_en ? Carbon::parse($f->ocurrido_en) : null,
                'fecha_aproximada' => (bool) $f->fecha_aproximada,
                'sentido'          => $f->sentido,
                'sentido_label'    => self::SENTIDOS[$f->sentido] ?? $f->sentido,
                'accion_label'     => self::ACCIONES[$fuente . ':' . $f->accion] ?? $f->accion,
                'motivo'           => $f->motivo,
                'persona_id'       => $f->persona_id,
                'persona'          => $f->persona_id ? $personas->get($f->persona_id) : null,
                'programa'         => $f->programa_id ? $programas->get($f->programa_id) : null,
                'empresa'          => $f->empresa_id ? $empresas->get($f->empresa_id) : null,
                'responsable'      => $usuario?->nombreVisible()
                    ?? ($f->usuario_id ? 'Usuario #' . $f->usuario_id : ($fuente === 'systeme' ? 'En Systeme.io' : 'Sistema')),
                'es_sistema'       => $f->usuario_id === null,
                'operacion'        => $f->operacion_id ? $operaciones->get($f->operacion_id) : null,
            ];
        });
    }
}
