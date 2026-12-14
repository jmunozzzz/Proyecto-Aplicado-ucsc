<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de actividad: `detalle` guarda qué campos cambiaron (solo nombres de columna, nunca
 * los valores, para no copiar datos personales en la auditoría) y otros datos de contexto sin
 * datos personales. Índices para filtrar la pantalla por fecha y por recurso.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auditoria_acceso', function (Blueprint $table) {
            $table->json('detalle')->nullable()->after('registro_id');
            $table->index('ocurrido_en', 'auditoria_acceso_ocurrido_index');
            $table->index('recurso', 'auditoria_acceso_recurso_index');
        });
    }

    public function down(): void
    {
        Schema::table('auditoria_acceso', function (Blueprint $table) {
            $table->dropIndex('auditoria_acceso_ocurrido_index');
            $table->dropIndex('auditoria_acceso_recurso_index');
            $table->dropColumn('detalle');
        });
    }
};
