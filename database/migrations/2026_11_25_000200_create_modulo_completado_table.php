<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 0 — Módulos completados informados por Systeme.io (automatización «Módulo de curso
 * completado» → «Enviar webhook» → /webhooks/systeme).
 *
 * Se guarda una fila por contacto y módulo (único), con los ID de Systeme tal como llegan, aunque
 * todavía no exista la Persona o la Inscripción local: cuando se vinculen, el avance se recalcula.
 *
 * inscripcion.avance_pct = módulos completados del programa ÷ módulos del programa × 100
 * (se cuentan módulos, no lecciones; solo módulos presentes en Systeme).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modulo_completado', function (Blueprint $table) {
            $table->bigInteger('id', true);

            // Identificadores de Systeme.io (contacto y módulo siempre presentes)
            $table->string('id_systeme_contacto', 64);
            $table->string('id_systeme_curso', 64)->nullable(); // module.completed no lo informa: se toma del programa del módulo local
            $table->string('id_systeme_modulo', 64);

            // Vinculación local (se completa cuando se puede resolver)
            $table->bigInteger('modulo_id')->nullable();
            $table->bigInteger('persona_id')->nullable();
            $table->bigInteger('inscripcion_id')->nullable();

            // Momento informado por Systeme si viene en el evento; si no, el de recepción
            $table->dateTime('completado_en', 6);
            $table->dateTime('recibido_en', 6)->useCurrent();
            $table->bigInteger('evento_integracion_id')->nullable();

            // Un módulo cuenta una sola vez por contacto (reintentos y duplicados no suman avance)
            $table->unique(['id_systeme_contacto', 'id_systeme_modulo']);
            $table->index(['id_systeme_contacto', 'id_systeme_curso']);
            $table->index('inscripcion_id');
            $table->index('persona_id');

            $table->foreign('modulo_id')->references('id')->on('modulo')->nullOnDelete();
            $table->foreign('persona_id')->references('id')->on('persona')->restrictOnDelete();
            $table->foreign('inscripcion_id')->references('id')->on('inscripcion')->nullOnDelete();
            $table->foreign('evento_integracion_id')->references('id')->on('evento_integracion')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modulo_completado');
    }
};
