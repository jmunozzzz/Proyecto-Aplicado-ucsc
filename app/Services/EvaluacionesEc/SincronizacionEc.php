<?php

namespace App\Services\EvaluacionesEc;

use App\Models\EcCorreoExcluido;
use App\Models\EcResultadoLiderazgo;
use App\Models\EcResultadoQuiz;
use App\Models\EcSincronizacion;
use App\Models\Persona;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Copia los resultados del doGet de Evolución Consciente a ec_resultado_quiz y ec_resultado_liderazgo.
 *
 * - Cada fila se identifica por su ID de la planilla (EC-0004, LID-0005): crear o actualizar.
 * - Las filas que ya no vienen (anuladas, duplicadas o borradas) quedan retiradas; si vuelven, se reactivan.
 * - Vínculo con la Persona por correo, solo si corresponde a una única persona; se reintenta en cada vuelta.
 * - Todo se aplica en una transacción: si algo falla no queda una copia a medias.
 * - Cada vuelta deja un registro en ec_sincronizacion (también si falla).
 * - Se omiten las filas de correos excluidos (personas que pidieron la supresión); sus IDs quedan en el
 *   registro para avisar que hay que borrarlas en la planilla.
 */
class SincronizacionEc
{
    public function __construct(private ClienteEvaluacionesEc $cliente) {}

    public function sincronizar(string $origen = 'programada'): EcSincronizacion
    {
        $inicio = now();

        try {
            $datos = $this->cliente->obtener();

            $resultado = DB::transaction(function () use ($datos) {
                $excluidos = EcCorreoExcluido::hashes();
                $omitidos = [];
                $quizzes = $this->sinExcluidos($datos['quizzes']['filas'], $excluidos, $omitidos);
                $liderazgo = $this->sinExcluidos($datos['liderazgo']['filas'], $excluidos, $omitidos);

                $personas = $this->personasPorCorreo(array_merge(array_column($quizzes, 'correo'), array_column($liderazgo, 'correo')));

                $grupos = $this->gruposDimensiones($datos['quizzes']['encabezados_dimensiones']);
                $q = $this->aplicar(EcResultadoQuiz::class, $quizzes, $personas,
                    fn (array $f) => $this->datosQuiz($f, $grupos));
                $l = $this->aplicar(EcResultadoLiderazgo::class, $liderazgo, $personas,
                    fn (array $f) => $this->datosLiderazgo($f));

                return [
                    'quizzes'      => $q['vigentes'],
                    'liderazgo'    => $l['vigentes'],
                    'nuevos'       => $q['nuevos'] + $l['nuevos'],
                    'actualizados' => $q['actualizados'] + $l['actualizados'],
                    'retirados'    => $q['retirados'] + $l['retirados'],
                    'sin_vincular' => $q['sin_vincular'] + $l['sin_vincular'],
                    'excluidos'     => count($omitidos),
                    'excluidos_ids' => $omitidos ? array_slice($omitidos, 0, 100) : null,
                ];
            });

            return EcSincronizacion::create($resultado + [
                'iniciada_en'           => $inicio,
                'terminada_en'          => now(),
                'estado'                => EcSincronizacion::ESTADO_OK,
                'origen'                => $origen,
                'dimensiones_liderazgo' => array_map(fn ($d) => ['codigo' => (string) ($d['codigo'] ?? ''), 'nombre' => (string) ($d['nombre'] ?? '')],
                    $datos['liderazgo']['dimensiones']),
                'generado_en_origen'    => $this->fecha($datos['generado_en']),
            ]);
        } catch (Throwable $e) {
            $mensaje = $e instanceof EvaluacionesEcException ? $e->getMessage() : 'Error inesperado: ' . class_basename($e);
            Log::warning('Sincronización de Evolución Consciente fallida', ['error' => $mensaje]);

            return EcSincronizacion::create([
                'iniciada_en'  => $inicio,
                'terminada_en' => now(),
                'estado'       => EcSincronizacion::ESTADO_ERROR,
                'origen'       => $origen,
                'error'        => mb_substr($mensaje, 0, 500),
            ]);
        }
    }

    /**
     * Quita las filas cuyo correo está excluido y anota sus IDs.
     *
     * @param  array<string, true>  $excluidos  hash => true
     * @param  list<string>  $omitidos
     */
    private function sinExcluidos(array $filas, array $excluidos, array &$omitidos): array
    {
        if ($excluidos === []) {
            return $filas;
        }

        return array_values(array_filter($filas, function ($f) use ($excluidos, &$omitidos) {
            if (! isset($excluidos[EcCorreoExcluido::hash((string) ($f['correo'] ?? ''))])) {
                return true;
            }
            $omitidos[] = mb_substr(trim((string) ($f['id'] ?? '')), 0, 40) ?: '(sin ID)';

            return false;
        }));
    }

    /**
     * @param  class-string<Model>  $modelo
     * @param  list<array<string, mixed>>  $filas
     * @param  array<string, int>  $personas  correo => persona_id
     * @param  callable(array): array  $mapear
     * @return array{vigentes: int, nuevos: int, actualizados: int, retirados: int, sin_vincular: int}
     */
    private function aplicar(string $modelo, array $filas, array $personas, callable $mapear): array
    {
        $ahora = now();
        $existentes = $modelo::query()->get()->keyBy('id_externo');
        $vistos = [];
        $c = ['vigentes' => 0, 'nuevos' => 0, 'actualizados' => 0, 'retirados' => 0, 'sin_vincular' => 0];

        foreach ($filas as $fila) {
            $id = mb_substr(trim((string) ($fila['id'] ?? '')), 0, 40);
            if ($id === '' || isset($vistos[$id])) {
                continue; // sin ID o repetido en la misma respuesta
            }
            $vistos[$id] = true;

            $correo = mb_substr(mb_strtolower(trim((string) ($fila['correo'] ?? ''))), 0, 255);
            $registro = $existentes->get($id);
            $atributos = $mapear($fila) + [
                'correo'      => $correo,
                'persona_id'  => $personas[$correo] ?? $registro?->persona_id,
                'retirado_en' => null,
            ];

            if ($registro === null) {
                $modelo::create($atributos + ['id_externo' => $id, 'sincronizado_en' => $ahora]);
                $c['nuevos']++;
            } else {
                $registro->fill($atributos);
                if ($registro->isDirty()) {
                    $c['actualizados']++;
                }
                $registro->sincronizado_en = $ahora;
                $registro->save();
            }

            $c['vigentes']++;
            if ($atributos['persona_id'] === null) {
                $c['sin_vincular']++;
            }
        }

        foreach ($existentes as $id => $registro) {
            if (! isset($vistos[$id]) && $registro->retirado_en === null) {
                $registro->update(['retirado_en' => $ahora]);
                $c['retirados']++;
            }
        }

        return $c;
    }

    /** @param  list<array{codigo: string, campo: string, indice: int}>  $grupos */
    private function datosQuiz(array $f, array $grupos): array
    {
        $valores = array_values((array) ($f['dimensiones'] ?? []));
        $dimensiones = [];
        foreach ($grupos as $g) {
            $dimensiones[$g['codigo']] ??= ['codigo' => $g['codigo'], 'nombre' => null, 'puntaje' => null, 'lectura' => null];
            $valor = $valores[$g['indice']] ?? null;
            $dimensiones[$g['codigo']][$g['campo']] = $g['campo'] === 'puntaje' ? $this->numero($valor) : $this->texto($valor, 255);
        }

        return [
            'empresa_texto' => $this->texto($f['empresa'] ?? null, 255),
            'modulo'        => $this->texto($f['modulo'] ?? null, 120) ?? '(sin módulo)',
            'medicion'      => match ($this->normalizar($f['medicion'] ?? '')) {
                'inicial' => 'inicial',
                'final'   => 'final',
                default   => null,
            },
            'fecha'         => $this->fecha($f['fecha'] ?? null),
            'puntaje'       => $this->numero($f['puntaje'] ?? null),
            'nivel'         => $this->texto($f['nivel'] ?? null, 80),
            'validacion'    => $this->texto($this->normalizar($f['validacion'] ?? ''), 40),
            'entrega'       => $this->texto($f['entrega'] ?? null, 80),
            'dimensiones'   => array_values($dimensiones),
        ];
    }

    private function datosLiderazgo(array $f): array
    {
        $dimensiones = [];
        foreach ((array) ($f['dimensiones'] ?? []) as $codigo => $valor) {
            if (preg_match('/^D(0[1-9]|1[0-2])$/', (string) $codigo)) {
                $dimensiones[(string) $codigo] = $this->numero($valor);
            }
        }
        ksort($dimensiones);

        return [
            'cargo'         => $this->texto($f['cargo'] ?? null, 255),
            'empresa_texto' => $this->texto($f['empresa'] ?? null, 255),
            'fecha'         => $this->fecha($f['fecha'] ?? null),
            'validacion'    => $this->texto($this->normalizar($f['validacion'] ?? ''), 40),
            'entrega'       => $this->texto($f['entrega'] ?? null, 80),
            'dimensiones'   => $dimensiones,
        ];
    }

    /**
     * Encabezados «D1 Nombre | D1 Puntaje | D1 Lectura | D2 …» → código, campo y posición.
     *
     * @return list<array{codigo: string, campo: string, indice: int}>
     */
    private function gruposDimensiones(array $encabezados): array
    {
        $grupos = [];
        foreach (array_values($encabezados) as $i => $h) {
            if (preg_match('/^D(\d{1,2})\s+(.+)$/u', trim((string) $h), $m)) {
                $campo = match (true) {
                    str_starts_with($this->normalizar($m[2]), 'nombre')  => 'nombre',
                    str_starts_with($this->normalizar($m[2]), 'puntaje') => 'puntaje',
                    str_starts_with($this->normalizar($m[2]), 'lectura') => 'lectura',
                    default => null,
                };
                if ($campo !== null) {
                    $grupos[] = ['codigo' => 'D' . (int) $m[1], 'campo' => $campo, 'indice' => $i];
                }
            }
        }

        return $grupos;
    }

    /** @return array<string, int> correo => persona_id (solo correos de una única persona) */
    private function personasPorCorreo(array $correos): array
    {
        $correos = array_values(array_unique(array_filter(array_map(fn ($c) => mb_strtolower(trim((string) $c)), $correos))));
        if ($correos === []) {
            return [];
        }

        $mapa = [];
        foreach (array_chunk($correos, 500) as $lote) {
            Persona::query()->whereIn(DB::raw('LOWER(TRIM(email))'), $lote)->get(['id', 'email'])
                ->groupBy(fn ($p) => mb_strtolower(trim((string) $p->email)))
                ->each(function ($grupo, $correo) use (&$mapa) {
                    if ($grupo->count() === 1) {
                        $mapa[$correo] = (int) $grupo->first()->id;
                    }
                });
        }

        return $mapa;
    }

    private function normalizar(mixed $valor): string
    {
        $texto = mb_strtolower(trim((string) $valor));

        return strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    }

    private function texto(mixed $valor, int $max): ?string
    {
        $texto = is_scalar($valor) ? trim((string) $valor) : '';

        return $texto === '' ? null : mb_substr($texto, 0, $max);
    }

    private function numero(mixed $valor): ?float
    {
        if (is_int($valor) || is_float($valor)) {
            return (float) $valor;
        }
        $texto = str_replace(',', '.', trim((string) $valor));

        return is_numeric($texto) ? (float) $texto : null;
    }

    private function fecha(mixed $valor): ?Carbon
    {
        if (! is_string($valor) || trim($valor) === '') {
            return null;
        }

        try {
            return Carbon::parse($valor)->setTimezone(config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}
