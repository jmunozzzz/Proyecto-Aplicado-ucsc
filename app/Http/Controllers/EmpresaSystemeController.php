<?php

namespace App\Http\Controllers;

use App\Models\Empresa;
use App\Models\OperacionSysteme;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Systeme\OperacionesSysteme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Vinculación de una empresa con Systeme.io mediante una etiqueta corporativa (la API pública no
 * tiene subcuentas). La búsqueda o creación de la etiqueta pasa por la cola operacion_systeme:
 * si ya existe una etiqueta con ese nombre, se reutiliza.
 */
class EmpresaSystemeController extends Controller
{
    public function vincular(Request $request, Empresa $empresa, OperacionesSysteme $operaciones, RegistroAuditoria $auditoria): RedirectResponse
    {
        $volver = redirect()->to(route('empresas.show', $empresa) . '#systeme-empresa');

        if ($empresa->vinculadaConSysteme()) {
            return $volver->with('status', 'La empresa ya está vinculada con Systeme.io.');
        }

        $request->merge(['etiqueta' => trim((string) $request->input('etiqueta', $empresa->etiquetaSystemeSugerida()))]);
        $datos = $request->validateWithBag('systeme', [
            'etiqueta' => ['required', 'string', 'max:100', 'regex:/^[\pL\pN][\pL\pN ._-]*$/u'],
        ], [
            'etiqueta.required' => 'Indica el nombre de la etiqueta.',
            'etiqueta.regex'    => 'Usa letras, números, espacios, puntos, guiones o guiones bajos.',
        ]);

        $operacion = $operaciones->encolar(
            'crear_etiqueta',
            ['nombre' => $datos['etiqueta'], 'vincular_empresa' => true],
            'empresa:' . $empresa->id . ':' . mb_strtolower($datos['etiqueta']),
            ['empresa_id' => $empresa->id, 'solicitada_por' => $request->user()?->usuarioDominio()?->id]
        );

        // Volver a pedirla tras un fallo la reintenta
        if ($operacion->estado === OperacionSysteme::ESTADO_FALLIDA) {
            $operaciones->reintentar($operacion);
        }

        $auditoria->registrar('modificacion', 'empresa.systeme', $empresa->id, $empresa->id);
        Log::info('Vinculación con Systeme.io solicitada', ['empresa_id' => $empresa->id, 'operacion_id' => $operacion->id]);

        $mensaje = match ($operacion->refresh()->estado) {
            OperacionSysteme::ESTADO_COMPLETADA => 'Empresa vinculada con la etiqueta «' . $datos['etiqueta'] . '» de Systeme.io.',
            OperacionSysteme::ESTADO_FALLIDA    => 'No se pudo vincular con Systeme.io. Revisa el detalle en la tarjeta.',
            default                             => 'Vinculación en cola: se completará cuando el proceso de la cola la envíe a Systeme.io.',
        };

        return $volver->with('status', $mensaje);
    }

    /** Dato manual: ID de la subcuenta de Systeme.io (no disponible por API). */
    public function subcuenta(Request $request, Empresa $empresa): RedirectResponse
    {
        $request->merge(['id_systeme_subcuenta' => trim((string) $request->input('id_systeme_subcuenta'))]);
        $datos = $request->validateWithBag('systeme', [
            'id_systeme_subcuenta' => ['nullable', 'string', 'max:255', Rule::unique('empresa', 'id_systeme_subcuenta')->ignore($empresa->id)],
        ], [
            'id_systeme_subcuenta.unique' => 'Otra empresa ya tiene registrada esa subcuenta.',
        ]);

        $empresa->update(['id_systeme_subcuenta' => filled($datos['id_systeme_subcuenta']) ? $datos['id_systeme_subcuenta'] : null]);

        return redirect()->to(route('empresas.show', $empresa) . '#systeme-empresa')->with('status', 'Subcuenta de Systeme.io guardada.');
    }
}
