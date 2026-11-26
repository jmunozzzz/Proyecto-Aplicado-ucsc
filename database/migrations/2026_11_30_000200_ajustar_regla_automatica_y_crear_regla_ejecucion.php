<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 6 — Motor de reglas automáticas.
 *
 * regla_automatica (vacía) gana:
 *  - evento: CONTACT_TAG_ADDED | CONTACT_TAG_REMOVED, para buscar las reglas de un evento con índice
 *    (la condición fina —qué etiqueta— sigue en `condicion` JSON);
 *  - creada_por, creada_en, actualizada_en (la columna `version` ya existe y sube con cada edición).
 *
 * regla_ejecucion (nueva): traza de cada vez que una regla coincide con un evento o se prueba
 * desde el panel: resultado, detalle de lo que hizo (solo ID), la versión de la regla aplicada y
 * el evento de origen. Solo se insertan filas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('regla_automatica', function (Blueprint $table) {
            $table->string('evento', 40)->default('CONTACT_TAG_ADDED')->after('nombre');
            $table->bigInteger('creada_por')->nullable()->after('version');
            $table->dateTime('creada_en', 6)->useCurrent()->after('creada_por');
            $table->dateTime('actualizada_en', 6)->useCurrent()->after('creada_en');

            $table->index(['evento', 'activa'], 'regla_automatica_evento_index');
            $table->foreign('creada_por', 'regla_automatica_creada_por_fk')->references('id')->on('usuario')->nullOnDelete();
        });

        Schema::create('regla_ejecucion', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('regla_id');
            $table->integer('regla_version');
            $table->bigInteger('evento_integracion_id')->nullable(); // null en una prueba desde el panel
            $table->bigInteger('persona_id')->nullable();
            $table->string('resultado', 20);                         // ejecutada | omitida | error | simulada
            $table->json('detalle')->nullable();                      // qué hizo o por qué no (solo ID)
            $table->bigInteger('probada_por')->nullable();           // usuario.id en una prueba
            $table->dateTime('ejecutada_en', 6)->useCurrent();

            $table->index(['regla_id', 'ejecutada_en'], 'regla_ejecucion_regla_index');
            $table->foreign('regla_id', 'regla_ejecucion_regla_fk')->references('id')->on('regla_automatica')->restrictOnDelete();
            $table->foreign('evento_integracion_id', 'regla_ejecucion_evento_fk')->references('id')->on('evento_integracion')->nullOnDelete();
            $table->foreign('persona_id', 'regla_ejecucion_persona_fk')->references('id')->on('persona')->nullOnDelete();
            $table->foreign('probada_por', 'regla_ejecucion_probada_por_fk')->references('id')->on('usuario')->nullOnDelete();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE regla_automatica ADD CONSTRAINT regla_automatica_evento CHECK (evento IN ('CONTACT_TAG_ADDED','CONTACT_TAG_REMOVED'))");
            DB::statement("ALTER TABLE regla_ejecucion ADD CONSTRAINT regla_ejecucion_resultado CHECK (resultado IN ('ejecutada','omitida','error','simulada'))");
            // Una ejecución real viene de un evento; una simulada, de una prueba de un usuario
            DB::statement("ALTER TABLE regla_ejecucion ADD CONSTRAINT regla_ejecucion_origen CHECK ("
                . "(resultado = 'simulada' AND probada_por IS NOT NULL) OR (resultado <> 'simulada' AND evento_integracion_id IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('regla_ejecucion');

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE regla_automatica DROP CONSTRAINT regla_automatica_evento');
        }
        Schema::table('regla_automatica', function (Blueprint $table) {
            $table->dropForeign('regla_automatica_creada_por_fk');
            $table->dropIndex('regla_automatica_evento_index');
            $table->dropColumn(['evento', 'creada_por', 'creada_en', 'actualizada_en']);
        });
    }
};
