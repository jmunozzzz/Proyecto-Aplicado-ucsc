<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5 — Acceso de contactos de la empresa al Portal de RRHH.
 *
 * - usuario_id: la cuenta de dominio (`usuario`) del contacto, con rol «rrhh» fijo a la
 *   empresa del contacto (usuario_rol.empresa_id). Única: una cuenta representa a un solo
 *   contacto, y por lo tanto a una sola empresa.
 * - portal_invitado_en: última invitación enviada (enlace firmado con vencimiento y token de un
 *   solo uso, guardado con hash en password_reset_tokens).
 * - portal_activado_en: cuándo el contacto creó su contraseña.
 *
 * La tabla no tiene datos que mover; las columnas nuevas son opcionales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacto_empresa', function (Blueprint $table) {
            $table->bigInteger('usuario_id')->nullable()->after('activo');
            $table->dateTime('portal_invitado_en', 6)->nullable()->after('usuario_id');
            $table->dateTime('portal_activado_en', 6)->nullable()->after('portal_invitado_en');

            $table->unique('usuario_id', 'contacto_empresa_usuario_unique');
            $table->foreign('usuario_id', 'contacto_empresa_usuario_fk')->references('id')->on('usuario')->restrictOnDelete();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            // Activado implica invitado y con cuenta
            DB::statement('ALTER TABLE contacto_empresa ADD CONSTRAINT contacto_empresa_portal CHECK ('
                . 'portal_activado_en IS NULL OR (usuario_id IS NOT NULL AND portal_invitado_en IS NOT NULL))');
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE contacto_empresa DROP CONSTRAINT contacto_empresa_portal');
        }

        Schema::table('contacto_empresa', function (Blueprint $table) {
            $table->dropForeign('contacto_empresa_usuario_fk');
            $table->dropUnique('contacto_empresa_usuario_unique');
            $table->dropColumn(['usuario_id', 'portal_invitado_en', 'portal_activado_en']);
        });
    }
};
