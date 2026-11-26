<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2 — Ley 21.719: base legal de cada tratamiento registrado en `consentimiento`.
 *
 * La tabla ya guarda finalidad, versión y texto aceptado, fecha, medio y evidencia. Se agrega:
 * - base_legal: consentimiento del titular (alumno individual) o encargo de la empresa cliente
 *   (carga de nóminas B2B: la empresa es responsable y NeuroManagement trata los datos por su
 *   encargo), además de ejecución de contrato u obligación legal.
 * - empresa_id: la empresa que hizo el encargo; obligatoria cuando la base es «encargo_empresa».
 *
 * Los textos y versiones vigentes se definen en config/privacidad.php. La tabla está vacía en la
 * base local; el valor por defecto conserva el significado actual («consentimiento»).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consentimiento', function (Blueprint $table) {
            $table->string('base_legal', 30)->default('consentimiento')->after('finalidad');
            $table->bigInteger('empresa_id')->nullable()->after('base_legal');

            $table->index('empresa_id', 'consentimiento_empresa_index');
            $table->foreign('empresa_id', 'consentimiento_empresa_fk')->references('id')->on('empresa')->restrictOnDelete();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE consentimiento ADD CONSTRAINT consentimiento_base_legal CHECK (base_legal IN ("
                . "'consentimiento','encargo_empresa','ejecucion_contrato','obligacion_legal'))");
            DB::statement("ALTER TABLE consentimiento ADD CONSTRAINT consentimiento_encargo_empresa CHECK (base_legal <> 'encargo_empresa' OR empresa_id IS NOT NULL)");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE consentimiento DROP CONSTRAINT consentimiento_encargo_empresa');
            DB::statement('ALTER TABLE consentimiento DROP CONSTRAINT consentimiento_base_legal');
        }

        Schema::table('consentimiento', function (Blueprint $table) {
            $table->dropForeign('consentimiento_empresa_fk');
            $table->dropIndex('consentimiento_empresa_index');
            $table->dropColumn(['base_legal', 'empresa_id']);
        });
    }
};
