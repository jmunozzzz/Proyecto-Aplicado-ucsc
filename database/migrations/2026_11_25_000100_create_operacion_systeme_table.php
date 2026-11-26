<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 0 — Cola saliente hacia Systeme.io («outbox»).
 *
 * Cada escritura en Systeme.io (crear/buscar contacto, etiqueta, matricular, dar de baja, borrar
 * contacto) se registra aquí antes de enviarse y la procesa un trabajo en cola. Así cada acción
 * queda trazable (quién la pidió, para qué empresa/persona, cuántos intentos, último error) y se
 * reintenta respetando el 429 + Retry-After de la API sin duplicarse (clave idempotente única).
 *
 * Los ID siguen el esquema existente (bigint con signo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operacion_systeme', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->string('tipo', 50);
            $table->string('estado', 20)->default('pendiente');
            // Evita encolar dos veces la misma acción (p. ej. "matricular:{contacto}:{curso}")
            $table->string('clave_idempotencia', 191)->unique();

            // Datos de la petición y respuesta mínima (solo IDs y códigos; sin datos personales innecesarios)
            $table->json('payload');
            $table->json('respuesta')->nullable();
            $table->unsignedSmallInteger('codigo_http')->nullable();

            // Reintentos
            $table->unsignedSmallInteger('intentos')->default(0);
            $table->unsignedSmallInteger('max_intentos')->default(8);
            $table->dateTime('disponible_en', 6)->useCurrent();
            $table->text('ultimo_error')->nullable();

            // Contexto (para auditoría y para mostrar el estado en la ficha)
            $table->bigInteger('empresa_id')->nullable();
            $table->bigInteger('persona_id')->nullable();
            $table->bigInteger('solicitada_por')->nullable(); // usuario.id
            $table->string('referencia_tipo', 50)->nullable(); // p. ej. 'licencia', 'carga_nomina_fila' (fases 3 y 4)
            $table->bigInteger('referencia_id')->nullable();

            $table->dateTime('creada_en', 6)->useCurrent();
            $table->dateTime('actualizada_en', 6)->useCurrent();
            $table->dateTime('completada_en', 6)->nullable();

            $table->index(['estado', 'disponible_en']);
            $table->index(['referencia_tipo', 'referencia_id']);
            $table->foreign('empresa_id')->references('id')->on('empresa')->restrictOnDelete();
            $table->foreign('persona_id')->references('id')->on('persona')->restrictOnDelete();
            $table->foreign('solicitada_por')->references('id')->on('usuario')->nullOnDelete();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE operacion_systeme ADD CONSTRAINT operacion_systeme_tipo CHECK (tipo IN ("
                . "'buscar_o_crear_contacto','actualizar_contacto','asignar_etiqueta','quitar_etiqueta',"
                . "'crear_etiqueta','matricular','dar_de_baja_matricula','eliminar_contacto'))");
            DB::statement("ALTER TABLE operacion_systeme ADD CONSTRAINT operacion_systeme_estado CHECK (estado IN ('pendiente','en_proceso','completada','fallida','cancelada'))");
            DB::statement('ALTER TABLE operacion_systeme ADD CONSTRAINT operacion_systeme_intentos CHECK (intentos <= max_intentos)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('operacion_systeme');
    }
};
