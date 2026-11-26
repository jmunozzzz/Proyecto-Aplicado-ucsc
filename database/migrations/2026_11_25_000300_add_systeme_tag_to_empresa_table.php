<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1 — Vinculación de la empresa con Systeme.io mediante una etiqueta corporativa
 * (la API pública no expone subcuentas). La etiqueta se busca o crea vía API
 * (GET /api/tags?query= · POST /api/tags) y se asigna a los colaboradores en la carga de nóminas.
 * `id_systeme_subcuenta` se mantiene como dato manual.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresa', function (Blueprint $table) {
            $table->string('systeme_tag_id', 64)->nullable()->unique()->after('id_systeme_subcuenta');
            $table->string('systeme_tag_nombre', 255)->nullable()->after('systeme_tag_id');
            $table->dateTime('systeme_vinculada_en', 6)->nullable()->after('systeme_tag_nombre');
        });
    }

    public function down(): void
    {
        Schema::table('empresa', function (Blueprint $table) {
            $table->dropUnique(['systeme_tag_id']);
            $table->dropColumn(['systeme_tag_id', 'systeme_tag_nombre', 'systeme_vinculada_en']);
        });
    }
};
