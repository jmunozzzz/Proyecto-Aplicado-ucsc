<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\VerificaPertenenciaEmpresa;
use App\Models\Empresa;
use App\Models\HistorialLaboral;
use App\Models\Persona;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\View\View;

/**
 * Vincula personas a la empresa mediante su historial laboral (cargo, área, nivel y fechas).
 * Los vínculos no se eliminan (los referencian las inscripciones): se cierran con fecha de término.
 */
class EmpresaPersonaController extends Controller
{
    use VerificaPertenenciaEmpresa;

    /** Paso 1: buscar a la persona. Paso 2 (con ?persona=ID): datos del cargo. */
    public function create(Request $request, Empresa $empresa): View
    {
        $persona = null;
        $resultados = collect();
        $busqueda = trim((string) $request->input('q'));

        if ($request->filled('persona')) {
            $persona = Persona::query()->findOrFail((int) $request->input('persona'));
        } elseif (mb_strlen($busqueda) >= 2) {
            // Cada palabra debe aparecer en nombres, apellidos, correo o documento ("Valentina Rojas" encuentra a la persona)
            $consulta = Persona::query();
            foreach (array_slice(preg_split('/\s+/', $busqueda), 0, 5) as $palabra) {
                $consulta->where(function ($q) use ($palabra) {
                    $q->where('nombres', 'like', "%{$palabra}%")
                      ->orWhere('apellidos', 'like', "%{$palabra}%")
                      ->orWhere('email', 'like', "%{$palabra}%")
                      ->orWhere('numero_documento', 'like', "%{$palabra}%");
                });
            }
            $resultados = $consulta
                ->orderBy('apellidos')->orderBy('nombres')
                ->limit(20)
                ->get(['id', 'nombres', 'apellidos', 'email', 'numero_documento']);
        }

        $vigentes = HistorialLaboral::query()->where('empresa_id', $empresa->id)->whereNull('fecha_fin')->pluck('persona_id')->all();

        return view('empresas.personas.form', [
            'empresa'    => $empresa,
            'vinculo'    => new HistorialLaboral(['personas_a_cargo' => 0]),
            'persona'    => $persona,
            'busqueda'   => $busqueda,
            'resultados' => $resultados,
            'vigentes'   => $vigentes,
        ]);
    }

    public function store(Request $request, Empresa $empresa): RedirectResponse
    {
        $datos = $this->validar($request, $empresa);
        $empresa->historialLaboral()->create($datos);

        return redirect()->to(route('empresas.show', $empresa) . '#personas-empresa')->with('status', 'Persona vinculada a la empresa.');
    }

    public function edit(Empresa $empresa, HistorialLaboral $vinculo): View
    {
        $this->asegurarDeEmpresa($empresa, $vinculo);
        $vinculo->load('persona');

        return view('empresas.personas.form', [
            'empresa'    => $empresa,
            'vinculo'    => $vinculo,
            'persona'    => $vinculo->persona,
            'busqueda'   => '',
            'resultados' => collect(),
            'vigentes'   => [],
        ]);
    }

    public function update(Request $request, Empresa $empresa, HistorialLaboral $vinculo): RedirectResponse
    {
        $this->asegurarDeEmpresa($empresa, $vinculo);
        $request->merge(['persona_id' => $vinculo->persona_id]);

        $vinculo->fill($this->validar($request, $empresa, $vinculo))->save();

        return redirect()->to(route('empresas.show', $empresa) . '#personas-empresa')->with('status', 'Vínculo laboral actualizado.');
    }

    private function validar(Request $request, Empresa $empresa, ?HistorialLaboral $vinculo = null): array
    {
        $validador = validator($request->all(), [
            'persona_id'       => ['required', 'integer', Rule::exists('persona', 'id')],
            'cargo'            => ['required', 'string', 'max:255'],
            'area'             => ['required', 'string', 'max:255'],
            'nivel_jerarquico' => ['required', Rule::in(array_keys(HistorialLaboral::NIVELES))],
            'personas_a_cargo' => ['required', 'integer', 'min:0', 'max:100000'],
            'centro_costo'     => ['nullable', 'string', 'max:255'],
            'fecha_inicio'     => ['required', 'date'],
            'fecha_fin'        => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
        ], [
            'persona_id.required'       => 'Elige a la persona.',
            'persona_id.exists'         => 'La persona elegida no existe.',
            'cargo.required'            => 'El cargo es obligatorio.',
            'area.required'             => 'El área es obligatoria.',
            'nivel_jerarquico.required' => 'Selecciona el nivel jerárquico.',
            'nivel_jerarquico.in'       => 'Selecciona un nivel jerárquico válido.',
            'personas_a_cargo.required' => 'Indica cuántas personas tiene a cargo (0 si no tiene).',
            'personas_a_cargo.min'      => 'No puede ser un número negativo.',
            'fecha_inicio.required'     => 'Indica desde cuándo trabaja en la empresa.',
            'fecha_fin.after_or_equal'  => 'La fecha de término no puede ser anterior al inicio.',
        ]);

        // Un solo vínculo vigente por persona y empresa
        $validador->after(function (Validator $v) use ($request, $empresa, $vinculo) {
            if ($v->errors()->isNotEmpty() || $request->filled('fecha_fin')) {
                return;
            }
            $otroVigente = HistorialLaboral::query()
                ->where('empresa_id', $empresa->id)
                ->where('persona_id', (int) $request->input('persona_id'))
                ->whereNull('fecha_fin')
                ->when($vinculo, fn ($q) => $q->whereKeyNot($vinculo->id))
                ->exists();
            if ($otroVigente) {
                $v->errors()->add('fecha_fin', 'Esta persona ya tiene un vínculo vigente con la empresa. Edítalo o indica una fecha de término.');
            }
        });

        $datos = $validador->validate();

        return [
            'persona_id'       => (int) $datos['persona_id'],
            'cargo'            => trim($datos['cargo']),
            'area'             => trim($datos['area']),
            'nivel_jerarquico' => $datos['nivel_jerarquico'],
            'personas_a_cargo' => (int) $datos['personas_a_cargo'],
            'centro_costo'     => filled($datos['centro_costo'] ?? null) ? trim($datos['centro_costo']) : null,
            'fecha_inicio'     => $datos['fecha_inicio'],
            'fecha_fin'        => $datos['fecha_fin'] ?? null,
        ];
    }
}
