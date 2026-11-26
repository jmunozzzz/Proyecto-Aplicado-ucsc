<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 6 — Historial de envíos de reportes programados.
 *
 * Una fila por cada ejecución que tocaba (proxima_ejecucion vencida): a quiénes se envió (cantidad,
 * no los correos), el período y un resumen de cifras (sin datos personales), o el error. La clave
 * única (reporte_id, programado_para) impide enviar dos veces el mismo turno aunque el programador
 * se ejecute en paralelo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporte_envio', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('reporte_id');
            $table->bigInteger('empresa_id');
            $table->dateTime('programado_para', 6);          // la proxima_ejecucion que se atendió
            $table->string('estado', 20);                    // enviado | sin_destinatarios | fallido
            $table->unsignedSmallInteger('destinatarios')->default(0);
            $table->json('resumen')->nullable();             // cifras agregadas (sin nombres ni correos)
            $table->text('error')->nullable();
            $table->dateTime('procesado_en', 6)->useCurrent();

            $table->unique(['reporte_id', 'programado_para'], 'reporte_envio_turno_unique');
            $table->index(['empresa_id', 'procesado_en'], 'reporte_envio_empresa_index');
            $table->foreign('reporte_id', 'reporte_envio_reporte_fk')->references('id')->on('reporte_programado')->restrictOnDelete();
            $table->foreign('empresa_id', 'reporte_envio_empresa_fk')->references('id')->on('empresa')->restrictOnDelete();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE reporte_envio ADD CONSTRAINT reporte_envio_estado CHECK (estado IN ('enviado','sin_destinatarios','fallido'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reporte_envio');
    }
};
