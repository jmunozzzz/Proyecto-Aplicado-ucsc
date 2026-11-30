<?php

namespace App\Http\Requests\Cuestionarios;

use App\Models\CuestionarioPregunta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Formulario de pregunta. Alternativa única: hasta 6 casillas de texto (las vacías se ignoran) y
 * `correcta` con el índice de la casilla correcta. Verdadero/falso: `vf_correcta`.
 */
class GuardarPreguntaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-programas') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $alternativas = [];
        foreach ((array) $this->input('alternativas', []) as $i => $alt) {
            $alternativas[$i] = ['texto' => is_array($alt) ? trim((string) ($alt['texto'] ?? '')) : ''];
        }

        $this->merge([
            'enunciado'    => trim((string) $this->input('enunciado', '')),
            'alternativas' => $alternativas,
        ]);
    }

    public function rules(): array
    {
        return [
            'tipo'               => ['required', Rule::in(array_keys(CuestionarioPregunta::TIPOS))],
            'enunciado'          => ['required', 'string', 'max:1000'],
            'puntaje'            => ['required', 'integer', 'min:1', 'max:' . CuestionarioPregunta::MAX_PUNTAJE],
            'alternativas'       => ['array', 'max:' . CuestionarioPregunta::MAX_ALTERNATIVAS],
            'alternativas.*.texto' => ['nullable', 'string', 'max:500'],
            'correcta'           => ['nullable', 'integer', 'min:0', 'max:' . (CuestionarioPregunta::MAX_ALTERNATIVAS - 1)],
            'vf_correcta'        => ['nullable', Rule::in(['verdadero', 'falso'])],
        ];
    }

    public function messages(): array
    {
        return [
            'tipo.required'      => 'Elige el tipo de pregunta.',
            'tipo.in'            => 'El tipo de pregunta no es válido.',
            'enunciado.required' => 'Escribe el enunciado de la pregunta.',
            'enunciado.max'      => 'El enunciado no puede superar los 1.000 caracteres.',
            'puntaje.required'   => 'Indica el puntaje de la pregunta.',
            'puntaje.integer'    => 'El puntaje debe ser un número entero.',
            'puntaje.min'        => 'El puntaje mínimo es 1.',
            'puntaje.max'        => 'El puntaje máximo es ' . CuestionarioPregunta::MAX_PUNTAJE . '.',
            'alternativas.max'   => 'Una pregunta admite hasta ' . CuestionarioPregunta::MAX_ALTERNATIVAS . ' alternativas.',
            'alternativas.*.texto.max' => 'Cada alternativa admite hasta 500 caracteres.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->input('tipo') === CuestionarioPregunta::TIPO_VERDADERO_FALSO) {
                if (! $this->filled('vf_correcta')) {
                    $validator->errors()->add('vf_correcta', 'Indica si la afirmación es verdadera o falsa.');
                }

                return;
            }

            $conTexto = array_filter($this->input('alternativas', []), fn ($a) => $a['texto'] !== '');
            if (count($conTexto) < CuestionarioPregunta::MIN_ALTERNATIVAS) {
                $validator->errors()->add('alternativas', 'Escribe al menos dos alternativas.');

                return;
            }
            $correcta = $this->input('correcta');
            if ($correcta === null || $correcta === '' || ! isset($conTexto[(int) $correcta])) {
                $validator->errors()->add('correcta', 'Marca cuál de las alternativas escritas es la correcta.');
            }
        }];
    }

    /**
     * Datos normalizados para GestionCuestionarios::guardarPregunta().
     *
     * @return array{tipo: string, enunciado: string, puntaje: int, alternativas: list<array{texto: string, es_correcta: bool}>}
     */
    public function datos(): array
    {
        $tipo = (string) $this->input('tipo');

        if ($tipo === CuestionarioPregunta::TIPO_VERDADERO_FALSO) {
            $verdadero = $this->input('vf_correcta') === 'verdadero';
            $alternativas = [
                ['texto' => 'Verdadero', 'es_correcta' => $verdadero],
                ['texto' => 'Falso', 'es_correcta' => ! $verdadero],
            ];
        } else {
            $alternativas = [];
            foreach ($this->input('alternativas', []) as $i => $alt) {
                if ($alt['texto'] !== '') {
                    $alternativas[] = ['texto' => $alt['texto'], 'es_correcta' => (string) $i === (string) $this->input('correcta')];
                }
            }
        }

        return [
            'tipo'         => $tipo,
            'enunciado'    => (string) $this->input('enunciado'),
            'puntaje'      => (int) $this->input('puntaje'),
            'alternativas' => $alternativas,
        ];
    }
}
