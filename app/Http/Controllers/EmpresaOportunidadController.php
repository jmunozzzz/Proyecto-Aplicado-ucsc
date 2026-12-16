<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\VerificaPertenenciaEmpresa;
use App\Models\Contrato;
use App\Models\Empresa;
use App\Models\Programa;
use App\Services\Licencias\GestionLicencias;
use App\Support\NumeroDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Oportunidades comerciales (tabla `contrato`) de una empresa: propuesta → negociación → ganada / perdida.
 * No se eliminan (las referencia venta.contrato_id): se cierran como perdidas.
 */
class EmpresaOportunidadController extends Controller
{
    use VerificaPertenenciaEmpresa;

    public function __construct(private GestionLicencias $licencias) {}

    public function create(Empresa $empresa): View
    {
        return view('empresas.oportunidades.form', [
            'empresa'     => $empresa,
            'oportunidad' => new Contrato([
                'etapa'           => Contrato::ETAPA_PROPUESTA,
                'moneda'          => 'CLP',
                'participantes'   => null,
                'fecha_propuesta' => now()->local()->toDateString(), // día de hoy en Chile
            ]),
            'programas'   => $this->programas(),
        ]);
    }

    public function store(Request $request, Empresa $empresa): RedirectResponse
    {
        $datos = $this->validar($request);
        $datos['vendedor_id'] = $request->user()?->usuarioDominio()?->id;

        // Ganada: el cupo de licencias se crea en la misma transacción
        [$oportunidad, $cupo] = DB::transaction(function () use ($empresa, $datos, $request) {
            $oportunidad = $empresa->contratos()->create($datos);

            return [$oportunidad, $this->licencias->sincronizarConContrato($oportunidad, $request->user())];
        });

        Log::info('Oportunidad comercial creada', ['contrato_id' => $oportunidad->id, 'empresa_id' => $empresa->id]);

        return $this->conAvisoSence(
            redirect()->to(route('empresas.show', $empresa) . '#oportunidades-empresa')->with('status', trim('Oportunidad registrada. ' . $cupo)),
            $empresa, $oportunidad
        );
    }

    public function edit(Empresa $empresa, Contrato $oportunidad): View
    {
        $this->asegurarDeEmpresa($empresa, $oportunidad);

        return view('empresas.oportunidades.form', [
            'empresa'     => $empresa,
            'oportunidad' => $oportunidad,
            'programas'   => $this->programas(),
        ]);
    }

    public function update(Request $request, Empresa $empresa, Contrato $oportunidad): RedirectResponse
    {
        $this->asegurarDeEmpresa($empresa, $oportunidad);

        $datos = $this->validar($request);

        // Fase 3: no dejar licencias activas huérfanas ni por sobre el total contratado
        $errores = $this->licencias->erroresCambioContrato($oportunidad, $datos);

        // Pagos: con pagos aprobados no cambia la moneda (el saldo mezclaría monedas) ni deja de estar ganado
        if (\Illuminate\Support\Facades\Schema::hasTable('pago_manual')
            && ($datos['moneda'] !== $oportunidad->moneda || $datos['etapa'] !== Contrato::ETAPA_GANADA)
            && $oportunidad->etapa === Contrato::ETAPA_GANADA
            && app(\App\Services\Pagos\CobrosContrato::class)->saldo($oportunidad)['pagos'] > 0) {
            $errores[$datos['moneda'] !== $oportunidad->moneda ? 'moneda' : 'etapa'] = 'Este contrato tiene pagos registrados: anúlalos en Pagos antes de cambiar la moneda o la etapa.';
        }

        if ($errores !== []) {
            return back()->withErrors($errores)->withInput();
        }

        $cupo = DB::transaction(function () use ($oportunidad, $datos, $request) {
            $oportunidad->fill($datos)->save();

            return $this->licencias->sincronizarConContrato($oportunidad, $request->user());
        });

        Log::info('Oportunidad comercial actualizada', ['contrato_id' => $oportunidad->id, 'etapa' => $oportunidad->etapa]);

        return $this->conAvisoSence(
            redirect()->to(route('empresas.show', $empresa) . '#oportunidades-empresa')->with('status', trim('Oportunidad actualizada. ' . $cupo)),
            $empresa, $oportunidad
        );
    }

    private function validar(Request $request): array
    {
        $request->merge([
            'valor'  => NumeroDecimal::normalizar($request->input('valor')),
            'moneda' => strtoupper(trim((string) $request->input('moneda'))),
        ]);

        $datos = validator($request->all(), [
            'programa_id'     => ['required', 'integer', Rule::exists('programa', 'id')],
            'participantes'   => ['required', 'integer', 'min:1', 'max:100000'],
            'valor'           => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'moneda'          => ['required', 'regex:/^[A-Z]{3}$/'],
            'etapa'           => ['required', Rule::in(array_keys(Contrato::ETAPAS))],
            'motivo_perdida'  => ['nullable', 'required_if:etapa,' . Contrato::ETAPA_PERDIDA, 'string', 'max:255'],
            'fecha_propuesta' => ['required', 'date'],
            'fecha_cierre'    => ['nullable', 'required_if:etapa,' . Contrato::ETAPA_GANADA . ',' . Contrato::ETAPA_PERDIDA,
                                  'date', 'after_or_equal:fecha_propuesta'],
        ], [
            'programa_id.required'        => 'Elige el programa de la oportunidad.',
            'programa_id.exists'          => 'El programa elegido no existe.',
            'participantes.required'      => 'Indica la cantidad de participantes.',
            'participantes.min'           => 'Debe haber al menos un participante.',
            'valor.required'              => 'Indica el valor de la oportunidad.',
            'valor.numeric'               => 'Ingresa el valor como número, por ejemplo 1.500.000.',
            'valor.min'                   => 'El valor no puede ser negativo.',
            'moneda.regex'                => 'Usa el código de moneda de 3 letras, por ejemplo CLP o USD.',
            'etapa.in'                    => 'Selecciona una etapa válida.',
            'motivo_perdida.required_if'  => 'Indica el motivo por el que se perdió.',
            'fecha_propuesta.required'    => 'Indica la fecha de la propuesta.',
            'fecha_cierre.required_if'    => 'Indica la fecha de cierre.',
            'fecha_cierre.after_or_equal' => 'La fecha de cierre no puede ser anterior a la propuesta.',
        ])->validate();

        $abierta = in_array($datos['etapa'], Contrato::ETAPAS_ABIERTAS, true);

        return [
            'programa_id'     => (int) $datos['programa_id'],
            'participantes'   => (int) $datos['participantes'],
            'valor'           => $datos['valor'],
            'moneda'          => $datos['moneda'],
            'etapa'           => $datos['etapa'],
            // El motivo solo aplica a las perdidas y la fecha de cierre a las cerradas
            'motivo_perdida'  => $datos['etapa'] === Contrato::ETAPA_PERDIDA ? trim((string) $datos['motivo_perdida']) : null,
            'fecha_propuesta' => $datos['fecha_propuesta'],
            'fecha_cierre'    => $abierta ? null : $datos['fecha_cierre'],
        ];
    }

    private function programas()
    {
        return Programa::query()->orderByDesc('activo')->orderBy('nombre')->get(['id', 'nombre', 'activo', 'codigo_sence']);
    }

    /** Empresa con franquicia SENCE y programa sin código SENCE: se avisa (no se impide guardar). */
    private function conAvisoSence(RedirectResponse $respuesta, Empresa $empresa, Contrato $oportunidad): RedirectResponse
    {
        $programa = $oportunidad->programa()->first(['id', 'nombre', 'codigo_sence']);

        if ($empresa->usa_franquicia_sence && $oportunidad->etapa !== Contrato::ETAPA_PERDIDA && $programa && blank($programa->codigo_sence)) {
            $respuesta->with('aviso', "«{$empresa->nombreVisible()}» usa la franquicia SENCE, pero el programa «{$programa->nombre}» no tiene código SENCE. Regístralo antes de inscribir participantes con franquicia.");
        }

        return $respuesta;
    }
}
