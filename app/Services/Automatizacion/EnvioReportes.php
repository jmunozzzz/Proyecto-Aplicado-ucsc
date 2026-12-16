<?php

namespace App\Services\Automatizacion;

use App\Mail\ReporteProgramadoMail;
use App\Models\Empresa;
use App\Models\KpiEmpresa;
use App\Models\ReporteEnvio;
use App\Models\ReporteProgramado;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Portal\SeguimientoColaboradores;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envío de los reportes programados cuyo turno venció (proxima_ejecucion <= ahora).
 *
 * - Cada turno se «reclama» insertando reporte_envio (único por reporte y turno) con la fila del
 *   reporte bloqueada: aunque el programador corra dos veces a la vez, un turno se envía una sola vez.
 * - Contenido: el mismo seguimiento del Portal de RRHH, con su minimización (sin RUT ni teléfono,
 *   sin personas anonimizadas ni bloqueadas). En reporte_envio solo quedan cifras.
 * - Un correo por destinatario (contactos activos marcados), para no exponer los correos de los demás.
 * - Luego proxima_ejecucion avanza según la frecuencia, en la zona horaria del reporte; si hubo
 *   turnos perdidos (p. ej. el programador estuvo detenido) se envía uno y se salta al siguiente futuro.
 */
class EnvioReportes
{
    public function __construct(
        private SeguimientoColaboradores $seguimiento,
        private RegistroAuditoria $auditoria,
    ) {}

    /** @return array{procesados: int, enviados: int, fallidos: int} */
    public function enviarPendientes(): array
    {
        $ids = ReporteProgramado::query()->where('activo', true)->whereNotNull('proxima_ejecucion')
            ->where('proxima_ejecucion', '<=', now())->orderBy('proxima_ejecucion')->pluck('id');

        $resumen = ['procesados' => 0, 'enviados' => 0, 'fallidos' => 0];
        foreach ($ids as $id) {
            $envio = $this->procesar((int) $id);
            if ($envio !== null) {
                $resumen['procesados']++;
                $resumen[$envio->estado === 'fallido' ? 'fallidos' : 'enviados'] += $envio->estado === 'sin_destinatarios' ? 0 : 1;
            }
        }

        return $resumen;
    }

    public function procesar(int $reporteId): ?ReporteEnvio
    {
        try {
            return DB::transaction(function () use ($reporteId) {
                $reporte = ReporteProgramado::query()->with(['empresa', 'destinatarios'])->lockForUpdate()->find($reporteId);
                if ($reporte === null || ! $reporte->activo || $reporte->proxima_ejecucion === null || $reporte->proxima_ejecucion->isFuture()) {
                    return null; // otro proceso ya lo atendió o lo pausaron
                }

                $envio = ReporteEnvio::query()->create([
                    'reporte_id'      => $reporte->id,
                    'empresa_id'      => $reporte->empresa_id,
                    'programado_para' => $reporte->proxima_ejecucion,
                    'estado'          => 'enviado',
                    'procesado_en'    => now(),
                ]);

                $destinatarios = $reporte->destinatarios->where('activo', true)->values();
                try {
                    $contenido = $this->contenido($reporte);
                    $envio->resumen = $contenido['kpis'] + ['filas' => count($contenido['filas'])];
                    if ($destinatarios->isEmpty()) {
                        $envio->estado = 'sin_destinatarios';
                    } else {
                        foreach ($destinatarios as $contacto) {
                            Mail::to($contacto->email)->send(new ReporteProgramadoMail($reporte, $contacto, $contenido));
                        }
                        $envio->destinatarios = $destinatarios->count();
                    }
                } catch (Throwable $e) {
                    $envio->estado = 'fallido';
                    $envio->error = mb_substr(class_basename($e) . ': ' . $e->getMessage(), 0, 1000);
                    Log::warning('Reporte programado fallido', ['reporte_id' => $reporte->id, 'error' => class_basename($e)]);
                }
                $envio->save();

                $reporte->proxima_ejecucion = $this->siguiente($reporte->proxima_ejecucion, $reporte->frecuencia, $reporte->zona_horaria);
                $reporte->save();

                $this->auditoria->registrarSistema('exportacion', 'reporte_programado.envio', $envio->id, $reporte->empresa_id);

                return $envio;
            });
        } catch (UniqueConstraintViolationException) {
            return null; // el turno ya fue reclamado por otra ejecución
        }
    }

    /** Siguiente turno estrictamente futuro, sumando la frecuencia en la zona horaria del reporte. */
    public function siguiente(Carbon $desde, string $frecuencia, string $zona): Carbon
    {
        $zona = in_array($zona, timezone_identifiers_list(), true) ? $zona : 'America/Santiago';
        $t = $desde->copy()->setTimezone($zona);
        do {
            $t = match ($frecuencia) {
                'diaria'     => $t->addDay(),
                'semanal'    => $t->addWeek(),
                'trimestral' => $t->addMonthsNoOverflow(3),
                default      => $t->addMonthNoOverflow(),
            };
        } while ($t->lessThanOrEqualTo(now()));

        return $t->setTimezone(config('app.timezone'));
    }

    /** @return array{titulo: string, kpis: array, filas: list<array>, indicadores: list<array>, columnas: list<string>} */
    public function contenido(ReporteProgramado $reporte): array
    {
        $empresa = $reporte->empresa ?? Empresa::query()->findOrFail($reporte->empresa_id);
        $filas = $this->seguimiento->filas($empresa);
        $kpis = $this->seguimiento->kpis($empresa, $filas);
        // A la empresa no se le informan notas individuales, solo si aprobó
        $filas = $this->seguimiento->paraEmpresa($filas);

        $columnas = match ($reporte->tipo) {
            'asistencia'      => ['colaborador', 'programa', 'asistencia', 'resultado'],
            'impacto', 'resumen_general' => [],
            default           => ['colaborador', 'programa', 'licencia', 'avance', 'ultima'],
        };

        $indicadores = $reporte->tipo === 'impacto'
            ? KpiEmpresa::query()->where('empresa_id', $empresa->id)->orderByDesc('fecha_antes')->get()->map(fn ($k) => [
                'indicador'  => $k->indicador . ' (' . $k->unidad . ')',
                'antes'      => (float) $k->valor_antes,
                'despues'    => $k->tieneMedicionFinal() ? (float) $k->valor_despues : null,
                'variacion'  => $k->variacionPorcentual(),
                'roi'        => $k->roiPorcentual(),
            ])->all()
            : [];

        return [
            'titulo'      => $reporte->nombre,
            'kpis'        => $kpis,
            'filas'       => $columnas === [] ? [] : $filas->map(fn ($f) => [
                'colaborador' => $f['nombres'] . ' ' . $f['apellidos'],
                'programa'    => $f['programa'],
                'licencia'    => \App\Http\Controllers\PortalController::licenciaLabel($f['licencia']),
                'avance'      => $f['avance'],
                'ultima'      => $f['ultima']?->timezone($reporte->zona_horaria)->format('d/m/Y'),
                'asistencia'  => $f['asistencia'],
                'resultado'   => $f['resultado'],
            ])->values()->all(),
            'indicadores' => $indicadores,
            'columnas'    => $columnas,
        ];
    }
}
