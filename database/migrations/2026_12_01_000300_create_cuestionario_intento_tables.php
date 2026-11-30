<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Intentos y respuestas de los cuestionarios por módulo.
 *
 * - cuestionario_intento: una persona responde un cuestionario con un enlace personal. El token
 *   solo se guarda como hash SHA-256; reenviar el enlace genera otro y el anterior deja de servir.
 *   Hay un intento por persona (numero = 1); un administrador puede habilitar otro (numero 2, 3…).
 *   Al enviarlo se fijan puntaje, nota (1,0 a 7,0) y aprobado.
 * - cuestionario_respuesta: la alternativa elegida en cada pregunta, guardada a medida que se
 *   responde (se puede retomar con el mismo enlace hasta enviarlo).
 *
 * Los resultados no van a resultado_evaluacion porque esa tabla exige cohorte e instrumento, y las
 * personas que entran por licencia pueden no tener inscripción en una cohorte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cuestionario_intento', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('cuestionario_id');
            $table->bigInteger('persona_id');
            $table->unsignedTinyInteger('numero')->default(1);

            $table->char('token_hash', 64);
            $table->dateTime('vence_en', 6);
            $table->dateTime('correo_enviado_en', 6)->nullable();

            $table->dateTime('iniciado_en', 6)->nullable();
            $table->dateTime('respondido_en', 6)->nullable();
            $table->unsignedSmallInteger('puntaje')->nullable();
            $table->unsignedSmallInteger('puntaje_total')->nullable();
            $table->decimal('nota', 2, 1)->nullable();
            $table->boolean('aprobado')->nullable();

            $table->bigInteger('habilitado_por')->nullable(); // usuario.id que habilitó un intento adicional
            $table->dateTime('creado_en', 6)->useCurrent();
            $table->dateTime('actualizado_en', 6)->useCurrent();

            $table->unique('token_hash', 'cuestionario_intento_token_unique');
            $table->unique(['cuestionario_id', 'persona_id', 'numero'], 'cuestionario_intento_numero_unique');
            $table->index('persona_id', 'cuestionario_intento_persona_index');

            $table->foreign('cuestionario_id', 'cuestionario_intento_cuestionario_fk')->references('id')->on('cuestionario')->restrictOnDelete();
            $table->foreign('persona_id', 'cuestionario_intento_persona_fk')->references('id')->on('persona')->restrictOnDelete();
            $table->foreign('habilitado_por', 'cuestionario_intento_habilitado_por_fk')->references('id')->on('usuario')->nullOnDelete();
        });

        Schema::create('cuestionario_respuesta', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('intento_id');
            $table->bigInteger('pregunta_id');
            $table->bigInteger('alternativa_id');
            $table->boolean('es_correcta');
            $table->dateTime('respondido_en', 6)->useCurrent();

            $table->unique(['intento_id', 'pregunta_id'], 'cuestionario_respuesta_pregunta_unique');

            $table->foreign('intento_id', 'cuestionario_respuesta_intento_fk')->references('id')->on('cuestionario_intento')->cascadeOnDelete();
            $table->foreign('pregunta_id', 'cuestionario_respuesta_pregunta_fk')->references('id')->on('cuestionario_pregunta')->restrictOnDelete();
            $table->foreign('alternativa_id', 'cuestionario_respuesta_alternativa_fk')->references('id')->on('cuestionario_alternativa')->restrictOnDelete();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE cuestionario_intento ADD CONSTRAINT cuestionario_intento_numero CHECK (numero >= 1)');
            DB::statement('ALTER TABLE cuestionario_intento ADD CONSTRAINT cuestionario_intento_nota CHECK (nota IS NULL OR nota BETWEEN 1 AND 7)');
            // Un intento respondido tiene puntaje, nota y resultado; uno sin responder no tiene ninguno
            DB::statement('ALTER TABLE cuestionario_intento ADD CONSTRAINT cuestionario_intento_resultado CHECK (
                (respondido_en IS NULL AND nota IS NULL AND aprobado IS NULL AND puntaje IS NULL)
                OR (respondido_en IS NOT NULL AND nota IS NOT NULL AND aprobado IS NOT NULL AND puntaje IS NOT NULL AND puntaje_total IS NOT NULL)
            )');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cuestionario_respuesta');
        Schema::dropIfExists('cuestionario_intento');
    }
};
