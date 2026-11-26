<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 — Cupos contratados por una empresa (uno por oportunidad ganada).
 *
 * Nace (o se reactiva) al marcar la oportunidad como «ganada», con `total` = participantes del
 * contrato. Las licencias activas nunca superan `total`: la aplicación lo controla bloqueando
 * esta fila (SELECT … FOR UPDATE) dentro de la transacción que habilita o reactiva.
 *
 * Estados: vigente (admite licencias) · suspendido (congelado, p. ej. por impago; no admite nuevas
 * licencias) · cerrado (el contrato dejó de estar ganado o terminó la vigencia).
 *
 * empresa_id y programa_id se copian del contrato para filtrar y para la integridad de las
 * licencias; la aplicación los mantiene iguales a los del contrato.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cupo_contrato', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('contrato_id');
            $table->bigInteger('empresa_id');
            $table->bigInteger('programa_id');
            $table->bigInteger('cohorte_id')->nullable();

            $table->unsignedInteger('total');
            $table->date('vigencia_desde');
            $table->date('vigencia_hasta')->nullable();

            $table->string('estado', 20)->default('vigente');
            $table->text('motivo_estado')->nullable();

            $table->bigInteger('creado_por')->nullable(); // usuario.id
            $table->dateTime('creado_en', 6)->useCurrent();
            $table->dateTime('actualizado_en', 6)->useCurrent();

            $table->unique('contrato_id', 'cupo_contrato_contrato_unique');
            $table->index(['empresa_id', 'estado'], 'cupo_contrato_empresa_estado_index');

            $table->foreign('contrato_id', 'cupo_contrato_contrato_fk')->references('id')->on('contrato')->restrictOnDelete();
            $table->foreign('empresa_id', 'cupo_contrato_empresa_fk')->references('id')->on('empresa')->restrictOnDelete();
            $table->foreign('programa_id', 'cupo_contrato_programa_fk')->references('id')->on('programa')->restrictOnDelete();
            $table->foreign('cohorte_id', 'cupo_contrato_cohorte_fk')->references('id')->on('cohorte')->restrictOnDelete();
            $table->foreign('creado_por', 'cupo_contrato_creado_por_fk')->references('id')->on('usuario')->nullOnDelete();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE cupo_contrato ADD CONSTRAINT cupo_contrato_total CHECK (total > 0)');
            DB::statement("ALTER TABLE cupo_contrato ADD CONSTRAINT cupo_contrato_estado CHECK (estado IN ('vigente','suspendido','cerrado'))");
            DB::statement('ALTER TABLE cupo_contrato ADD CONSTRAINT cupo_contrato_vigencia CHECK (vigencia_hasta IS NULL OR vigencia_hasta >= vigencia_desde)');
            // Suspender o cerrar un cupo exige dejar el motivo
            DB::statement("ALTER TABLE cupo_contrato ADD CONSTRAINT cupo_contrato_motivo CHECK (estado = 'vigente' OR motivo_estado IS NOT NULL)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cupo_contrato');
    }
};
