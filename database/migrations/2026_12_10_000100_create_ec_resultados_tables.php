<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Copia local (solo lectura) de los resultados de Evolución Consciente que publica el doGet del
 * Apps Script. La planilla de Google sigue siendo la fuente de verdad: estas tablas se reescriben en
 * cada sincronización (comando ec:sincronizar) y nunca se envían de vuelta.
 *
 * - ec_resultado_quiz: quizzes de módulo (El Gobernador, El Analista), con medición inicial/final.
 * - ec_resultado_liderazgo: Test de Liderazgo (D01–D12, 0–100; no hay puntaje global).
 * - ec_sincronizacion: registro de cada sincronización (conteos, error y nombres de dimensiones).
 *
 * Una fila que deja de venir en el doGet (anulada, duplicada o borrada) queda con retirado_en y no
 * cuenta; si vuelve a aparecer, se reactiva. Minimización: sin nombres, respuestas ni textos de la IA.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ec_resultado_quiz', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->string('id_externo', 40);            // EC-0004
            $table->bigInteger('persona_id')->nullable();
            $table->string('correo', 255);
            $table->string('empresa_texto', 255)->nullable();
            $table->string('modulo', 120);
            $table->string('medicion', 20)->nullable();   // inicial | final
            $table->dateTime('fecha')->nullable();
            $table->decimal('puntaje', 5, 2)->nullable(); // 0–100
            $table->string('nivel', 80)->nullable();
            $table->string('validacion', 40)->nullable(); // aprobado | pendiente | …
            $table->string('entrega', 80)->nullable();
            $table->json('dimensiones')->nullable();      // [{codigo, nombre, puntaje, lectura}]
            $table->dateTime('sincronizado_en', 6);
            $table->dateTime('retirado_en', 6)->nullable();
            $table->dateTime('creado_en', 6)->useCurrent();
            $table->dateTime('actualizado_en', 6)->useCurrent();

            $table->unique('id_externo', 'ec_resultado_quiz_id_externo_unique');
            $table->index('persona_id', 'ec_resultado_quiz_persona_index');
            $table->index('correo', 'ec_resultado_quiz_correo_index');
            $table->foreign('persona_id', 'ec_resultado_quiz_persona_fk')->references('id')->on('persona')->nullOnDelete();
        });

        Schema::create('ec_resultado_liderazgo', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->string('id_externo', 40);            // LID-0005
            $table->bigInteger('persona_id')->nullable();
            $table->string('correo', 255);
            $table->string('cargo', 255)->nullable();
            $table->string('empresa_texto', 255)->nullable();
            $table->dateTime('fecha')->nullable();
            $table->string('validacion', 40)->nullable();
            $table->string('entrega', 80)->nullable();
            $table->json('dimensiones')->nullable();      // {D01: 75.0, …}
            $table->dateTime('sincronizado_en', 6);
            $table->dateTime('retirado_en', 6)->nullable();
            $table->dateTime('creado_en', 6)->useCurrent();
            $table->dateTime('actualizado_en', 6)->useCurrent();

            $table->unique('id_externo', 'ec_resultado_liderazgo_id_externo_unique');
            $table->index('persona_id', 'ec_resultado_liderazgo_persona_index');
            $table->index('correo', 'ec_resultado_liderazgo_correo_index');
            $table->foreign('persona_id', 'ec_resultado_liderazgo_persona_fk')->references('id')->on('persona')->nullOnDelete();
        });

        Schema::create('ec_sincronizacion', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->dateTime('iniciada_en', 6);
            $table->dateTime('terminada_en', 6)->nullable();
            $table->string('estado', 20);                 // ok | error
            $table->string('origen', 20)->default('programada'); // programada | manual
            $table->unsignedInteger('quizzes')->default(0);
            $table->unsignedInteger('liderazgo')->default(0);
            $table->unsignedInteger('nuevos')->default(0);
            $table->unsignedInteger('actualizados')->default(0);
            $table->unsignedInteger('retirados')->default(0);
            $table->unsignedInteger('sin_vincular')->default(0);
            $table->json('dimensiones_liderazgo')->nullable(); // [{codigo, nombre}]
            $table->string('error', 500)->nullable();
            $table->dateTime('generado_en_origen')->nullable(); // marca de tiempo del doGet

            $table->index('iniciada_en', 'ec_sincronizacion_iniciada_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ec_sincronizacion');
        Schema::dropIfExists('ec_resultado_liderazgo');
        Schema::dropIfExists('ec_resultado_quiz');
    }
};
