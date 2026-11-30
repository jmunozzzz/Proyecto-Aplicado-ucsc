<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cuestionarios por módulo (evaluación al terminar cada módulo de un programa).
 *
 * - cuestionario: uno por módulo, compartido por todas las cohortes del programa. Se edita en
 *   «borrador» y se bloquea al «publicar». La exigencia (60 %) se guarda en cada cuestionario para
 *   que la nota de un resultado se pueda recalcular con la regla con que se rindió.
 * - cuestionario_pregunta: alternativa única o verdadero/falso, con puntaje entero.
 * - cuestionario_alternativa: opciones de cada pregunta; exactamente una correcta (lo controla
 *   App\Services\Cuestionarios\GestionCuestionarios).
 *
 * Los resultados se guardarán en resultado_evaluacion (fase 3), que exige un instrumento por cohorte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cuestionario', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('modulo_id');
            $table->string('titulo', 255);
            $table->text('instrucciones')->nullable();
            $table->decimal('exigencia_pct', 5, 2)->default(60);
            $table->string('estado', 20)->default('borrador');
            $table->dateTime('publicado_en', 6)->nullable();
            $table->bigInteger('creado_por')->nullable(); // usuario.id
            $table->dateTime('creado_en', 6)->useCurrent();
            $table->dateTime('actualizado_en', 6)->useCurrent();

            $table->unique('modulo_id', 'cuestionario_modulo_unique');
            $table->foreign('modulo_id', 'cuestionario_modulo_fk')->references('id')->on('modulo')->restrictOnDelete();
            $table->foreign('creado_por', 'cuestionario_creado_por_fk')->references('id')->on('usuario')->nullOnDelete();
        });

        Schema::create('cuestionario_pregunta', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('cuestionario_id');
            $table->unsignedInteger('orden');
            $table->string('tipo', 30);
            $table->text('enunciado');
            $table->unsignedTinyInteger('puntaje')->default(1);

            $table->index(['cuestionario_id', 'orden'], 'cuestionario_pregunta_orden_index');
            $table->foreign('cuestionario_id', 'cuestionario_pregunta_cuestionario_fk')->references('id')->on('cuestionario')->cascadeOnDelete();
        });

        Schema::create('cuestionario_alternativa', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('pregunta_id');
            $table->unsignedInteger('orden');
            $table->string('texto', 500);
            $table->boolean('es_correcta')->default(false);

            $table->index(['pregunta_id', 'orden'], 'cuestionario_alternativa_orden_index');
            $table->foreign('pregunta_id', 'cuestionario_alternativa_pregunta_fk')->references('id')->on('cuestionario_pregunta')->cascadeOnDelete();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE cuestionario ADD CONSTRAINT cuestionario_estado CHECK (estado IN ('borrador','publicado'))");
            DB::statement('ALTER TABLE cuestionario ADD CONSTRAINT cuestionario_exigencia CHECK (exigencia_pct > 0 AND exigencia_pct < 100)');
            DB::statement("ALTER TABLE cuestionario ADD CONSTRAINT cuestionario_publicado CHECK (estado = 'borrador' OR publicado_en IS NOT NULL)");
            DB::statement("ALTER TABLE cuestionario_pregunta ADD CONSTRAINT cuestionario_pregunta_tipo CHECK (tipo IN ('alternativa_unica','verdadero_falso'))");
            DB::statement('ALTER TABLE cuestionario_pregunta ADD CONSTRAINT cuestionario_pregunta_puntaje CHECK (puntaje BETWEEN 1 AND 10)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cuestionario_alternativa');
        Schema::dropIfExists('cuestionario_pregunta');
        Schema::dropIfExists('cuestionario');
    }
};
