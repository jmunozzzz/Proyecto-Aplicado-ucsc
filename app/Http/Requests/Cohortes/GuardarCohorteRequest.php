<?php

namespace App\Http\Requests\Cohortes;

use App\Models\Cohorte;
use App\Services\Cohortes\GestionCohortes;
use App\Support\NumeroDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Alta y edición de una cohorte. El estado no se recibe aquí: una cohorte nueva siempre es
 * «planificada» y luego cambia con CambiarEstadoCohorteRequest.
 *
 * En la edición, si la cohorte ya tiene inscripciones o cupos de contrato, el formulario
 * muestra la empresa y el programa deshabilitados (no se envían): se completan con los valores
 * actuales y cualquier intento de cambiarlos se rechaza (GestionCohortes::erroresActualizacion).
 */
class GuardarCohorteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $cohorte = $this->cohorte();

        return $cohorte !== null
            ? $this->user()->can('update', $cohorte)
            : $this->user()->can('create', Cohorte::class);
    }

    protected function prepareForValidation(): void
    {
        $texto = fn (string $campo) => is_string($this->input($campo)) ? trim(preg_replace('/\s+/u', ' ', $this->input($campo))) : $this->input($campo);

        $datos = [];
        foreach (['nombre', 'codigo', 'sede_o_enlace', 'codigo_sence', 'folio_accion_sence', 'criterio_asistencia'] as $campo) {
            $datos[$campo] = $texto($campo);
        }
        if (is_string($datos['codigo'] ?? null)) {
            $datos['codigo'] = mb_strtoupper($datos['codigo']);
        }
        $datos['cupos'] = is_string($this->input('cupos')) ? str_replace(['.', ' '], '', trim($this->input('cupos'))) : $this->input('cupos');
        $datos['asistencia_minima_pct'] = NumeroDecimal::normalizar($this->input('asistencia_minima_pct'));

        // Campos bloqueados: el formulario no los envía (están deshabilitados)
        $cohorte = $this->cohorte();
        if ($cohorte !== null) {
            if (! $this->has('programa_id')) {
                $datos['programa_id'] = $cohorte->programa_id;
            }
            if (! $this->has('empresa_id')) {
                $datos['empresa_id'] = $cohorte->empresa_id;
            }
        }

        $this->merge($datos);
    }

    public function rules(): array
    {
        return [
            'programa_id'           => ['required', 'integer', Rule::exists('programa', 'id')],
            'empresa_id'            => ['nullable', 'integer', Rule::exists('empresa', 'id')],
            'nombre'                => ['required', 'string', 'max:255'],
            'codigo'                => ['nullable', 'string', 'max:50', 'regex:/^[A-Z0-9][A-Z0-9._\/-]*$/',
                                        Rule::unique('cohorte', 'codigo')->ignore($this->cohorte()?->id)],
            'fecha_inicio'          => ['required', 'date'],
            'fecha_fin'             => ['required', 'date', 'after_or_equal:fecha_inicio'],
            'modalidad'             => ['required', Rule::in(array_keys(Cohorte::MODALIDADES))],
            'sede_o_enlace'         => ['nullable', 'string', 'max:2048'],
            'cupos'                 => ['required', 'integer', 'min:1', 'max:100000'],
            'contenidos_a_medida'   => ['nullable', 'boolean'],
            'codigo_sence'          => ['nullable', 'string', 'max:255'],
            'folio_accion_sence'    => ['nullable', 'string', 'max:255'],
            'asistencia_minima_pct' => ['nullable', 'numeric', 'between:0,100'],
            'criterio_asistencia'   => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'programa_id.required'          => 'Elige el programa de la cohorte.',
            'programa_id.exists'            => 'El programa elegido no existe.',
            'empresa_id.exists'             => 'La empresa elegida no existe.',
            'nombre.required'               => 'El nombre es obligatorio.',
            'codigo.regex'                  => 'Usa letras, números, guiones, puntos o barras (p. ej. EC-2027-01).',
            'codigo.unique'                 => 'Ya existe otra cohorte con este código.',
            'fecha_inicio.required'         => 'Indica la fecha de inicio.',
            'fecha_fin.required'            => 'Indica la fecha de término.',
            'fecha_fin.after_or_equal'      => 'El término no puede ser anterior al inicio.',
            'modalidad.required'            => 'Elige la modalidad.',
            'modalidad.in'                  => 'Elige una modalidad válida.',
            'cupos.required'                => 'Indica los cupos totales.',
            'cupos.integer'                 => 'Los cupos deben ser un número entero.',
            'cupos.min'                     => 'La cohorte debe tener al menos 1 cupo.',
            'asistencia_minima_pct.between' => 'La asistencia mínima va de 0 a 100 %.',
        ];
    }

    /** Bloqueos por inscripciones / cupos de contrato y cupos mínimos (solo en la edición). */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $cohorte = $this->cohorte();
                if ($cohorte === null || $validator->errors()->hasAny(['programa_id', 'empresa_id', 'cupos'])) {
                    return;
                }

                $errores = app(GestionCohortes::class)->erroresActualizacion($cohorte, [
                    'programa_id' => $this->input('programa_id'),
                    'empresa_id'  => $this->input('empresa_id'),
                    'cupos'       => $this->input('cupos'),
                ]);
                foreach ($errores as $campo => $mensaje) {
                    $validator->errors()->add($campo, $mensaje);
                }
            },
        ];
    }

    /** Atributos listos para guardar. */
    public function datos(): array
    {
        $v = $this->validated();
        $nulo = fn (string $campo) => filled($v[$campo] ?? null) ? $v[$campo] : null;

        return [
            'programa_id'           => (int) $v['programa_id'],
            'empresa_id'            => filled($v['empresa_id'] ?? null) ? (int) $v['empresa_id'] : null,
            'nombre'                => $v['nombre'],
            'codigo'                => $nulo('codigo'),
            'fecha_inicio'          => $v['fecha_inicio'],
            'fecha_fin'             => $v['fecha_fin'],
            'modalidad'             => $v['modalidad'],
            'sede_o_enlace'         => $nulo('sede_o_enlace'),
            'cupos'                 => (int) $v['cupos'],
            'contenidos_a_medida'   => (bool) ($v['contenidos_a_medida'] ?? false),
            'codigo_sence'          => $nulo('codigo_sence'),
            'folio_accion_sence'    => $nulo('folio_accion_sence'),
            'asistencia_minima_pct' => $nulo('asistencia_minima_pct'),
            'criterio_asistencia'   => $nulo('criterio_asistencia'),
        ];
    }

    private function cohorte(): ?Cohorte
    {
        $cohorte = $this->route('cohorte');

        return $cohorte instanceof Cohorte ? $cohorte : null;
    }
}
