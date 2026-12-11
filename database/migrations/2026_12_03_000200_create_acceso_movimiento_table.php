<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de accesos directos dados o quitados a mano desde Gestión de accesos (fase 2).
 *
 * - otorgar: se encola (si falta) el contacto y la matrícula; operacion_id = la matrícula.
 * - retirar: se encola la baja de la matrícula y la quita de `etiquetas`; operacion_id = la baja.
 * Las licencias de empresa tienen su propio historial (licencia_movimiento).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acceso_movimiento', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('persona_id');
            $table->bigInteger('programa_id');
            $table->string('accion', 20);
            $table->text('motivo');

            // Retirar: la matrícula de Systeme.io que se dio de baja
            $table->bigInteger('inscripcion_systeme_id')->nullable();
            $table->string('id_systeme_inscripcion', 255)->nullable();
            $table->json('etiquetas')->nullable();

            $table->bigInteger('operacion_id')->nullable();
            $table->bigInteger('usuario_id')->nullable();
            $table->dateTime('ocurrido_en', 6)->useCurrent();

            $table->index(['persona_id', 'programa_id'], 'acceso_movimiento_persona_programa_index');
            $table->index('ocurrido_en', 'acceso_movimiento_ocurrido_index');

            $table->foreign('persona_id', 'acceso_movimiento_persona_fk')->references('id')->on('persona')->restrictOnDelete();
            $table->foreign('programa_id', 'acceso_movimiento_programa_fk')->references('id')->on('programa')->restrictOnDelete();
            $table->foreign('inscripcion_systeme_id', 'acceso_movimiento_inscripcion_systeme_fk')->references('id')->on('inscripcion_systeme')->nullOnDelete();
            $table->foreign('operacion_id', 'acceso_movimiento_operacion_fk')->references('id')->on('operacion_systeme')->nullOnDelete();
            $table->foreign('usuario_id', 'acceso_movimiento_usuario_fk')->references('id')->on('usuario')->nullOnDelete();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE acceso_movimiento ADD CONSTRAINT acceso_movimiento_accion CHECK (accion IN ('otorgar','retirar'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('acceso_movimiento');
    }
};
