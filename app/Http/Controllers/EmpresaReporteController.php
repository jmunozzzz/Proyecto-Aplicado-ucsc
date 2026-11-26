<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\VerificaPertenenciaEmpresa;
use App\Models\ContactoEmpresa;
use App\Models\Empresa;
use App\Models\ReporteProgramado;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\View\View;

/**
 * Reportes programados de una empresa y sus destinatarios (contactos activos de la misma empresa).
 * El envío automático llega en la fase 6; aquí se configuran contenido, frecuencia y destinatarios.
 */
class EmpresaReporteController extends Controller
{
    use VerificaPertenenciaEmpresa;

    public function create(Empresa $empresa): View
    {
        return $this->formulario($empresa, new ReporteProgramado([
            'tipo'         => 'avance_formacion',
            'frecuencia'   => 'mensual',
            'zona_horaria' => 'America/Santiago',
            'activo'       => false,
        ]));
    }

    public function store(Request $request, Empresa $empresa): RedirectResponse
    {
        [$datos, $destinatarios] = $this->validar($request, $empresa);

        $reporte = DB::transaction(function () use ($empresa, $datos, $destinatarios) {
            $reporte = $empresa->reportesProgramados()->create($datos);
            $this->guardarDestinatarios($reporte, $empresa, $destinatarios);

            return $reporte;
        });

        Log::info('Reporte programado creado', ['reporte_id' => $reporte->id, 'empresa_id' => $empresa->id]);

        return redirect()->to(route('empresas.show', $empresa) . '#reportes-empresa')->with('status', 'Reporte programado registrado.');
    }

    public function edit(Empresa $empresa, ReporteProgramado $reporte): View
    {
        $this->asegurarDeEmpresa($empresa, $reporte);

        return $this->formulario($empresa, $reporte->load('destinatarios'));
    }

    public function update(Request $request, Empresa $empresa, ReporteProgramado $reporte): RedirectResponse
    {
        $this->asegurarDeEmpresa($empresa, $reporte);
        [$datos, $destinatarios] = $this->validar($request, $empresa);

        DB::transaction(function () use ($reporte, $empresa, $datos, $destinatarios) {
            $reporte->fill($datos)->save();
            $this->guardarDestinatarios($reporte, $empresa, $destinatarios);
        });

        return redirect()->to(route('empresas.show', $empresa) . '#reportes-empresa')->with('status', 'Reporte programado actualizado.');
    }

    public function destroy(Empresa $empresa, ReporteProgramado $reporte): RedirectResponse
    {
        $this->asegurarDeEmpresa($empresa, $reporte);
        $nombre = $reporte->nombre;

        DB::transaction(function () use ($reporte) {
            DB::table('reporte_destinatario')->where('reporte_id', $reporte->id)->delete();
            $reporte->delete();
        });

        return redirect()->to(route('empresas.show', $empresa) . '#reportes-empresa')->with('status', "Se eliminó el reporte «{$nombre}».");
    }

    private function formulario(Empresa $empresa, ReporteProgramado $reporte): View
    {
        $contactos = $empresa->contactos()->orderByDesc('activo')->orderBy('nombre')->get();

        return view('empresas.reportes.form', [
            'empresa'        => $empresa,
            'reporte'        => $reporte,
            'contactos'      => $contactos,
            'rolesContactos' => ContactoEmpresa::rolesDe($contactos->pluck('id')),
            'seleccionados'  => $reporte->exists ? $reporte->destinatarios->pluck('id')->all() : [],
        ]);
    }

    /** @return array{0: array<string, mixed>, 1: list<int>} */
    private function validar(Request $request, Empresa $empresa): array
    {
        $activos = $empresa->contactos()->where('activo', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $todos = $empresa->contactos()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $seleccionados = array_values(array_unique(array_map('intval', (array) $request->input('destinatarios', []))));

        $validador = validator($request->all(), [
            'nombre'            => ['required', 'string', 'max:255'],
            'tipo'              => ['required', Rule::in(array_keys(ReporteProgramado::TIPOS))],
            'frecuencia'        => ['required', Rule::in(array_keys(ReporteProgramado::FRECUENCIAS))],
            'zona_horaria'      => ['required', 'timezone:all'],
            'proxima_ejecucion' => ['nullable', 'date'],
            'activo'            => ['nullable', 'boolean'],
            'destinatarios'     => ['nullable', 'array'],
            'destinatarios.*'   => ['integer', Rule::in($todos)],
        ], [
            'nombre.required'        => 'Ponle un nombre al reporte.',
            'tipo.in'                => 'Selecciona el contenido del reporte.',
            'frecuencia.in'          => 'Selecciona una frecuencia válida.',
            'zona_horaria.timezone'  => 'Selecciona una zona horaria válida.',
            'proxima_ejecucion.date' => 'Ingresa una fecha y hora válidas.',
            'destinatarios.*.in'     => 'Los destinatarios deben ser contactos de esta empresa.',
        ]);

        $validador->after(function (Validator $v) use ($request, $seleccionados, $activos) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            if (array_diff($seleccionados, $activos) !== []) {
                $v->errors()->add('destinatarios', 'Solo se pueden elegir contactos activos.');
            }
            if ($request->boolean('activo') && $seleccionados === []) {
                $v->errors()->add('destinatarios', 'Elige al menos un destinatario para activar el reporte.');
            }
            if ($request->boolean('activo') && ! $request->filled('proxima_ejecucion')) {
                $v->errors()->add('proxima_ejecucion', 'Indica cuándo se enviará el primer reporte.');
            }
        });

        $datos = $validador->validate();
        $zona = $datos['zona_horaria'];

        return [[
            'nombre'            => trim($datos['nombre']),
            'tipo'              => $datos['tipo'],
            'frecuencia'        => $datos['frecuencia'],
            'zona_horaria'      => $zona,
            // Se escribe en la hora local elegida y se guarda en la zona de la aplicación
            'proxima_ejecucion' => filled($datos['proxima_ejecucion'] ?? null)
                ? Carbon::parse($datos['proxima_ejecucion'], $zona)->setTimezone(config('app.timezone'))
                : null,
            'activo'            => $request->boolean('activo'),
        ], $seleccionados];
    }

    /** @param  list<int>  $ids */
    private function guardarDestinatarios(ReporteProgramado $reporte, Empresa $empresa, array $ids): void
    {
        $reporte->destinatarios()->sync(collect($ids)->mapWithKeys(fn ($id) => [$id => ['empresa_id' => $empresa->id]])->all());
    }
}
