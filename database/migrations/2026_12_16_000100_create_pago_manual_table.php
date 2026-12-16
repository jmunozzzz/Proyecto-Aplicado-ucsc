<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pagos manuales de contratos con empresas (transferencia, depósito, cheque…). Cada uno tiene su
 * venta y su pago (proveedor «manual») para que Ventas e ingresos los cuente igual que los de
 * Systeme.io; aquí se guarda lo que el pago no tiene: contrato, comprobante, nota, quién lo
 * registró y su anulación (los pagos nunca se borran).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pago_manual')) {
            return;
        }

        $conClaves = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('pago_manual', function (Blueprint $t) use ($conClaves) {
            $t->bigInteger('id', true);
            $t->bigInteger('pago_id')->unique();
            $t->bigInteger('contrato_id')->index();
            $t->string('medio', 20);
            $t->string('comprobante', 100)->nullable()->index();
            $t->string('nota', 500)->nullable();
            $t->bigInteger('registrado_por')->nullable();
            $t->dateTime('registrado_en', 6)->useCurrent();
            $t->bigInteger('anulado_por')->nullable();
            $t->dateTime('anulado_en', 6)->nullable();
            $t->string('motivo_anulacion', 500)->nullable();

            if ($conClaves) {
                $t->foreign('pago_id')->references('id')->on('pago');
                $t->foreign('contrato_id')->references('id')->on('contrato');
                $t->foreign('registrado_por')->references('id')->on('usuario');
                $t->foreign('anulado_por')->references('id')->on('usuario');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pago_manual');
    }
};
