<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 6 — Auditoría de acciones automáticas.
 *
 * Hoy `auditoria_acceso.usuario_id` es obligatorio, pero las reglas automáticas, el envío de
 * reportes programados y los webhooks actúan sin un usuario. Se agrega `origen`
 * (usuario | sistema) y usuario_id pasa a opcional SOLO para el origen «sistema».
 * Las filas existentes quedan como origen «usuario» (valor por defecto).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auditoria_acceso', function (Blueprint $table) {
            $table->string('origen', 20)->default('usuario')->after('id');
            $table->bigInteger('usuario_id')->nullable()->change();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE auditoria_acceso ADD CONSTRAINT auditoria_acceso_origen CHECK (origen IN ('usuario','sistema'))");
            // Una acción de un usuario siempre identifica al usuario
            DB::statement("ALTER TABLE auditoria_acceso ADD CONSTRAINT auditoria_acceso_actor CHECK (origen = 'sistema' OR usuario_id IS NOT NULL)");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE auditoria_acceso DROP CONSTRAINT auditoria_acceso_actor');
            DB::statement('ALTER TABLE auditoria_acceso DROP CONSTRAINT auditoria_acceso_origen');
        }

        // Falla si ya hay registros de origen «sistema» sin usuario (se deben borrar o reasignar antes)
        Schema::table('auditoria_acceso', function (Blueprint $table) {
            $table->bigInteger('usuario_id')->nullable(false)->change();
            $table->dropColumn('origen');
        });
    }
};
