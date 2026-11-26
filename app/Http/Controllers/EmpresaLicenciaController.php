<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\VerificaPertenenciaEmpresa;
use App\Models\CupoContrato;
use App\Models\Empresa;
use App\Models\Licencia;
use App\Services\Licencias\GestionLicencias;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Sección «Cupos y licencias» de la ficha de empresa: configurar el cupo (cohorte, vigencia,
 * suspensión), habilitar licencias a colaboradores con vínculo vigente y suspender, revocar o
 * reactivar. La lógica (bloqueo de fila, Systeme.io, historial y auditoría) está en
 * App\Services\Licencias\GestionLicencias.
 */
class EmpresaLicenciaController extends Controller
{
    use VerificaPertenenciaEmpresa;

    private const BOLSA = 'licencias';

    public function __construct(private GestionLicencias $gestion) {}

    public function configurar(Request $request, Empresa $empresa, CupoContrato $cupo): RedirectResponse
    {
        $this->asegurarDeEmpresa($empresa, $cupo);

        $datos = validator($request->all(), [
            'cohorte_id'     => ['nullable', 'integer', Rule::exists('cohorte', 'id')
                ->where('programa_id', $cupo->programa_id)
                ->where(fn ($q) => $q->whereNull('empresa_id')->orWhere('empresa_id', $empresa->id))],
            'vigencia_hasta' => ['nullable', 'date', 'after_or_equal:' . $cupo->vigencia_desde->toDateString()],
            'estado'         => ['required', Rule::in([CupoContrato::ESTADO_VIGENTE, CupoContrato::ESTADO_SUSPENDIDO])],
            'motivo_estado'  => ['nullable', 'required_if:estado,' . CupoContrato::ESTADO_SUSPENDIDO, 'string', 'max:1000'],
        ], [
            'cohorte_id.exists'            => 'La cohorte debe ser del mismo programa y de esta empresa (o abierta).',
            'vigencia_hasta.after_or_equal' => 'El término no puede ser anterior al inicio del cupo.',
            'motivo_estado.required_if'    => 'Indica por qué se suspende el cupo.',
        ])->validateWithBag(self::BOLSA . '_' . $cupo->id);

        return $this->ejecutar($empresa, function () use ($cupo, $datos, $request) {
            $inscritas = $this->gestion->configurarCupo($cupo, [
                'cohorte_id'     => $datos['cohorte_id'] ?? null,
                'vigencia_hasta' => $datos['vigencia_hasta'] ?? null,
                'estado'         => $datos['estado'],
                'motivo_estado'  => isset($datos['motivo_estado']) ? trim($datos['motivo_estado']) : null,
            ], $request->user());

            return 'Cupo actualizado.' . match (true) {
                $inscritas === 1 => ' 1 colaborador con licencia activa quedó inscrito en la cohorte.',
                $inscritas > 1   => " {$inscritas} colaboradores con licencia activa quedaron inscritos en la cohorte.",
                default          => '',
            };
        });
    }

    public function habilitar(Request $request, Empresa $empresa, CupoContrato $cupo): RedirectResponse
    {
        $this->asegurarDeEmpresa($empresa, $cupo);

        $datos = validator($request->all(), [
            'persona_ids'   => ['required', 'array', 'min:1'],
            'persona_ids.*' => ['integer', 'distinct'],
        ], [
            'persona_ids.required' => 'Elige al menos una persona.',
        ])->validateWithBag(self::BOLSA . '_' . $cupo->id);

        return $this->ejecutar($empresa, function () use ($cupo, $datos, $request) {
            $n = $this->gestion->habilitar($cupo, $datos['persona_ids'], $request->user())->count();

            return ($n === 1 ? 'Licencia habilitada.' : "{$n} licencias habilitadas.") . ' La matrícula en Systeme.io quedó en la cola.';
        });
    }

    public function suspender(Request $request, Empresa $empresa, Licencia $licencia): RedirectResponse
    {
        $motivo = $this->motivo($request, $empresa, $licencia);

        return $this->ejecutar($empresa, fn () => $this->gestion->suspender($licencia, $motivo, $request->user()),
            'Licencia suspendida. La baja de la matrícula en Systeme.io quedó en la cola.');
    }

    public function revocar(Request $request, Empresa $empresa, Licencia $licencia): RedirectResponse
    {
        $motivo = $this->motivo($request, $empresa, $licencia);

        return $this->ejecutar($empresa, fn () => $this->gestion->revocar($licencia, $motivo, $request->user()),
            'Licencia revocada de forma definitiva.');
    }

    public function reactivar(Request $request, Empresa $empresa, Licencia $licencia): RedirectResponse
    {
        $this->asegurarLicenciaDeEmpresa($empresa, $licencia);

        return $this->ejecutar($empresa, fn () => $this->gestion->reactivar($licencia, $request->user()),
            'Licencia reactivada. La matrícula en Systeme.io quedó en la cola.');
    }

    // ── Ayudantes ──

    private function motivo(Request $request, Empresa $empresa, Licencia $licencia): string
    {
        $this->asegurarLicenciaDeEmpresa($empresa, $licencia);

        return trim(validator($request->all(), ['motivo' => ['required', 'string', 'min:5', 'max:1000']], [
            'motivo.required' => 'Indica el motivo: queda en el historial de la licencia.',
            'motivo.min'      => 'Describe el motivo con un poco más de detalle.',
        ])->validateWithBag(self::BOLSA . '_' . $licencia->cupo_contrato_id)['motivo']);
    }

    /** Ejecuta la acción y vuelve a la sección; los errores de negocio se muestran en el cupo. */
    private function ejecutar(Empresa $empresa, callable $accion, ?string $mensaje = null): RedirectResponse
    {
        $volver = redirect()->to(route('empresas.show', $empresa) . '#cupos-empresa');

        try {
            $resultado = $accion();
        } catch (DomainException $e) {
            return $volver->withErrors(['licencias' => $e->getMessage()], self::BOLSA);
        }

        return $volver->with('status', is_string($resultado) ? $resultado : $mensaje);
    }
}
