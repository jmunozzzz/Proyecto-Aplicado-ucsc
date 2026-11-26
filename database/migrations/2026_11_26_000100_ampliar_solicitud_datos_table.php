<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2 — Ley 21.719: solicitudes de derechos de los titulares.
 *
 * - Tipos nuevos: oposicion, portabilidad y bloqueo (se suman a acceso, rectificacion,
 *   eliminacion y otra). El CHECK de `tipo` se reemplaza; los valores existentes siguen válidos.
 * - canal: por dónde llegó la solicitud.
 * - vence_en: plazo legal de respuesta, calculado por la aplicación al registrarla con los días de
 *   config/privacidad.php (para revisión del área legal).
 * - prorrogada_en / motivo_prorroga: prórroga única del plazo, con su justificación.
 * - identidad_verificada_en / _por / identidad_metodo: constancia de que se verificó la identidad
 *   del titular antes de entregar, corregir o eliminar datos.
 *
 * La tabla está vacía en la base local, así que las columnas nuevas no requieren relleno.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Idempotente: un primer intento (2026-11-26) alcanzó a crear las columnas, el índice y la FK
        // antes de fallar en el CHECK; se retoma sin duplicarlos.
        if (! Schema::hasColumn('solicitud_datos', 'canal')) {
            Schema::table('solicitud_datos', function (Blueprint $table) {
                $table->string('canal', 30)->default('correo')->after('tipo');
                $table->dateTime('vence_en', 6)->nullable()->after('fecha');
                $table->dateTime('prorrogada_en', 6)->nullable()->after('vence_en');
                $table->text('motivo_prorroga')->nullable()->after('prorrogada_en');
                $table->dateTime('identidad_verificada_en', 6)->nullable()->after('motivo_prorroga');
                $table->bigInteger('identidad_verificada_por')->nullable()->after('identidad_verificada_en');
                $table->string('identidad_metodo', 255)->nullable()->after('identidad_verificada_por');

                $table->index(['estado', 'vence_en'], 'solicitud_datos_estado_vence_index');
                $table->foreign('identidad_verificada_por', 'solicitud_datos_verificador_fk')
                    ->references('id')->on('usuario')->nullOnDelete();
            });
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            // El CHECK está escrito en la definición de la columna: MariaDB no lo deja borrar con
            // DROP CONSTRAINT, pero desaparece al redefinir la columna (mismo tipo y nulabilidad).
            DB::statement('ALTER TABLE solicitud_datos MODIFY tipo VARCHAR(255) NOT NULL');
            DB::statement("ALTER TABLE solicitud_datos ADD CONSTRAINT solicitud_datos_tipo CHECK (tipo IN ("
                . "'acceso','rectificacion','eliminacion','oposicion','portabilidad','bloqueo','otra'))");
            DB::statement("ALTER TABLE solicitud_datos ADD CONSTRAINT solicitud_datos_canal CHECK (canal IN ("
                . "'correo','formulario_web','presencial','telefono','carta','empresa_cliente','otro'))");
            // Una prórroga solo existe sobre un plazo ya calculado
            DB::statement('ALTER TABLE solicitud_datos ADD CONSTRAINT solicitud_datos_prorroga CHECK (prorrogada_en IS NULL OR vence_en IS NOT NULL)');
            // La verificación de identidad registra quién y cómo
            DB::statement('ALTER TABLE solicitud_datos ADD CONSTRAINT solicitud_datos_identidad CHECK ('
                . 'identidad_verificada_en IS NULL OR (identidad_verificada_por IS NOT NULL AND identidad_metodo IS NOT NULL))');
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE solicitud_datos DROP CONSTRAINT solicitud_datos_identidad');
            DB::statement('ALTER TABLE solicitud_datos DROP CONSTRAINT solicitud_datos_prorroga');
            DB::statement('ALTER TABLE solicitud_datos DROP CONSTRAINT solicitud_datos_canal');
            DB::statement('ALTER TABLE solicitud_datos DROP CONSTRAINT solicitud_datos_tipo');
            // Falla si ya hay solicitudes de oposición, portabilidad o bloqueo (se deben reclasificar antes)
            DB::statement("ALTER TABLE solicitud_datos MODIFY tipo VARCHAR(255) NOT NULL CHECK (tipo IN ('acceso','rectificacion','eliminacion','otra'))");
        }

        Schema::table('solicitud_datos', function (Blueprint $table) {
            $table->dropForeign('solicitud_datos_verificador_fk');
            $table->dropIndex('solicitud_datos_estado_vence_index');
            $table->dropColumn(['canal', 'vence_en', 'prorrogada_en', 'motivo_prorroga', 'identidad_verificada_en', 'identidad_verificada_por', 'identidad_metodo']);
        });
    }
};
