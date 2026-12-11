<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etiquetas de Systeme.io que identifican el acceso a un curso (p. ej. la etiqueta de compra).
 * Al quitar el acceso directo de una persona desde Gestión de accesos se le quitan estas etiquetas
 * además de dar de baja la matrícula, para que ninguna automatización de Systeme.io lo devuelva.
 * Lista JSON de nombres; se edita en la ficha del programa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programa', function (Blueprint $table) {
            $table->json('systeme_etiquetas_acceso')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('programa', function (Blueprint $table) {
            $table->dropColumn('systeme_etiquetas_acceso');
        });
    }
};
