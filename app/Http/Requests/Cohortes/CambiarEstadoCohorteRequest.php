<?php

namespace App\Http\Requests\Cohortes;

use App\Models\Cohorte;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cambio de estado de una cohorte. Las transiciones permitidas y la confirmación SENCE se
 * comprueban en GestionCohortes::cambiarEstado (con la fila bloqueada).
 */
class CambiarEstadoCohorteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('cambiarEstado', $this->route('cohorte'));
    }

    public function rules(): array
    {
        return [
            'estado'              => ['required', Rule::in(array_keys(Cohorte::ESTADOS))],
            'confirmar_sin_sence' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'estado.required' => 'Elige el nuevo estado.',
            'estado.in'       => 'Elige un estado válido.',
        ];
    }

    public function confirmaSinSence(): bool
    {
        return $this->boolean('confirmar_sin_sence');
    }
}
