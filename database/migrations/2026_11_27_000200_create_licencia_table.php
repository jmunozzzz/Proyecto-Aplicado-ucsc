<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 — Licencia de un colaborador dentro de un cupo contratado (una por persona y cupo).
 *
 * Estados:
 *  - activa: ocupa un cupo; habilitar o reactivar encola la matrícula en Systeme.io (y la
 *    etiqueta corporativa de la empresa, si está vinculada).
 *  - suspendida: temporal; libera el cupo y encola la baja de la matrícula. Se puede reactivar
 *    si hay cupos disponibles.
 *  - revocada: definitiva; libera el cupo y encola la baja de la matrícula.
 * Solo las licencias «activa» cuentan contra cupo_contrato.total.
 *
 * id_systeme_inscripcion: la matrícula creada en Systeme.io (la devuelve la operación
 * «matricular»), necesaria para darla de baja. inscripcion_id: la inscripción local, cuando el
 * cupo tiene cohorte. Cada cambio queda además en licencia_movimiento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('licencia', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('cupo_contrato_id');
            $table->bigInteger('persona_id');
            $table->bigInteger('inscripcion_id')->nullable();

            $table->string('estado', 20)->default('activa');
            $table->string('id_systeme_inscripcion', 64)->nullable();

            $table->dateTime('habilitada_en', 6);
            $table->dateTime('suspendida_en', 6)->nullable();
            $table->dateTime('revocada_en', 6)->nullable();
            $table->text('motivo')->nullable();          // motivo del último cambio de estado
            $table->bigInteger('responsable_id')->nullable(); // usuario.id del último cambio

            $table->dateTime('creada_en', 6)->useCurrent();
            $table->dateTime('actualizada_en', 6)->useCurrent();

            $table->unique(['cupo_contrato_id', 'persona_id'], 'licencia_cupo_persona_unique');
            $table->unique('inscripcion_id', 'licencia_inscripcion_unique');
            $table->index(['cupo_contrato_id', 'estado'], 'licencia_cupo_estado_index');
            $table->index('persona_id', 'licencia_persona_index');

            $table->foreign('cupo_contrato_id', 'licencia_cupo_fk')->references('id')->on('cupo_contrato')->restrictOnDelete();
            $table->foreign('persona_id', 'licencia_persona_fk')->references('id')->on('persona')->restrictOnDelete();
            $table->foreign('inscripcion_id', 'licencia_inscripcion_fk')->references('id')->on('inscripcion')->restrictOnDelete();
            $table->foreign('responsable_id', 'licencia_responsable_fk')->references('id')->on('usuario')->nullOnDelete();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE licencia ADD CONSTRAINT licencia_estado CHECK (estado IN ('activa','suspendida','revocada'))");
            DB::statement("ALTER TABLE licencia ADD CONSTRAINT licencia_suspendida CHECK (estado <> 'suspendida' OR suspendida_en IS NOT NULL)");
            DB::statement("ALTER TABLE licencia ADD CONSTRAINT licencia_revocada CHECK (estado <> 'revocada' OR revocada_en IS NOT NULL)");
            // Suspender o revocar exige motivo
            DB::statement("ALTER TABLE licencia ADD CONSTRAINT licencia_motivo CHECK (estado = 'activa' OR motivo IS NOT NULL)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('licencia');
    }
};
