<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2 — Ley 21.719: estado de privacidad de la persona.
 *
 * - anonimizada_en: la persona ejerció la eliminación (o terminó su ciclo) y sus datos
 *   identificatorios se reemplazaron. Como todas las referencias a `persona` son RESTRICT, la fila
 *   se conserva para no romper inscripciones, ventas ni métricas agregadas.
 * - bloqueada_en: bloqueo temporal del tratamiento (derecho de bloqueo) mientras se resuelve una
 *   solicitud; la aplicación no envía sus datos a terceros (Systeme.io) ni la incluye en campañas.
 *
 * El CHECK garantiza que una persona anonimizada ya no conserve su vínculo con Systeme.io.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('persona', function (Blueprint $table) {
            $table->dateTime('anonimizada_en', 6)->nullable()->after('creado_en');
            $table->dateTime('bloqueada_en', 6)->nullable()->after('anonimizada_en');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE persona ADD CONSTRAINT persona_anonimizada_sin_systeme CHECK (anonimizada_en IS NULL OR id_systeme_contacto IS NULL)');
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE persona DROP CONSTRAINT persona_anonimizada_sin_systeme');
        }

        Schema::table('persona', function (Blueprint $table) {
            $table->dropColumn(['anonimizada_en', 'bloqueada_en']);
        });
    }
};
