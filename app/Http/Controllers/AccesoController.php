<?php

namespace App\Http\Controllers;

use App\Models\Cohorte;
use App\Models\Empresa;
use App\Models\InscripcionSysteme;
use App\Models\OperacionSysteme;
use App\Models\Persona;
use App\Models\Programa;
use App\Services\Accesos\ConsultaAccesos;
use App\Services\Accesos\GestionAccesosDirectos;
use App\Services\Accesos\HistorialAccesos;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Systeme\OperacionesSysteme;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gestión de accesos: quién tiene acceso a qué curso y por qué vía, qué requiere atención (fase 1)
 * y dar o quitar a mano el acceso directo de una persona, con su historial (fase 2). Todo cambio en
 * Systeme.io pasa por la cola de operaciones.
 */
class AccesoController extends Controller
{
    private const FILTROS_HISTORIAL = ['q', 'persona', 'programa', 'empresa', 'origen', 'sentido', 'responsable', 'desde', 'hasta'];

    public function index(Request $request, ConsultaAccesos $accesos): View
    {
        if (! $accesos->disponible()) {
            return view('accesos.index', [
                'migracionPendiente' => true,
                'filas'    => new LengthAwarePaginator([], 0, 20, 1, ['path' => $request->url()]),
                'totales'  => ['total' => 0, 'problemas' => 0] + array_fill_keys(array_keys(ConsultaAccesos::ESTADOS), 0),
                'programas' => collect(), 'empresas' => collect(), 'cohortes' => collect(),
            ]);
        }

        $filtros = $request->only(['q', 'programa', 'cohorte', 'empresa', 'origen', 'estado', 'sort', 'dir']);

        return view('accesos.index', [
            'migracionPendiente' => false,
            'filas'     => $accesos->listar($filtros),
            'totales'   => $accesos->totales(),
            'programas' => Programa::query()->orderBy('nombre')->get(['id', 'nombre']),
            'empresas'  => Empresa::query()->whereIn('id', fn ($q) => $q->select('empresa_id')->from('cupo_contrato'))
                ->orderBy('razon_social')->get(['id', 'razon_social']),
            'cohortes'  => Cohorte::query()->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function problemas(ConsultaAccesos $accesos, GestionAccesosDirectos $directos): View
    {
        abort_unless($accesos->disponible(), 503, 'Faltan migraciones del módulo de accesos.');

        $operaciones = $accesos->operacionesConProblemas();

        return view('accesos.problemas', [
            'totales'        => $accesos->totales(),
            'operaciones'    => $operaciones,
            'cancelables'    => $operaciones->filter(fn ($op) => $directos->puedeCancelar($op))->pluck('id')->all(),
            'inconsistentes' => $accesos->inconsistentes(),
            'sinVincular'    => $accesos->activosSinVincular(),
        ]);
    }

    /** Historial unificado: cada vez que alguien obtuvo o perdió acceso a un curso, por cualquier vía (fase 3). */
    public function historial(Request $request, ConsultaAccesos $accesos, HistorialAccesos $historial): View
    {
        abort_unless($accesos->disponible() && $historial->disponible(), 503, 'Faltan migraciones del módulo de accesos.');

        $filtros = $request->only(self::FILTROS_HISTORIAL);

        return view('accesos.historial', [
            'totales'       => $accesos->totales(),
            'movimientos'   => $historial->listar($filtros),
            'filtros'       => $filtros,
            'hayFiltros'    => collect($filtros)->filter(fn ($v) => filled($v))->isNotEmpty(),
            'personaFiltro' => ctype_digit((string) ($filtros['persona'] ?? '')) ? Persona::query()->find((int) $filtros['persona'], ['id', 'nombres', 'apellidos', 'email']) : null,
            'programas'     => Programa::query()->orderBy('nombre')->get(['id', 'nombre']),
            'empresas'      => Empresa::query()->whereIn('id', fn ($q) => $q->select('empresa_id')->from('cupo_contrato'))
                ->orderBy('razon_social')->get(['id', 'razon_social']),
            'responsables'  => $historial->responsables(),
            'sinSync'       => ! Schema::hasTable('acceso_evento_sync'),
        ]);
    }

    /**
     * Exporta el historial con los mismos filtros, en CSV para Excel (UTF-8 con BOM y separador «;»).
     * Contiene nombre y correo de personas: queda en la auditoría como «exportacion».
     */
    public function exportarHistorial(Request $request, ConsultaAccesos $accesos, HistorialAccesos $historial, RegistroAuditoria $auditoria): StreamedResponse
    {
        abort_unless($accesos->disponible() && $historial->disponible(), 503, 'Faltan migraciones del módulo de accesos.');

        $filtros = $request->only(self::FILTROS_HISTORIAL);
        $total = $historial->contar($filtros);

        $auditoria->registrar('exportacion', 'acceso.historial', 'filas:' . $total);
        Log::info('Historial de accesos exportado', ['filas' => $total, 'user_id' => $request->user()?->id]);

        return response()->streamDownload(function () use ($historial, $filtros) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, ['Fecha', 'Fecha aproximada', 'Persona', 'Correo', 'Curso', 'Empresa', 'Resultado', 'Acción', 'Origen', 'Motivo', 'Responsable', 'Estado en Systeme.io'], ';');

            $historial->recorrer($filtros, function (object $m) use ($salida) {
                fputcsv($salida, array_map(fn ($v) => self::celdaSegura($v), [
                    $m->ocurrido_en?->format('d-m-Y H:i') ?? '',
                    $m->fecha_aproximada ? 'Sí' : 'No',
                    $m->persona?->nombre_completo ?? '',
                    $m->persona?->email ?? '',
                    $m->programa?->nombre ?? '',
                    $m->empresa?->razon_social ?? '',
                    $m->sentido_label,
                    $m->accion_label,
                    $m->via ? $m->origen . ' (' . $m->via . ')' : $m->origen,
                    $m->motivo ?? '',
                    $m->responsable,
                    $m->operacion?->estadoLabel() ?? '',
                ]), ';');
            });

            fclose($salida);
        }, 'historial-accesos-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Evita que Excel interprete como fórmula un texto que empieza con =, +, - o @. */
    private static function celdaSegura(mixed $valor): string
    {
        $texto = (string) $valor;

        return $texto !== '' && in_array($texto[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $texto : $texto;
    }

    // ── Dar acceso ──

    public function otorgarForm(Request $request): View
    {
        $texto = trim((string) $request->input('q', ''));
        $personas = collect();
        if (mb_strlen($texto) >= 2) {
            $personas = Persona::query()
                ->whereNull('anonimizada_en')
                ->where(fn ($q) => $q->where('nombres', 'like', "%{$texto}%")
                    ->orWhere('apellidos', 'like', "%{$texto}%")
                    ->orWhere('email', 'like', "%{$texto}%"))
                ->orderBy('apellidos')->orderBy('nombres')
                ->limit(20)
                ->get(['id', 'nombres', 'apellidos', 'email', 'id_systeme_contacto', 'bloqueada_en']);
        }

        $elegida = null;
        $idElegida = (string) $request->input('persona', old('persona_id', ''));
        if (ctype_digit($idElegida)) {
            $elegida = Persona::query()->whereNull('anonimizada_en')
                ->find((int) $idElegida, ['id', 'nombres', 'apellidos', 'email', 'id_systeme_contacto', 'bloqueada_en']);
        }

        return view('accesos.otorgar', [
            'texto'     => $texto,
            'personas'  => $personas,
            'elegida'   => $elegida,
            'programas' => Programa::query()->whereNotNull('id_systeme_curso')->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function otorgar(Request $request, GestionAccesosDirectos $directos): RedirectResponse
    {
        $datos = $request->validate([
            'persona_id'  => ['required', 'integer', 'exists:persona,id'],
            'programa_id' => ['required', 'integer', 'exists:programa,id'],
            'motivo'      => ['required', 'string', 'max:1000'],
            'confirmar'   => ['accepted'],
        ], [
            'persona_id.required'  => 'Elige a la persona.',
            'programa_id.required' => 'Elige el curso.',
            'motivo.required'      => 'Indica el motivo.',
            'confirmar.accepted'   => 'Confirma que entiendes que se matriculará en la cuenta real de Systeme.io.',
        ]);

        $persona = Persona::query()->findOrFail($datos['persona_id']);
        $programa = Programa::query()->findOrFail($datos['programa_id']);

        try {
            $directos->otorgar($persona, $programa, $datos['motivo'], $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['otorgar' => $e->getMessage()]);
        }

        return redirect()->route('accesos.index', ['q' => $persona->email])
            ->with('status', "Acceso en cola: {$persona->nombre_completo} quedará con acceso a «{$programa->nombre}» cuando Systeme.io confirme la matrícula.");
    }

    // ── Quitar acceso ──

    public function retirarForm(InscripcionSysteme $inscripcion, GestionAccesosDirectos $directos): View
    {
        $inscripcion->load(['persona:id,nombres,apellidos,email', 'programa']);

        return view('accesos.retirar', [
            'inscripcion' => $inscripcion,
            'bloqueo'     => $directos->motivoNoRetirable($inscripcion),
            'etiquetas'   => $inscripcion->programa?->etiquetasAcceso() ?? [],
        ]);
    }

    public function retirar(Request $request, InscripcionSysteme $inscripcion, GestionAccesosDirectos $directos): RedirectResponse
    {
        $datos = $request->validate([
            'motivo'      => ['required', 'string', 'max:1000'],
            'etiquetas'   => ['nullable', 'array'],
            'etiquetas.*' => ['string', 'max:100'],
            'confirmar'   => ['accepted'],
        ], [
            'motivo.required'    => 'Indica el motivo.',
            'confirmar.accepted' => 'Confirma que entiendes que se dará de baja la matrícula en la cuenta real de Systeme.io.',
        ]);

        try {
            $movimiento = $directos->retirar($inscripcion, $datos['motivo'], $datos['etiquetas'] ?? [], $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['retirar' => $e->getMessage()]);
        }

        $etiquetas = count($movimiento->etiquetas ?? []);
        $detalle = $etiquetas === 0 ? '' : ($etiquetas === 1 ? ' y se quitará 1 etiqueta' : " y se quitarán {$etiquetas} etiquetas");

        return redirect()->route('accesos.index', ['q' => $inscripcion->persona?->email])
            ->with('status', "Baja en cola: se dará de baja la matrícula en Systeme.io{$detalle}.");
    }

    // ── Operaciones ──

    /** Vuelve a encolar una operación de acceso fallida (la misma que ya se había decidido enviar). */
    public function reintentar(
        OperacionSysteme $operacion,
        ConsultaAccesos $accesos,
        OperacionesSysteme $operaciones,
        RegistroAuditoria $auditoria,
    ): RedirectResponse {
        abort_unless($accesos->esOperacionDeAcceso($operacion), 404);

        $volver = redirect()->route('accesos.problemas');

        if ($operacion->estado !== OperacionSysteme::ESTADO_FALLIDA) {
            return $volver->withErrors(['operacion' => 'Solo se pueden reintentar operaciones fallidas.']);
        }

        $operaciones->reintentar($operacion);

        $auditoria->registrar('modificacion', 'operacion_systeme.reintento', $operacion->id, $operacion->empresa_id);
        Log::info('Operación de acceso reintentada', ['operacion_id' => $operacion->id, 'tipo' => $operacion->tipo]);

        $mensaje = match ($operacion->refresh()->estado) {
            OperacionSysteme::ESTADO_COMPLETADA => 'La operación se completó en Systeme.io.',
            OperacionSysteme::ESTADO_FALLIDA    => 'La operación volvió a fallar. Revisa el detalle del error.',
            default                             => 'Operación reenviada a la cola: se completará cuando el proceso de la cola la envíe a Systeme.io.',
        };

        return $volver->with('status', $mensaje);
    }

    /** Cancela una operación de este módulo que aún no llega a Systeme.io. */
    public function cancelar(Request $request, OperacionSysteme $operacion, ConsultaAccesos $accesos, GestionAccesosDirectos $directos): RedirectResponse
    {
        abort_unless($accesos->esOperacionDeAcceso($operacion), 404);

        try {
            $directos->cancelar($operacion, $request->user());
        } catch (DomainException $e) {
            return redirect()->route('accesos.problemas')->withErrors(['operacion' => $e->getMessage()]);
        }

        return redirect()->route('accesos.problemas')->with('status', 'Operación cancelada: no se enviará a Systeme.io.');
    }
}
