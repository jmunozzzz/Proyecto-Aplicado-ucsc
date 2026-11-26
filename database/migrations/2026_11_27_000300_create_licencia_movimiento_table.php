<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 — Historial de cada licencia (trazabilidad completa).
 *
 * `licencia` guarda solo el estado actual y el último motivo; aquí queda cada cambio: acción,
 * estado anterior y nuevo, motivo, responsable, fecha y la operación de Systeme.io que generó
 * (matrícula o baja), para poder responder «quién la suspendió, cuándo, por qué y si se ejecutó
 * en Systeme.io». Solo se insertan filas; no se editan ni borran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('licencia_movimiento', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('licencia_id');
            $table->string('accion', 20);
            $table->string('estado_anterior', 20)->nullable();
            $table->string('estado_nuevo', 20);
            $table->text('motivo')->nullable();
            $table->bigInteger('responsable_id')->nullable(); // usuario.id
            $table->bigInteger('operacion_systeme_id')->nullable();
            $table->dateTime('ocurrido_en', 6)->useCurrent();

            $table->index(['licencia_id', 'ocurrido_en'], 'licencia_movimiento_licencia_index');

            $table->foreign('licencia_id', 'licencia_movimiento_licencia_fk')->references('id')->on('licencia')->restrictOnDelete();
            $table->foreign('responsable_id', 'licencia_movimiento_responsable_fk')->references('id')->on('usuario')->nullOnDelete();
            $table->foreign('operacion_systeme_id', 'licencia_movimiento_operacion_fk')->references('id')->on('operacion_systeme')->nullOnDelete();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE licencia_movimiento ADD CONSTRAINT licencia_movimiento_accion CHECK (accion IN ('habilitar','suspender','revocar','reactivar'))");
            DB::statement("ALTER TABLE licencia_movimiento ADD CONSTRAINT licencia_movimiento_estados CHECK ("
                . "estado_nuevo IN ('activa','suspendida','revocada') AND (estado_anterior IS NULL OR estado_anterior IN ('activa','suspendida','revocada')))");
            DB::statement("ALTER TABLE licencia_movimiento ADD CONSTRAINT licencia_movimiento_motivo CHECK (accion IN ('habilitar','reactivar') OR motivo IS NOT NULL)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('licencia_movimiento');
    }
};
