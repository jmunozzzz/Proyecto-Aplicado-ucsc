<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4 — Carga masiva de nóminas (CSV) de una empresa cliente.
 *
 * Flujo: previsualizada (archivo validado fila por fila, nada creado aún) → en_cola (confirmada)
 * → procesando → completada | completada_con_errores | fallida. Una vista previa que no se
 * confirma se puede descartar (descartada).
 *
 * - cupo_contrato_id: opcional. Con cupo, cada fila válida recibe una licencia de ese cupo; sin
 *   cupo, la carga solo registra o actualiza colaboradores y su vínculo laboral.
 * - archivo_hash (SHA-256): la aplicación rechaza volver a subir el mismo archivo para la misma
 *   empresa mientras la carga anterior no esté descartada o fallida.
 * - declaracion_*: la declaración de encargo de tratamiento (config/privacidad.php) que aceptó
 *   quien subió la planilla, con su versión y el texto exacto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carga_nomina', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('empresa_id');
            $table->bigInteger('cupo_contrato_id')->nullable();

            // Archivo
            $table->string('archivo_ruta', 500);        // disco local (privado), fuera de public/
            $table->string('nombre_original', 255);
            $table->char('archivo_hash', 64);           // SHA-256
            $table->unsignedInteger('tamano_bytes');
            $table->char('separador', 1);               // detectado: ; o ,

            // Declaración de encargo de tratamiento (Ley 21.719)
            $table->string('declaracion_version', 50);
            $table->text('declaracion_texto');
            $table->dateTime('declaracion_aceptada_en', 6);

            // Estado y totales
            $table->string('estado', 30)->default('previsualizada');
            $table->unsignedInteger('total_filas')->default(0);
            $table->unsignedInteger('filas_validas')->default(0);
            $table->unsignedInteger('filas_con_error')->default(0);
            $table->unsignedInteger('filas_procesadas')->default(0);
            $table->unsignedInteger('filas_fallidas')->default(0);
            $table->text('error_general')->nullable();

            // Quién y cuándo
            $table->bigInteger('subida_por')->nullable();      // usuario.id
            $table->bigInteger('confirmada_por')->nullable();  // usuario.id
            $table->dateTime('confirmada_en', 6)->nullable();
            $table->dateTime('procesada_en', 6)->nullable();
            $table->dateTime('creada_en', 6)->useCurrent();
            $table->dateTime('actualizada_en', 6)->useCurrent();

            $table->index(['empresa_id', 'archivo_hash'], 'carga_nomina_empresa_hash_index');
            $table->index(['empresa_id', 'creada_en'], 'carga_nomina_empresa_fecha_index');

            $table->foreign('empresa_id', 'carga_nomina_empresa_fk')->references('id')->on('empresa')->restrictOnDelete();
            $table->foreign('cupo_contrato_id', 'carga_nomina_cupo_fk')->references('id')->on('cupo_contrato')->restrictOnDelete();
            $table->foreign('subida_por', 'carga_nomina_subida_por_fk')->references('id')->on('usuario')->nullOnDelete();
            $table->foreign('confirmada_por', 'carga_nomina_confirmada_por_fk')->references('id')->on('usuario')->nullOnDelete();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE carga_nomina ADD CONSTRAINT carga_nomina_estado CHECK (estado IN ("
                . "'previsualizada','en_cola','procesando','completada','completada_con_errores','fallida','descartada'))");
            DB::statement("ALTER TABLE carga_nomina ADD CONSTRAINT carga_nomina_separador CHECK (separador IN (';', ','))");
            DB::statement('ALTER TABLE carga_nomina ADD CONSTRAINT carga_nomina_totales CHECK ('
                . 'filas_validas + filas_con_error <= total_filas AND filas_procesadas + filas_fallidas <= filas_validas)');
            // Confirmar exige quién y cuándo
            DB::statement("ALTER TABLE carga_nomina ADD CONSTRAINT carga_nomina_confirmacion CHECK ("
                . "estado IN ('previsualizada','descartada') OR (confirmada_en IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('carga_nomina');
    }
};
