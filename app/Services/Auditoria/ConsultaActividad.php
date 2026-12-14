<?php

namespace App\Services\Auditoria;

use App\Models\Empresa;
use App\Models\Usuario;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Lectura de `auditoria_acceso` para el Historial de actividad: filtros, paginación y filas listas
 * para mostrar (quién, qué, módulo, registro afectado, campos cambiados).
 */
class ConsultaActividad
{
    public const POR_PAGINA = 30;

    public function __construct(private CatalogoActividad $catalogo) {}

    public function disponible(): bool
    {
        return Schema::hasTable('auditoria_acceso');
    }

    /**
     * @param  array{usuario?: mixed, modulo?: ?string, tipo?: ?string, empresa?: mixed, desde?: ?string, hasta?: ?string}  $filtros
     */
    public function listar(array $filtros, int $porPagina = self::POR_PAGINA): LengthAwarePaginator
    {
        $pagina = $this->consulta($filtros)->paginate($porPagina)->withQueryString();
        $pagina->setCollection($this->hidratar($pagina->getCollection()));

        return $pagina;
    }

    public function contar(array $filtros): int
    {
        return $this->consulta($filtros)->count();
    }

    public function recorrer(array $filtros, callable $porFila, int $tanda = 500): void
    {
        $this->consulta($filtros)->chunk($tanda, function (Collection $filas) use ($porFila) {
            foreach ($this->hidratar($filas) as $fila) {
                $porFila($fila);
            }
        });
    }

    public function ultimoId(): int
    {
        return (int) DB::table('auditoria_acceso')->max('id');
    }

    /** Cuentas que aparecen en la auditoría (para el filtro «Quién»). */
    public function usuarios(): Collection
    {
        $ids = DB::table('auditoria_acceso')->whereNotNull('usuario_id')->distinct()->pluck('usuario_id');

        return Usuario::query()->with('persona')->whereIn('id', $ids)->get()
            ->map(fn (Usuario $u) => ['id' => $u->id, 'nombre' => $u->nombreVisible()])
            ->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** Empresas que aparecen en la auditoría (para el filtro «Empresa»). */
    public function empresas(): Collection
    {
        $ids = DB::table('auditoria_acceso')->whereNotNull('empresa_id')->distinct()->pluck('empresa_id');

        return Empresa::query()->whereIn('id', $ids)->orderBy('razon_social')->get(['id', 'razon_social']);
    }

    private function consulta(array $f): Builder
    {
        $q = DB::table('auditoria_acceso as a');

        $usuario = (string) ($f['usuario'] ?? '');
        if ($usuario === 'sistema') {
            $q->whereNull('a.usuario_id');
        } elseif (ctype_digit($usuario)) {
            $q->where('a.usuario_id', (int) $usuario);
        }

        if ($raices = $this->catalogo->raices((string) ($f['modulo'] ?? ''))) {
            $this->deRaices($q, $raices);
        }

        $tipo = (string) ($f['tipo'] ?? '');
        if ($tipo === 'sesion') {
            $this->deRaices($q, ['sesion']);
        } elseif (isset(CatalogoActividad::TIPOS[$tipo])) {
            $q->where('a.accion', $tipo)->where(fn ($w) => $w->where('a.recurso', '!=', 'sesion')->where('a.recurso', 'not like', 'sesion.%'));
        }

        if (ctype_digit((string) ($f['empresa'] ?? ''))) {
            $q->where('a.empresa_id', (int) $f['empresa']);
        }

        if (is_int($f['hasta_id'] ?? null)) {
            $q->where('a.id', '<=', $f['hasta_id']);
        }

        if ($desde = $this->fecha($f['desde'] ?? null)) {
            $q->where('a.ocurrido_en', '>=', $desde->startOfDay());
        }
        if ($hasta = $this->fecha($f['hasta'] ?? null)) {
            $q->where('a.ocurrido_en', '<=', $hasta->endOfDay());
        }

        return $q->select(['a.*'])->orderByDesc('a.ocurrido_en')->orderByDesc('a.id');
    }

    /** @param  list<string>  $raices */
    private function deRaices(Builder $q, array $raices): void
    {
        $q->where(function ($w) use ($raices) {
            foreach ($raices as $raiz) {
                $w->orWhere('a.recurso', $raiz)->orWhere('a.recurso', 'like', $raiz . '.%');
            }
        });
    }

    private function fecha(mixed $valor): ?Carbon
    {
        if (! is_string($valor) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $valor);
        } catch (Throwable) {
            return null;
        }
    }

    /** @return Collection<int, object> */
    private function hidratar(Collection $filas): Collection
    {
        // Intentos de ingreso fallidos: registro_id es la cuenta sobre la que se intentó
        $cuentas = $filas->whereIn('recurso', ['sesion.ingreso_fallido', 'sesion.restablecimiento_solicitado'])->pluck('registro_id')->filter(fn ($id) => ctype_digit((string) $id));
        $usuarios = Usuario::query()->with('persona')
            ->whereIn('id', $filas->pluck('usuario_id')->filter()->merge($cuentas)->unique())->get()->keyBy('id');
        $empresas = Empresa::query()->whereIn('id', $filas->pluck('empresa_id')->filter()->unique())->get(['id', 'razon_social'])->keyBy('id');

        return $filas->map(function ($f) use ($usuarios, $empresas) {
            $usuario = $f->usuario_id ? $usuarios->get($f->usuario_id) : null;
            $detalle = isset($f->detalle) && $f->detalle !== null ? (json_decode((string) $f->detalle, true) ?: []) : [];
            $registro = $f->registro_id !== null ? (string) $f->registro_id : null;
            $texto = $this->catalogo->texto($f->accion, $f->recurso);
            if (in_array($f->recurso, ['sesion.ingreso_fallido', 'sesion.restablecimiento_solicitado'], true)) {
                $cuenta = $registro !== null ? $usuarios->get((int) $registro) : null;
                $texto .= $cuenta !== null ? ' en la cuenta de ' . $cuenta->nombreVisible() : ' con un correo sin cuenta activa';
                $registro = null;
            }

            return (object) [
                'id'          => $f->id,
                'ocurrido_en' => Carbon::parse($f->ocurrido_en),
                'quien'       => $usuario?->nombreVisible() ?? ($f->usuario_id ? 'Usuario #' . $f->usuario_id : 'Sistema'),
                'es_sistema'  => $f->usuario_id === null,
                'tipo'        => $this->catalogo->tipo($f->accion, $f->recurso),
                'texto'       => $texto,
                'modulo'      => $this->catalogo->modulo($f->recurso),
                'recurso'     => $f->recurso,
                'registro'    => $registro,
                'empresa'     => $f->empresa_id ? $empresas->get($f->empresa_id) : null,
                'enlace'      => $this->catalogo->enlace($f->recurso, $registro, $f->empresa_id ? (int) $f->empresa_id : null),
                'cambios'     => $this->cambios($detalle),
            ];
        });
    }

    /** «empresa: razón social, rubro id» por cada registro modificado; creaciones y eliminaciones sin campos. */
    private function cambios(array $detalle): array
    {
        // Cambio de un valor que no es dato personal (p. ej. el rol de una cuenta): «de X a Y»
        if (isset($detalle['antes'], $detalle['despues'])) {
            return ['de «' . $detalle['antes'] . '» a «' . $detalle['despues'] . '»'];
        }

        return collect($detalle['cambios'] ?? [])
            ->filter(fn ($c) => is_array($c) && ($c['tipo'] ?? '') === 'modificacion' && ! empty($c['campos']))
            ->map(fn ($c) => str_replace('_', ' ', (string) $c['tabla']) . ': ' . implode(', ', array_map(fn ($campo) => str_replace('_', ' ', (string) $campo), (array) $c['campos'])))
            ->values()->all();
    }
}
