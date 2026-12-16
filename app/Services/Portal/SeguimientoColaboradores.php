<?php

namespace App\Services\Portal;

use App\Services\Cuestionarios\EscalaNota;
use App\Models\CupoContrato;
use App\Models\Empresa;
use App\Models\Licencia;
use App\Models\VHistorialFormacion;
use App\Services\Cuestionarios\NotasEvaluacion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Datos del Portal de RRHH de UNA empresa (la de la sesión).
 *
 * Fuentes: licencias de los cupos de la empresa y sus inscripciones (v_historial_formacion para
 * avance, asistencia, nota y última actividad), más las inscripciones de la empresa sin licencia.
 * Licencias sin inscripción local (cupo sin cohorte): el avance se calcula desde
 * modulo_completado. Minimización (Ley 21.719): sin RUT ni teléfono, y sin personas
 * anonimizadas ni con el tratamiento bloqueado. De las evaluaciones por módulo solo se muestran
 * la nota y si aprobó (NotasEvaluacion), nunca las respuestas.
 */
class SeguimientoColaboradores
{
    public function __construct(private NotasEvaluacion $notas) {}

    public const TRAMOS = ['sin_iniciar' => 'Sin iniciar', 'en_curso' => 'En curso', 'completado' => 'Completado'];

    /** @return Collection<int, array<string, mixed>> una fila por colaborador y programa */
    public function filas(Empresa $empresa): Collection
    {
        $licencias = Licencia::query()
            ->with(['persona', 'cupo.programa'])
            ->whereHas('cupo', fn ($q) => $q->where('empresa_id', $empresa->id))
            ->whereHas('persona', fn ($q) => $q->whereNull('anonimizada_en')->whereNull('bloqueada_en'))
            ->get();

        // Inscripciones de la empresa que no vienen de una licencia
        $inscripcionesLicencia = $licencias->pluck('inscripcion_id')->filter()->map(fn ($id) => (int) $id)->values()->all();
        $vista = VHistorialFormacion::query()
            ->where(fn ($q) => $q->where('empresa_id', $empresa->id)->orWhereIn('inscripcion_id', $inscripcionesLicencia ?: [0]))
            ->get()->keyBy('inscripcion_id');

        $vinculos = DB::table('historial_laboral')->where('empresa_id', $empresa->id)->whereNull('fecha_fin')
            ->orderBy('fecha_inicio')->get(['persona_id', 'cargo', 'area'])->keyBy('persona_id');
        $cohortesDatos = DB::table('cohorte')->whereIn('id', $vista->pluck('cohorte_id')->filter()->unique())->get(['id', 'nombre', 'estado'])->keyBy('id');
        $cohortes = $cohortesDatos->map(fn ($c) => $c->nombre);
        $certificados = $this->certificados($vista->keys()->all());

        $filas = collect();

        foreach ($licencias as $l) {
            $v = $l->inscripcion_id ? $vista->get($l->inscripcion_id) : null;
            [$avance, $ultima] = $v
                ? [$v->avance_pct !== null ? (float) $v->avance_pct : null, $v->ultimo_ingreso]
                : $this->avanceSinInscripcion($l->persona_id, (int) $l->cupo->programa_id);

            $filas->push($this->fila($l->persona, $vinculos->get($l->persona_id), [
                'programa_id'   => (int) $l->cupo->programa_id,
                'programa'      => $l->cupo->programa?->nombre,
                'cohorte'       => $v ? ($cohortes[$v->cohorte_id] ?? null) : null,
                'cohorte_estado' => $v ? ($cohortesDatos[$v->cohorte_id]->estado ?? null) : null,
                'licencia'      => $l->estado,
                'acceso'        => match (true) {
                    $l->estado !== Licencia::ESTADO_ACTIVA => 'Sin acceso',
                    filled($l->id_systeme_inscripcion)     => 'Matriculado',
                    default                                => 'Matrícula en proceso',
                },
                'estado_inscripcion' => $v?->estado,
                'avance'        => $avance,
                'ultima'        => $ultima,
                'asistencia'    => $v?->asistencia_pct !== null ? (float) $v->asistencia_pct : null,
                'nota'          => $v?->nota_final !== null ? (float) $v->nota_final : null,
                'certificado'   => $v ? ($certificados[(int) $v->inscripcion_id] ?? null) : null,
            ]));
        }

        foreach ($vista as $v) {
            if ((int) $v->empresa_id !== (int) $empresa->id || in_array((int) $v->inscripcion_id, $inscripcionesLicencia, true)) {
                continue;
            }
            $persona = \App\Models\Persona::query()->whereNull('anonimizada_en')->whereNull('bloqueada_en')->find($v->persona_id);
            if ($persona === null) {
                continue;
            }
            $filas->push($this->fila($persona, $vinculos->get($persona->id), [
                'programa_id'   => (int) DB::table('cohorte')->where('id', $v->cohorte_id)->value('programa_id'),
                'programa'      => $v->programa,
                'cohorte'       => $cohortes[$v->cohorte_id] ?? null,
                'cohorte_estado' => $cohortesDatos[$v->cohorte_id]->estado ?? null,
                'licencia'      => 'sin_licencia',
                'acceso'        => '—',
                'estado_inscripcion' => $v->estado,
                'avance'        => $v->avance_pct !== null ? (float) $v->avance_pct : null,
                'ultima'        => $v->ultimo_ingreso,
                'asistencia'    => $v->asistencia_pct !== null ? (float) $v->asistencia_pct : null,
                'nota'          => $v->nota_final !== null ? (float) $v->nota_final : null,
                'certificado'   => $certificados[(int) $v->inscripcion_id] ?? null,
            ]));
        }

        // Evaluaciones por módulo: si el programa las tiene, su nota final (parcial o final) es la
        // «nota» del colaborador; si no, se mantiene la nota final registrada en la inscripción.
        $filas = $this->notas->completar($filas)->map(fn ($f) => $f['evaluacion']['total'] > 0
            ? array_merge($f, ['nota' => $f['evaluacion']['nota']])
            : $f);

        return $filas->sortBy(fn ($f) => mb_strtolower($f['apellidos'] . ' ' . $f['nombres']))->values();
    }

    /** @param  array{q?: string, programa?: int|string, licencia?: string, tramo?: string}  $filtros */
    /**
     * Filas para la empresa (portal, CSV y reportes por correo): sin notas individuales, solo el resultado.
     * Las notas siguen disponibles para calcular promedios del equipo (kpis, porModulo).
     */
    public function paraEmpresa(Collection $filas): Collection
    {
        return $filas->map(function (array $f) {
            $ev = $f['evaluacion'] ?? ['total' => 0];
            if ($ev['total'] > 0) {
                $f['resultado'] = NotasEvaluacion::resultado($ev);
                $f['aprobado'] = $ev['aprobado'];
                $f['evaluacion']['modulos'] = array_map(
                    fn ($m) => ['orden' => $m['orden'], 'titulo' => $m['titulo'], 'aprobado' => $m['aprobado'], 'resultado' => NotasEvaluacion::resultadoModulo($m)],
                    $ev['modulos']
                );
            } else {
                // Programas sin evaluaciones por módulo: la nota final de la inscripción, como aprobado o no
                $f['aprobado'] = $f['nota'] === null ? null : EscalaNota::aprueba($f['nota']);
                $f['resultado'] = $f['aprobado'] === null ? 'Pendiente' : ($f['aprobado'] ? 'Aprobado' : 'No aprobado');
            }
            unset($f['nota'], $f['evaluacion']['nota']);

            return $f;
        })->values();
    }

    public function filtrar(Collection $filas, array $filtros): Collection
    {
        $q = mb_strtolower(trim((string) ($filtros['q'] ?? '')));

        return $filas->filter(function ($f) use ($q, $filtros) {
            if ($q !== '') {
                $texto = mb_strtolower($f['nombres'] . ' ' . $f['apellidos'] . ' ' . $f['email']);
                foreach (preg_split('/\s+/', $q) as $palabra) {
                    if (! str_contains($texto, $palabra)) {
                        return false;
                    }
                }
            }
            if (filled($filtros['programa'] ?? null) && $f['programa_id'] !== (int) $filtros['programa']) {
                return false;
            }
            if (filled($filtros['licencia'] ?? null) && $f['licencia'] !== $filtros['licencia']) {
                return false;
            }

            return ! filled($filtros['tramo'] ?? null) || $f['tramo'] === $filtros['tramo'];
        })->values();
    }

    /** @return array<string, int|float|null> */
    public function kpis(Empresa $empresa, Collection $filas): array
    {
        $cupos = CupoContrato::query()->where('empresa_id', $empresa->id)->where('estado', CupoContrato::ESTADO_VIGENTE)->withCount([
            'licencias as activas' => fn ($q) => $q->where('estado', Licencia::ESTADO_ACTIVA),
        ])->get();
        $activas = $filas->where('licencia', Licencia::ESTADO_ACTIVA);
        $conNota = $activas->filter(fn ($f) => ($f['evaluacion']['total'] ?? 0) > 0 && $f['evaluacion']['nota'] !== null);
        $rendidas = (int) $activas->sum(fn ($f) => $f['evaluacion']['rendidas'] ?? 0);

        return [
            // Con menos de MINIMO_PROMEDIO personas el promedio revelaría notas individuales
            'nota_promedio'  => $conNota->count() < NotasEvaluacion::MINIMO_PROMEDIO ? null : round($conNota->avg(fn ($f) => $f['evaluacion']['nota']), 1),
            'aprobacion'     => $rendidas === 0 ? null : round($activas->sum(fn ($f) => $f['evaluacion']['aprobadas'] ?? 0) / $rendidas * 100, 1),
            'evaluaciones'   => $rendidas,
            'colaboradores'  => $activas->pluck('persona_id')->unique()->count(),
            'contratados'    => (int) $cupos->sum('total'),
            'en_uso'         => (int) $cupos->sum('activas'),
            'disponibles'    => (int) $cupos->sum(fn ($c) => max(0, $c->total - $c->activas)),
            'avance'         => $activas->isEmpty() ? null : round($activas->avg(fn ($f) => $f['avance'] ?? 0), 1),
            'completaron'    => $filas->where('completado', true)->pluck('persona_id')->unique()->count(),
        ];
    }

    private function fila($persona, $vinculo, array $datos): array
    {
        $avance = $datos['avance'];
        $completado = ($avance !== null && $avance >= 100) || $datos['estado_inscripcion'] === 'aprobado';

        // array_merge: los valores calculados (p. ej. «ultima» como fecha) reemplazan a los recibidos
        return array_merge($datos, [
            'persona_id' => $persona->id,
            'nombres'    => $persona->nombres,
            'apellidos'  => $persona->apellidos,
            'email'      => $persona->email,
            'cargo'      => $vinculo?->cargo,
            'area'       => $vinculo?->area,
            'ultima'     => $datos['ultima'] ? Carbon::parse($datos['ultima']) : null,
            'completado' => $completado,
            'tramo'      => $completado ? 'completado' : (($avance ?? 0) > 0 ? 'en_curso' : 'sin_iniciar'),
        ]);
    }

    /** @return array{0: float|null, 1: string|null} avance y último módulo, desde modulo_completado */
    private function avanceSinInscripcion(int $personaId, int $programaId): array
    {
        $total = DB::table('modulo')->where('programa_id', $programaId)->where('systeme_presente', true)->count();
        if ($total === 0) {
            return [null, null];
        }
        $completados = DB::table('modulo_completado as mc')->join('modulo as m', 'm.id', '=', 'mc.modulo_id')
            ->where('mc.persona_id', $personaId)->where('m.programa_id', $programaId)->where('m.systeme_presente', true);

        return [
            min(100, round((clone $completados)->distinct()->count('mc.modulo_id') / $total * 100, 2)),
            (clone $completados)->max('mc.completado_en'),
        ];
    }

    /** @return array<int, string> inscripcion_id => «Emitido (folio)» del certificado vigente más reciente */
    private function certificados(array $inscripciones): array
    {
        if ($inscripciones === [] || ! Schema::hasTable('certificado')) {
            return [];
        }

        return DB::table('certificado')->whereIn('inscripcion_id', $inscripciones)->where('revocado', false)
            ->orderBy('fecha_emision')->get(['inscripcion_id', 'folio'])
            ->mapWithKeys(fn ($c) => [(int) $c->inscripcion_id => 'Emitido (' . $c->folio . ')'])->all();
    }
}
