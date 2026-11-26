<?php

namespace App\Http\Controllers;

use App\Models\CupoContrato;
use App\Models\Empresa;
use App\Models\Persona;
use App\Models\ReglaAutomatica;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Automatizacion\MotorReglas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Administración de reglas automáticas: crear, editar (sube la versión), activar o desactivar y
 * probar con una persona (simulación sin efectos). El formulario arma el JSON de condición y
 * acción a partir de campos, para no escribir JSON a mano.
 */
class ReglaAutomaticaController extends Controller
{
    public function __construct(private RegistroAuditoria $auditoria) {}

    public function index(): View
    {
        $reglas = ReglaAutomatica::query()->with('empresa')->withCount([
            'ejecuciones as ejecutadas' => fn ($q) => $q->where('resultado', 'ejecutada'),
            'ejecuciones as con_error'  => fn ($q) => $q->where('resultado', 'error'),
        ])->orderByDesc('activa')->orderBy('nombre')->get();

        return view('reglas.index', compact('reglas'));
    }

    public function create(): View
    {
        return $this->formulario(new ReglaAutomatica(['evento' => 'CONTACT_TAG_ADDED', 'condicion' => [], 'accion' => ['tipo' => 'habilitar_licencia']]));
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $this->validar($request);
        $regla = ReglaAutomatica::query()->create($datos + ['creada_por' => $request->user()->usuarioDominio()?->id, 'version' => 1]);
        $this->auditoria->registrar('creacion', 'regla_automatica', $regla->id, $regla->empresa_id);

        return redirect()->route('reglas.edit', $regla)->with('status', 'Regla creada' . ($regla->activa ? ' y activa.' : '. Actívala cuando la hayas probado.'));
    }

    public function edit(ReglaAutomatica $regla): View
    {
        return $this->formulario($regla);
    }

    public function update(Request $request, ReglaAutomatica $regla): RedirectResponse
    {
        $regla->fill($this->validar($request));
        // Un cambio en lo que hace la regla es una versión nueva (las trazas guardan la versión aplicada)
        if ($regla->isDirty(['evento', 'condicion', 'accion', 'empresa_id'])) {
            $regla->version++;
        }
        $regla->save();
        $this->auditoria->registrar('modificacion', 'regla_automatica', $regla->id, $regla->empresa_id);

        return redirect()->route('reglas.edit', $regla)->with('status', 'Regla guardada (versión ' . $regla->version . ').');
    }

    public function alternar(ReglaAutomatica $regla): RedirectResponse
    {
        $regla->update(['activa' => ! $regla->activa]);
        $this->auditoria->registrar('modificacion', 'regla_automatica.estado', $regla->id, $regla->empresa_id);

        return back()->with('status', $regla->activa ? "Regla «{$regla->nombre}» activada." : "Regla «{$regla->nombre}» desactivada.");
    }

    /** Simula la regla con una persona: muestra qué haría, sin ejecutar nada. */
    public function probar(Request $request, ReglaAutomatica $regla, MotorReglas $motor): RedirectResponse
    {
        $email = mb_strtolower(trim((string) $request->input('email')));
        $request->validateWithBag('prueba', ['email' => ['required', 'email']], ['email.required' => 'Indica el correo de la persona.', 'email.email' => 'Ingresa un correo válido.']);

        $personas = Persona::query()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->limit(2)->get();
        if ($personas->count() !== 1) {
            return back()->withErrors(['email' => $personas->isEmpty() ? 'No hay una persona con ese correo.' : 'Hay varias personas con ese correo.'], 'prueba')->withInput();
        }

        $ejecucion = $motor->probar($regla, $personas->first(), $request->user());
        $detalle = (array) $ejecucion->detalle;

        return back()->with('prueba', isset($detalle['haria'])
            ? ['ok' => true, 'texto' => 'Se ejecutaría: ' . $detalle['haria'] . '.']
            : ['ok' => false, 'texto' => 'Se omitiría: ' . ($detalle['omitiria'] ?? '')]);
    }

    // ── Ayudantes ──

    private function formulario(ReglaAutomatica $regla): View
    {
        $regla->loadMissing('empresa');

        return view('reglas.form', [
            'regla'       => $regla,
            'empresas'    => Empresa::query()->orderBy('razon_social')->get(['id', 'razon_social']),
            'cupos'       => CupoContrato::query()->with(['empresa:id,razon_social', 'programa:id,nombre'])->where('estado', '!=', CupoContrato::ESTADO_CERRADO)->orderByDesc('id')->get(),
            'ejecuciones' => $regla->exists ? $regla->ejecuciones()->with('persona')->limit(25)->get() : collect(),
        ]);
    }

    /** Valida los campos y arma condición y acción en JSON. */
    private function validar(Request $request): array
    {
        $tipo = (string) $request->input('accion_tipo');
        $datos = $request->validate([
            'nombre'           => ['required', 'string', 'max:255'],
            'evento'           => ['required', Rule::in(array_keys(ReglaAutomatica::EVENTOS))],
            'condicion_tipo'   => ['required', Rule::in(['tag_id', 'tag_nombre'])],
            'condicion_valor'  => ['required', 'string', 'max:255', $request->input('condicion_tipo') === 'tag_id' ? 'regex:/^[0-9]+$/' : 'min:1'],
            'empresa_id'       => ['nullable', 'integer', Rule::exists('empresa', 'id')],
            'accion_tipo'      => ['required', Rule::in(array_keys(ReglaAutomatica::ACCIONES))],
            'cupo_contrato_id' => [Rule::requiredIf(in_array($tipo, ['habilitar_licencia', 'suspender_licencia'], true)), 'nullable', 'integer', Rule::exists('cupo_contrato', 'id')],
            'motivo'           => ['nullable', 'string', 'max:500'],
            'course_id'        => [Rule::requiredIf($tipo === 'matricular'), 'nullable', 'regex:/^[0-9]+$/'],
            'tag_id'           => [Rule::requiredIf(in_array($tipo, ['asignar_etiqueta', 'quitar_etiqueta'], true)), 'nullable', 'regex:/^[0-9]+$/'],
            'interaccion'      => [Rule::requiredIf($tipo === 'registrar_interaccion'), 'nullable', 'string', 'max:255'],
            'campana'          => ['nullable', 'string', 'max:255'],
            'activa'           => ['nullable', 'boolean'],
        ], [
            'nombre.required'          => 'Ponle un nombre a la regla.',
            'condicion_valor.required' => 'Indica la etiqueta.',
            'condicion_valor.regex'    => 'El ID de etiqueta es un número (lo ves en Systeme.io › Contactos › Etiquetas).',
            'cupo_contrato_id.required' => 'Elige el cupo.',
            'course_id.required'       => 'Indica el ID del curso de Systeme.io.',
            'course_id.regex'          => 'El ID de curso es un número.',
            'tag_id.required'          => 'Indica el ID de la etiqueta.',
            'tag_id.regex'             => 'El ID de etiqueta es un número.',
            'interaccion.required'     => 'Indica el nombre del evento de marketing.',
        ]);

        $accion = array_filter(match ($tipo) {
            'habilitar_licencia'    => ['tipo' => $tipo, 'cupo_contrato_id' => (int) $datos['cupo_contrato_id']],
            'suspender_licencia'    => ['tipo' => $tipo, 'cupo_contrato_id' => (int) $datos['cupo_contrato_id'], 'motivo' => trim((string) ($datos['motivo'] ?? ''))],
            'matricular'            => ['tipo' => $tipo, 'course_id' => $datos['course_id']],
            'asignar_etiqueta', 'quitar_etiqueta' => ['tipo' => $tipo, 'tag_id' => $datos['tag_id']],
            'registrar_interaccion' => ['tipo' => $tipo, 'evento' => trim($datos['interaccion']), 'campana' => trim((string) ($datos['campana'] ?? ''))],
        }, fn ($v) => $v !== '' && $v !== null);

        return [
            'nombre'     => trim($datos['nombre']),
            'evento'     => $datos['evento'],
            'condicion'  => [$datos['condicion_tipo'] => trim($datos['condicion_valor'])],
            'accion'     => $accion,
            'empresa_id' => $datos['empresa_id'] ?? null,
            'activa'     => $request->boolean('activa'),
        ];
    }
}
