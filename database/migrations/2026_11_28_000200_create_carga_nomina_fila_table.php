<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4 — Filas de una carga de nómina.
 *
 * Se guardan en la vista previa (antes de crear nada): los datos tal como venían (datos_crudos),
 * los normalizados (RUT sin puntos, correo en minúsculas, fecha ISO…), el resultado de la
 * validación con sus errores y avisos, y si la persona ya existe. Al procesar se completan
 * persona_id, licencia_id, el vínculo laboral y la operación de matrícula en Systeme.io.
 *
 * Contienen datos personales: la anonimización (Ley 21.719) también los reemplaza.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carga_nomina_fila', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('carga_nomina_id');
            $table->unsignedInteger('numero_fila');     // línea del CSV (el encabezado es la 1)
            $table->json('datos_crudos');

            // Datos normalizados
            $table->string('rut', 12)->nullable();      // 12345678-K
            $table->string('nombres', 255)->nullable();
            $table->string('apellidos', 255)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('telefono', 50)->nullable();
            $table->string('cargo', 255)->nullable();
            $table->string('area', 255)->nullable();
            $table->string('nivel_jerarquico', 20)->nullable();
            $table->string('centro_costo', 255)->nullable();
            $table->date('fecha_inicio')->nullable();

            // Validación (vista previa)
            $table->string('estado_validacion', 20);    // valida | con_error
            $table->json('errores')->nullable();        // [{campo, mensaje}]
            $table->json('avisos')->nullable();         // p. ej. persona existente, ya tiene licencia
            $table->bigInteger('persona_existente_id')->nullable();
            $table->string('accion_persona', 20)->nullable(); // crear | actualizar

            // Procesamiento
            $table->string('estado_proceso', 20)->default('pendiente');
            $table->text('error_proceso')->nullable();
            $table->bigInteger('persona_id')->nullable();
            $table->bigInteger('historial_laboral_id')->nullable();
            $table->bigInteger('licencia_id')->nullable();
            $table->bigInteger('operacion_systeme_id')->nullable(); // matrícula en Systeme.io
            $table->dateTime('procesada_en', 6)->nullable();

            $table->unique(['carga_nomina_id', 'numero_fila'], 'carga_nomina_fila_numero_unique');
            $table->index(['carga_nomina_id', 'estado_validacion'], 'carga_nomina_fila_validacion_index');
            $table->index('persona_id', 'carga_nomina_fila_persona_index');

            $table->foreign('carga_nomina_id', 'carga_nomina_fila_carga_fk')->references('id')->on('carga_nomina')->restrictOnDelete();
            $table->foreign('persona_existente_id', 'carga_nomina_fila_existente_fk')->references('id')->on('persona')->nullOnDelete();
            $table->foreign('persona_id', 'carga_nomina_fila_persona_fk')->references('id')->on('persona')->restrictOnDelete();
            $table->foreign('historial_laboral_id', 'carga_nomina_fila_vinculo_fk')->references('id')->on('historial_laboral')->nullOnDelete();
            $table->foreign('licencia_id', 'carga_nomina_fila_licencia_fk')->references('id')->on('licencia')->nullOnDelete();
            $table->foreign('operacion_systeme_id', 'carga_nomina_fila_operacion_fk')->references('id')->on('operacion_systeme')->nullOnDelete();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE carga_nomina_fila ADD CONSTRAINT carga_nomina_fila_validacion CHECK (estado_validacion IN ('valida','con_error'))");
            DB::statement("ALTER TABLE carga_nomina_fila ADD CONSTRAINT carga_nomina_fila_proceso CHECK (estado_proceso IN ('pendiente','procesada','omitida','fallida'))");
            DB::statement("ALTER TABLE carga_nomina_fila ADD CONSTRAINT carga_nomina_fila_accion CHECK (accion_persona IS NULL OR accion_persona IN ('crear','actualizar'))");
            DB::statement("ALTER TABLE carga_nomina_fila ADD CONSTRAINT carga_nomina_fila_nivel CHECK ("
                . "nivel_jerarquico IS NULL OR nivel_jerarquico IN ('operativo','supervisor','jefatura','subgerencia','gerencia'))");
            DB::statement("ALTER TABLE carga_nomina_fila ADD CONSTRAINT carga_nomina_fila_rut CHECK (rut IS NULL OR rut REGEXP '^[0-9]{7,8}-[0-9K]$')");
            DB::statement('ALTER TABLE carga_nomina_fila ADD CONSTRAINT carga_nomina_fila_email CHECK (email IS NULL OR email = LOWER(TRIM(email)))');
            // Una fila con errores nunca se procesa; una procesada tiene persona
            DB::statement("ALTER TABLE carga_nomina_fila ADD CONSTRAINT carga_nomina_fila_coherencia CHECK ("
                . "(estado_validacion = 'valida' OR estado_proceso IN ('pendiente','omitida')) AND (estado_proceso <> 'procesada' OR persona_id IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('carga_nomina_fila');
    }
};
