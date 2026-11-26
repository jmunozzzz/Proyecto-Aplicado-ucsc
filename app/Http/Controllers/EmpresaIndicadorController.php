<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\VerificaPertenenciaEmpresa;
use App\Models\Cohorte;
use App\Models\Empresa;
use App\Models\KpiEmpresa;
use App\Support\NumeroDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Indicadores de impacto (tabla `kpi_empresa`): medición antes/después de la intervención,
 * beneficio y costo para calcular variación y retorno. Ninguna tabla los referencia: se pueden eliminar.
 */
class EmpresaIndicadorController extends Controller
{
    use VerificaPertenenciaEmpresa;

    public function create(Empresa $empresa): View
    {
        return view('empresas.indicadores.form', [
            'empresa'   => $empresa,
            'indicador' => new KpiEmpresa(['moneda' => 'CLP']),
            'cohortes'  => $this->cohortes(),
        ]);
    }

    public function store(Request $request, Empresa $empresa): RedirectResponse
    {
        $empresa->kpis()->create($this->validar($request));

        return redirect()->to(route('empresas.show', $empresa) . '#indicadores-empresa')->with('status', 'Indicador registrado.');
    }

    public function edit(Empresa $empresa, KpiEmpresa $indicador): View
    {
        $this->asegurarDeEmpresa($empresa, $indicador);

        return view('empresas.indicadores.form', [
            'empresa'   => $empresa,
            'indicador' => $indicador,
            'cohortes'  => $this->cohortes(),
        ]);
    }

    public function update(Request $request, Empresa $empresa, KpiEmpresa $indicador): RedirectResponse
    {
        $this->asegurarDeEmpresa($empresa, $indicador);

        $indicador->fill($this->validar($request))->save();

        return redirect()->to(route('empresas.show', $empresa) . '#indicadores-empresa')->with('status', 'Indicador actualizado.');
    }

    public function destroy(Empresa $empresa, KpiEmpresa $indicador): RedirectResponse
    {
        $this->asegurarDeEmpresa($empresa, $indicador);

        $nombre = $indicador->indicador;
        $indicador->delete();

        return redirect()->to(route('empresas.show', $empresa) . '#indicadores-empresa')->with('status', "Se eliminó el indicador «{$nombre}».");
    }

    private function validar(Request $request): array
    {
        $request->merge([
            'valor_antes'         => NumeroDecimal::normalizar($request->input('valor_antes')),
            'valor_despues'       => NumeroDecimal::normalizar($request->input('valor_despues')),
            'beneficio_monetario' => NumeroDecimal::normalizar($request->input('beneficio_monetario')),
            'costo_intervencion'  => NumeroDecimal::normalizar($request->input('costo_intervencion')),
            'moneda'              => strtoupper(trim((string) $request->input('moneda'))) ?: null,
        ]);

        $datos = validator($request->all(), [
            'indicador'           => ['required', 'string', 'max:255'],
            'unidad'              => ['required', 'string', 'max:255'],
            'cohorte_id'          => ['nullable', 'integer', Rule::exists('cohorte', 'id')],
            'valor_antes'         => ['required', 'numeric', 'between:-99999999999999,99999999999999'],
            'fecha_antes'         => ['required', 'date'],
            // Valor y fecha finales van juntos (CHECK de la tabla)
            'valor_despues'       => ['nullable', 'required_with:fecha_despues', 'numeric', 'between:-99999999999999,99999999999999'],
            'fecha_despues'       => ['nullable', 'required_with:valor_despues', 'date', 'after_or_equal:fecha_antes'],
            'beneficio_monetario' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999'],
            'costo_intervencion'  => ['nullable', 'numeric', 'gt:0', 'max:9999999999999999'],
            'moneda'              => ['nullable', 'required_with:beneficio_monetario,costo_intervencion', 'regex:/^[A-Z]{3}$/'],
            'metodologia'         => ['nullable', 'string', 'max:5000'],
        ], [
            'indicador.required'           => 'Indica el nombre del indicador.',
            'unidad.required'              => 'Indica la unidad de medida (%, puntos, días, CLP…).',
            'cohorte_id.exists'            => 'La cohorte elegida no existe.',
            'valor_antes.required'         => 'Indica el valor de la medición inicial.',
            'valor_antes.numeric'          => 'El valor inicial debe ser un número.',
            'fecha_antes.required'         => 'Indica la fecha de la medición inicial.',
            'valor_despues.required_with'  => 'Si hay fecha final, indica también el valor final.',
            'valor_despues.numeric'        => 'El valor final debe ser un número.',
            'fecha_despues.required_with'  => 'Si hay valor final, indica también su fecha.',
            'fecha_despues.after_or_equal' => 'La medición final no puede ser anterior a la inicial.',
            'beneficio_monetario.numeric'  => 'El beneficio debe ser un número.',
            'beneficio_monetario.min'      => 'El beneficio no puede ser negativo.',
            'costo_intervencion.numeric'   => 'El costo debe ser un número.',
            'costo_intervencion.gt'        => 'El costo debe ser mayor que cero.',
            'moneda.required_with'         => 'Indica la moneda del beneficio o del costo.',
            'moneda.regex'                 => 'Usa el código de moneda de 3 letras, por ejemplo CLP.',
        ])->validate();

        $hayMontos = filled($datos['beneficio_monetario'] ?? null) || filled($datos['costo_intervencion'] ?? null);

        return [
            'indicador'           => trim($datos['indicador']),
            'unidad'              => trim($datos['unidad']),
            'cohorte_id'          => $datos['cohorte_id'] ?? null,
            'valor_antes'         => $datos['valor_antes'],
            'fecha_antes'         => $datos['fecha_antes'],
            'valor_despues'       => $datos['valor_despues'] ?? null,
            'fecha_despues'       => $datos['fecha_despues'] ?? null,
            'beneficio_monetario' => $datos['beneficio_monetario'] ?? null,
            'costo_intervencion'  => $datos['costo_intervencion'] ?? null,
            'moneda'              => $hayMontos ? $datos['moneda'] : null,
            'metodologia'         => filled($datos['metodologia'] ?? null) ? trim($datos['metodologia']) : null,
        ];
    }

    private function cohortes()
    {
        return Cohorte::query()->with('programa:id,nombre')->orderByDesc('fecha_inicio')->get(['id', 'programa_id', 'nombre', 'fecha_inicio']);
    }
}
