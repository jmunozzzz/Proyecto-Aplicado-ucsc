<?php

namespace App\Services\Cuestionarios;

use App\Models\Cuestionario;
use App\Models\CuestionarioPregunta;
use App\Models\Modulo;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Reglas del panel interno de cuestionarios por módulo.
 *
 * - Un cuestionario por módulo, solo para módulos presentes en Systeme.io.
 * - Se edita en «borrador». Publicado queda bloqueado: para cambiarlo hay que despublicarlo, lo que
 *   se impide si alguien ya empezó a responderlo (cambiar las preguntas alteraría sus notas).
 * - Cada pregunta tiene exactamente una alternativa correcta y entre 2 y 6 alternativas
 *   (verdadero/falso siempre tiene 2).
 * Los errores de regla se informan con DomainException y un mensaje para mostrar.
 */
class GestionCuestionarios
{
    public function crear(Modulo $modulo, ?User $actor): Cuestionario
    {
        if ($modulo->systeme_presente === false) {
            throw new DomainException('Este módulo ya no está en Systeme.io: no se le puede crear un cuestionario.');
        }

        return DB::transaction(function () use ($modulo, $actor) {
            Modulo::query()->whereKey($modulo->id)->lockForUpdate()->first();
            if (Cuestionario::query()->where('modulo_id', $modulo->id)->exists()) {
                throw new DomainException('Este módulo ya tiene un cuestionario.');
            }

            return Cuestionario::create([
                'modulo_id'     => $modulo->id,
                'titulo'        => mb_substr('Evaluación: ' . $modulo->titulo, 0, 255),
                'exigencia_pct' => Cuestionario::EXIGENCIA_PCT,
                'estado'        => Cuestionario::ESTADO_BORRADOR,
                'creado_por'    => $actor?->usuarioDominio()?->id,
            ]);
        });
    }

    public function actualizarDatos(Cuestionario $cuestionario, string $titulo, ?string $instrucciones): void
    {
        DB::transaction(function () use ($cuestionario, $titulo, $instrucciones) {
            $this->bloquearEditable($cuestionario);
            $cuestionario->update(['titulo' => $titulo, 'instrucciones' => $instrucciones]);
        });
    }

    /**
     * Crea o reemplaza una pregunta con sus alternativas.
     *
     * @param  array{tipo: string, enunciado: string, puntaje: int, alternativas: list<array{texto: string, es_correcta: bool}>}  $datos
     */
    public function guardarPregunta(Cuestionario $cuestionario, ?CuestionarioPregunta $pregunta, array $datos): CuestionarioPregunta
    {
        $this->validarAlternativas($datos['tipo'], $datos['alternativas']);

        return DB::transaction(function () use ($cuestionario, $pregunta, $datos) {
            $this->bloquearEditable($cuestionario);

            if ($pregunta === null) {
                $pregunta = $cuestionario->preguntas()->create([
                    'orden'     => (int) $cuestionario->preguntas()->max('orden') + 1,
                    'tipo'      => $datos['tipo'],
                    'enunciado' => $datos['enunciado'],
                    'puntaje'   => $datos['puntaje'],
                ]);
            } else {
                $pregunta->update(['tipo' => $datos['tipo'], 'enunciado' => $datos['enunciado'], 'puntaje' => $datos['puntaje']]);
                $pregunta->alternativas()->delete();
            }

            foreach (array_values($datos['alternativas']) as $i => $alternativa) {
                $pregunta->alternativas()->create([
                    'orden'       => $i + 1,
                    'texto'       => $alternativa['texto'],
                    'es_correcta' => $alternativa['es_correcta'],
                ]);
            }

            $cuestionario->touch();

            return $pregunta;
        });
    }

    public function eliminarPregunta(Cuestionario $cuestionario, CuestionarioPregunta $pregunta): void
    {
        DB::transaction(function () use ($cuestionario, $pregunta) {
            $this->bloquearEditable($cuestionario);
            $pregunta->delete();
            $this->renumerar($cuestionario);
            $cuestionario->touch();
        });
    }

    /** @param  'subir'|'bajar'  $direccion */
    public function moverPregunta(Cuestionario $cuestionario, CuestionarioPregunta $pregunta, string $direccion): void
    {
        DB::transaction(function () use ($cuestionario, $pregunta, $direccion) {
            $this->bloquearEditable($cuestionario);

            $ids = $cuestionario->preguntas()->pluck('id')->all();
            $i = array_search($pregunta->id, $ids, true);
            $j = $direccion === 'subir' ? $i - 1 : $i + 1;
            if ($i === false || ! isset($ids[$j])) {
                return;
            }
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];

            foreach ($ids as $pos => $id) {
                CuestionarioPregunta::query()->whereKey($id)->update(['orden' => $pos + 1]);
            }
        });
    }

    public function publicar(Cuestionario $cuestionario): void
    {
        DB::transaction(function () use ($cuestionario) {
            $this->bloquearEditable($cuestionario);

            $problemas = $this->problemasParaPublicar($cuestionario->fresh());
            if ($problemas !== []) {
                throw new DomainException('No se puede publicar: ' . implode(' ', $problemas));
            }

            $cuestionario->update(['estado' => Cuestionario::ESTADO_PUBLICADO, 'publicado_en' => now()]);
        });
    }

    public function despublicar(Cuestionario $cuestionario): void
    {
        DB::transaction(function () use ($cuestionario) {
            $actual = Cuestionario::query()->whereKey($cuestionario->id)->lockForUpdate()->firstOrFail();
            if (! $actual->publicado()) {
                throw new DomainException('El cuestionario ya está en borrador.');
            }
            if ($actual->intentos()->whereNotNull('iniciado_en')->exists()) {
                throw new DomainException('No se puede despublicar: ya hay personas que empezaron a responderlo y cambiar las preguntas alteraría sus notas.');
            }

            $cuestionario->update(['estado' => Cuestionario::ESTADO_BORRADOR, 'publicado_en' => null]);
        });
    }

    /** @return list<string> motivos que impiden publicar (vacío si se puede) */
    public function problemasParaPublicar(Cuestionario $cuestionario): array
    {
        $preguntas = $cuestionario->preguntas()->with('alternativas')->get();
        if ($preguntas->isEmpty()) {
            return ['agrega al menos una pregunta.'];
        }

        $problemas = [];
        foreach ($preguntas as $n => $pregunta) {
            $correctas = $pregunta->alternativas->where('es_correcta', true)->count();
            if ($pregunta->alternativas->count() < CuestionarioPregunta::MIN_ALTERNATIVAS || $correctas !== 1) {
                $problemas[] = 'la pregunta ' . ($n + 1) . ' debe tener al menos dos alternativas y una sola correcta.';
            }
        }

        return $problemas;
    }

    /** @param  list<array{texto: string, es_correcta: bool}>  $alternativas */
    private function validarAlternativas(string $tipo, array $alternativas): void
    {
        if (! array_key_exists($tipo, CuestionarioPregunta::TIPOS)) {
            throw new DomainException('El tipo de pregunta no es válido.');
        }

        $cantidad = count($alternativas);
        if ($tipo === CuestionarioPregunta::TIPO_VERDADERO_FALSO && $cantidad !== 2) {
            throw new DomainException('Una pregunta de verdadero o falso tiene exactamente dos alternativas.');
        }
        if ($cantidad < CuestionarioPregunta::MIN_ALTERNATIVAS || $cantidad > CuestionarioPregunta::MAX_ALTERNATIVAS) {
            throw new DomainException('La pregunta debe tener entre 2 y 6 alternativas.');
        }
        if (count(array_filter($alternativas, fn ($a) => $a['es_correcta'])) !== 1) {
            throw new DomainException('Marca una sola alternativa como correcta.');
        }

        $textos = array_map(fn ($a) => mb_strtolower(trim($a['texto'])), $alternativas);
        if (in_array('', $textos, true)) {
            throw new DomainException('Las alternativas no pueden quedar vacías.');
        }
        if (count(array_unique($textos)) !== $cantidad) {
            throw new DomainException('Hay alternativas repetidas.');
        }
    }

    /** Bloquea la fila del cuestionario y exige que esté en borrador. */
    private function bloquearEditable(Cuestionario $cuestionario): void
    {
        $actual = Cuestionario::query()->whereKey($cuestionario->id)->lockForUpdate()->firstOrFail();
        if ($actual->publicado()) {
            throw new DomainException('El cuestionario está publicado. Despublícalo para editarlo.');
        }
    }

    private function renumerar(Cuestionario $cuestionario): void
    {
        foreach ($cuestionario->preguntas()->pluck('id') as $pos => $id) {
            CuestionarioPregunta::query()->whereKey($id)->update(['orden' => $pos + 1]);
        }
    }
}
