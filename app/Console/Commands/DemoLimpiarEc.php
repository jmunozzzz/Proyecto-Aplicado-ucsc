<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quita los datos DEMO de Evolución Consciente preparados para la demo con Jorge (11-dic-2026):
 * resultados EC «DEMO-%», las personas demoN@demo.invalid con lo que cuelga de ellas, el contrato
 * y cupo de ejemplo y la asociación «demo meneghello» de la planilla.
 *
 * Sin --confirmar solo muestra lo que borraría. Si encuentra datos reales colgando de esas personas
 * (inscripciones, ventas, cuentas…) se detiene sin borrar nada. El historial de actividad no se toca.
 */
class DemoLimpiarEc extends Command
{
    protected $signature = 'demo:limpiar-ec {--confirmar : Borra de verdad (sin esta opción solo muestra el resumen)}';

    protected $description = 'Muestra o borra los datos DEMO de Evolución Consciente';

    private const CORREO_DEMO = '^demo[0-9]+@demo[.]invalid$';

    private const CLAVE_PLANILLA = 'demo meneghello';

    /** Tablas con persona_id que se borran junto con la persona DEMO, en este orden. */
    private const HIJAS_DE_PERSONA = ['ec_resultado_quiz', 'ec_resultado_liderazgo', 'modulo_completado', 'historial_laboral'];

    /** Referencias a persona que indican datos reales: si existen, no se borra nada. */
    private const NO_ESPERADAS = [
        'inscripcion' => 'persona_id', 'inscripcion_systeme' => 'persona_id', 'venta' => 'persona_pagadora_id',
        'usuario' => 'persona_id', 'facilitador' => 'persona_id', 'solicitud_datos' => 'persona_id',
        'solicitud_reunion' => 'persona_id', 'operacion_systeme' => 'persona_id', 'carga_nomina_fila' => 'persona_id',
    ];

    public function handle(): int
    {
        $personas = DB::table('persona')->whereRaw('email REGEXP ?', [self::CORREO_DEMO])->pluck('id')->all();
        $licencias = DB::table('licencia')->whereIn('persona_id', $personas)->pluck('id')->all();
        $intentos = DB::table('cuestionario_intento')->whereIn('persona_id', $personas)->pluck('id')->all();
        $planilla = DB::table('ec_empresa_planilla')->where('clave', self::CLAVE_PLANILLA)->first();
        [$cupos, $contratos] = $this->cuposYContratos($licencias, $personas);

        // Datos reales colgando de las personas DEMO: detenerse
        $reales = [];
        foreach (self::NO_ESPERADAS as $tabla => $columna) {
            if (Schema::hasTable($tabla) && ($n = DB::table($tabla)->whereIn($columna, $personas)->count()) > 0) {
                $reales[] = "{$tabla}: {$n}";
            }
        }
        if ($reales !== []) {
            $this->error('Las personas DEMO tienen datos que no son de la demo (' . implode(', ', $reales) . '). No se borró nada.');

            return self::FAILURE;
        }

        $plan = [
            'Resultados EC «DEMO-…» (quiz)'      => DB::table('ec_resultado_quiz')->where('id_externo', 'like', 'DEMO-%')->orWhereIn('persona_id', $personas)->count(),
            'Resultados EC «DEMO-…» (liderazgo)' => DB::table('ec_resultado_liderazgo')->where('id_externo', 'like', 'DEMO-%')->orWhereIn('persona_id', $personas)->count(),
            'Respuestas de cuestionarios'        => DB::table('cuestionario_respuesta')->whereIn('intento_id', $intentos)->count(),
            'Intentos de cuestionarios'          => count($intentos),
            'Movimientos de licencias'           => DB::table('licencia_movimiento')->whereIn('licencia_id', $licencias)->count(),
            'Licencias'                          => count($licencias),
            'Módulos completados'                => DB::table('modulo_completado')->whereIn('persona_id', $personas)->count(),
            'Historial laboral'                  => DB::table('historial_laboral')->whereIn('persona_id', $personas)->count(),
            'Personas demoN@demo.invalid'        => count($personas),
            'Cupos de contrato'                  => count($cupos),
            'Contratos'                          => count($contratos),
            'Asociación de planilla «demo meneghello»' => $planilla ? 1 : 0,
        ];
        $this->table(['Qué', 'Filas'], collect($plan)->map(fn ($n, $k) => [$k, $n])->values()->all());

        if (array_sum($plan) === 0) {
            $this->info('No quedan datos DEMO de Evolución Consciente.');

            return self::SUCCESS;
        }
        if (! $this->option('confirmar')) {
            $this->warn('Vista previa: no se borró nada. Para borrar: php artisan demo:limpiar-ec --confirmar');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($personas, $licencias, $intentos, $cupos, $contratos, $planilla) {
            DB::table('ec_resultado_quiz')->where('id_externo', 'like', 'DEMO-%')->orWhereIn('persona_id', $personas)->delete();
            DB::table('ec_resultado_liderazgo')->where('id_externo', 'like', 'DEMO-%')->orWhereIn('persona_id', $personas)->delete();
            DB::table('cuestionario_respuesta')->whereIn('intento_id', $intentos)->delete();
            DB::table('cuestionario_intento')->whereIn('id', $intentos)->delete();
            DB::table('licencia_movimiento')->whereIn('licencia_id', $licencias)->delete();
            DB::table('licencia')->whereIn('id', $licencias)->delete();
            foreach (self::HIJAS_DE_PERSONA as $tabla) {
                DB::table($tabla)->whereIn('persona_id', $personas)->delete();
            }
            foreach (['acceso_evento_sync', 'acceso_movimiento', 'consentimiento', 'interaccion_marketing', 'regla_ejecucion'] as $tabla) {
                DB::table($tabla)->whereIn('persona_id', $personas)->delete();
            }
            DB::table('persona')->whereIn('id', $personas)->delete();
            DB::table('cupo_contrato')->whereIn('id', $cupos)->delete();
            DB::table('contrato')->whereIn('id', $contratos)->delete();
            if ($planilla) {
                DB::table('ec_empresa_planilla')->where('id', $planilla->id)->delete();
            }
        });

        $this->info('Datos DEMO de Evolución Consciente borrados.');
        if (DB::table('contacto_empresa')->where('email', 'rrhh.demo@ejemplo.test')->exists()) {
            $this->line('Queda el contacto «RRHH Prueba Demo»: quítale el acceso al portal desde la ficha de la empresa y luego elimínalo.');
        }

        return self::SUCCESS;
    }

    /**
     * Cupos que solo tienen licencias DEMO y contratos de valor 0 que solo tienen esos cupos, sin
     * ventas ni cargas de nómina: así nunca se borra un contrato real.
     *
     * @return array{0: list<int>, 1: list<int>}
     */
    private function cuposYContratos(array $licencias, array $personas): array
    {
        $cupos = DB::table('licencia')->whereIn('id', $licencias)->distinct()->pluck('cupo_contrato_id')
            ->filter(fn ($cupo) => DB::table('licencia')->where('cupo_contrato_id', $cupo)->whereNotIn('persona_id', $personas)->doesntExist()
                && DB::table('carga_nomina')->where('cupo_contrato_id', $cupo)->doesntExist())
            ->values()->all();

        $contratos = DB::table('cupo_contrato')->whereIn('id', $cupos)->distinct()->pluck('contrato_id')
            ->filter(fn ($contrato) => (float) DB::table('contrato')->where('id', $contrato)->value('valor') === 0.0
                && DB::table('cupo_contrato')->where('contrato_id', $contrato)->whereNotIn('id', $cupos)->doesntExist()
                && DB::table('venta')->where('contrato_id', $contrato)->doesntExist()
                && (! Schema::hasTable('pago_manual') || DB::table('pago_manual')->where('contrato_id', $contrato)->doesntExist()))
            ->values()->all();

        return [$cupos, $contratos];
    }
}
