<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recordatorio único de la evaluación: se envía a los 3 días del enlace si la persona no ha enviado
 * sus respuestas (comando evaluaciones:recordar). Esta marca evita enviarlo dos veces.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cuestionario_intento', function (Blueprint $table) {
            $table->dateTime('recordatorio_enviado_en', 6)->nullable()->after('correo_enviado_en');
        });
    }

    public function down(): void
    {
        Schema::table('cuestionario_intento', function (Blueprint $table) {
            $table->dropColumn('recordatorio_enviado_en');
        });
    }
};
