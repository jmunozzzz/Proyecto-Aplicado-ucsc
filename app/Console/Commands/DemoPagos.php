<?php

namespace App\Console\Commands;

use App\Models\Pago;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Datos de prueba para ver el módulo Pagos: 2 empresas «(DEMO)» con contratos y pagos manuales
 * (uno anulado, uno en USD, uno pagado completo) y 3 personas con compras de Systeme.io ficticias.
 * Todo queda marcado (RUT 99.999.99x, correos demo-pago*@demo.invalid, pedidos DEMO-PAGO-*) y se
 * quita con --borrar. No escribe en la auditoría. Solo en local.
 */
class DemoPagos extends Command
{
    protected $signature = 'demo:pagos {--borrar : Quita los datos de prueba de pagos}';

    protected $description = 'Carga (o quita con --borrar) datos de prueba para el módulo Pagos (solo en local)';

    private const RUTS = ['99999991-3', '99999992-1'];
    private const CORREOS = 'demo-pago%@demo.invalid';

    public function handle(): int
    {
        if (! app()->isLocal()) {
            $this->error('Solo se usa en el entorno local.');

            return self::FAILURE;
        }

        DB::transaction(fn () => $this->borrar());
        if ($this->option('borrar')) {
            $this->info('Datos de prueba de pagos eliminados.');

            return self::SUCCESS;
        }

        DB::transaction(fn () => $this->crear());
        $this->info('Datos de prueba de pagos cargados. Quítalos con: php artisan demo:pagos --borrar');

        return self::SUCCESS;
    }

    private function crear(): void
    {
        $rubro = DB::table('rubro')->value('id') ?? DB::table('rubro')->insertGetId(['nombre' => 'retail']);
        $programas = DB::table('programa')->orderBy('id')->pluck('id')->all();
        $prog = fn (int $i) => $programas[$i % count($programas)];
        $admin = DB::table('usuario')->join('usuario_rol', 'usuario_rol.usuario_id', '=', 'usuario.id')
            ->where('usuario_rol.rol', 'administrador_nm')->value('usuario.id');

        $minera = $this->empresa(self::RUTS[0], 'Minera Andes (DEMO)', $rubro, '1000+', 'Antofagasta');
        $retail = $this->empresa(self::RUTS[1], 'Retail Sur Ltda. (DEMO)', $rubro, '200-999', 'Concepción');

        // Minera: 12 millones, dos pagos aprobados y un cheque protestado (anulado) → saldo 4 millones
        $c1 = $this->contrato($minera, $prog(1), 30, 12000000, 'CLP', 'ganada', '2026-09-10', '2026-09-30');
        $this->pagoManual($c1, $minera, $prog(1), 4000000, 'CLP', '2026-10-15', 'transferencia', 'F-1001', 'Primera cuota (33 %)', $admin);
        $p = $this->pagoManual($c1, $minera, $prog(1), 1500000, 'CLP', '2026-11-05', 'cheque', 'CH-55821', null, $admin);
        $this->anular($p, 'Cheque protestado por el banco', $admin);
        $this->pagoManual($c1, $minera, $prog(1), 4000000, 'CLP', '2026-11-20', 'deposito', 'F-1002', 'Segunda cuota', $admin);
        // Otra oportunidad aún en negociación (sin pagos)
        $this->contrato($minera, $prog(0), 15, 7500000, 'CLP', 'negociacion', '2026-12-01', null);

        // Retail: un contrato pagado completo y otro en USD con saldo
        $c2 = $this->contrato($retail, $prog(0), 20, 6800000, 'CLP', 'ganada', '2026-08-01', '2026-08-20');
        $this->pagoManual($c2, $retail, $prog(0), 6800000, 'CLP', '2026-09-02', 'vale_vista', 'VV-20931', 'Pago total', $admin);
        $c3 = $this->contrato($retail, $prog(1), 5, 4500, 'USD', 'ganada', '2026-11-10', '2026-11-25');
        $this->pagoManual($c3, $retail, $prog(1), 1500, 'USD', '2026-12-03', 'transferencia', 'INV-US-77', 'Anticipo del programa ejecutivo', $admin);

        // Compras ficticias de Systeme.io (personas)
        $compras = [
            ['Camila', 'Rojas Demo', 89000, 'stripe', 'aprobado', '2026-11-02 10:14'],
            ['Diego', 'Fuentes Demo', 89000, 'mercado_pago', 'aprobado', '2026-11-18 21:40'],
            ['Valentina', 'Soto Demo', 89000, 'stripe', 'anulado', '2026-12-01 09:05'],
            ['Camila', 'Rojas Demo', 149000, 'stripe', 'aprobado', '2026-12-12 16:22'],
        ];
        $personas = [];
        foreach ($compras as $i => [$nombres, $apellidos, $monto, $medio, $estado, $fecha]) {
            $clave = Str::slug($nombres);
            $personas[$clave] ??= DB::table('persona')->insertGetId([
                'nombres' => $nombres, 'apellidos' => $apellidos, 'email' => 'demo-pago-' . $clave . '@demo.invalid',
                'origen_lead' => 'manual', 'estado' => 'alumno_activo', 'creado_en' => $fecha,
            ]);
            $venta = DB::table('venta')->insertGetId([
                'persona_pagadora_id' => $personas[$clave], 'fecha' => $fecha, 'moneda' => 'CLP',
                'canal' => 'systeme.io', 'id_systeme_pedido' => 'DEMO-PAGO-' . ($i + 1),
            ]);
            $programa = $monto === 149000 ? $prog(1) : $prog(0);
            DB::table('venta_detalle')->insert([
                'venta_id' => $venta, 'programa_id' => $programa, 'cantidad' => 1, 'precio_unitario' => $monto, 'descuento' => 0,
                'descripcion' => DB::table('programa')->where('id', $programa)->value('nombre'),
            ]);
            DB::table('pago')->insert([
                'venta_id' => $venta, 'monto' => $monto, 'moneda' => 'CLP', 'medio' => $medio, 'proveedor' => 'systeme.io',
                'id_transaccion' => 'DEMO-TXN-' . ($i + 1), 'estado' => $estado, 'fecha' => $fecha, 'comision' => 0,
            ]);
        }
    }

    private function borrar(): void
    {
        $empresas = DB::table('empresa')->whereIn('rut', self::RUTS)->pluck('id');
        $personas = DB::table('persona')->where('email', 'like', self::CORREOS)->pluck('id');
        $ventas = DB::table('venta')->whereIn('empresa_pagadora_id', $empresas)->orWhereIn('persona_pagadora_id', $personas)->pluck('id');
        $pagos = DB::table('pago')->whereIn('venta_id', $ventas)->pluck('id');

        DB::table('pago_manual')->whereIn('pago_id', $pagos)->delete();
        DB::table('pago')->whereIn('id', $pagos)->delete();
        DB::table('venta_detalle')->whereIn('venta_id', $ventas)->delete();
        DB::table('venta')->whereIn('id', $ventas)->delete();
        DB::table('contrato')->whereIn('empresa_id', $empresas)->delete();
        DB::table('empresa')->whereIn('id', $empresas)->delete();
        DB::table('persona')->whereIn('id', $personas)->delete();
    }

    private function empresa(string $rut, string $razon, int $rubro, string $tamano, string $ciudad): int
    {
        return DB::table('empresa')->insertGetId([
            'rut' => $rut, 'razon_social' => $razon, 'rubro_id' => $rubro, 'tamano' => $tamano,
            'region' => 'Región de prueba', 'ciudad' => $ciudad, 'estado' => 'cliente_activo',
        ]);
    }

    private function contrato(int $empresa, int $programa, int $participantes, int $valor, string $moneda, string $etapa, string $propuesta, ?string $cierre): int
    {
        return DB::table('contrato')->insertGetId([
            'empresa_id' => $empresa, 'programa_id' => $programa, 'participantes' => $participantes, 'valor' => $valor,
            'moneda' => $moneda, 'etapa' => $etapa, 'fecha_propuesta' => $propuesta, 'fecha_cierre' => $cierre,
        ]);
    }

    /** Igual que CobrosContrato::registrar, sin auditoría. */
    private function pagoManual(int $contrato, int $empresa, int $programa, int $monto, string $moneda, string $fecha, string $medio, ?string $comprobante, ?string $nota, ?int $admin): int
    {
        $momento = Carbon::parse($fecha . ' 11:30');
        $venta = DB::table('venta')->insertGetId([
            'empresa_pagadora_id' => $empresa, 'contrato_id' => $contrato, 'fecha' => $momento, 'moneda' => $moneda, 'canal' => 'contrato',
        ]);
        DB::table('venta_detalle')->insert([
            'venta_id' => $venta, 'programa_id' => $programa, 'cantidad' => 1, 'precio_unitario' => $monto, 'descuento' => 0,
            'descripcion' => 'Pago del contrato #' . $contrato,
        ]);
        $pago = DB::table('pago')->insertGetId([
            'venta_id' => $venta, 'monto' => $monto, 'moneda' => $moneda,
            'medio' => in_array($medio, ['transferencia', 'deposito'], true) ? 'transferencia' : 'otro',
            'proveedor' => Pago::PROVEEDOR_MANUAL, 'id_transaccion' => 'manual-' . Str::uuid(),
            'estado' => 'aprobado', 'fecha' => $momento, 'comision' => 0,
        ]);
        DB::table('pago_manual')->insert([
            'pago_id' => $pago, 'contrato_id' => $contrato, 'medio' => $medio, 'comprobante' => $comprobante, 'nota' => $nota,
            'registrado_por' => $admin, 'registrado_en' => $momento->copy()->addHours(2),
        ]);

        return $pago;
    }

    private function anular(int $pago, string $motivo, ?int $admin): void
    {
        DB::table('pago')->where('id', $pago)->update(['estado' => 'anulado']);
        DB::table('pago_manual')->where('pago_id', $pago)->update([
            'anulado_por' => $admin, 'anulado_en' => Carbon::parse('2026-11-12 15:00'), 'motivo_anulacion' => $motivo,
        ]);
    }
}
