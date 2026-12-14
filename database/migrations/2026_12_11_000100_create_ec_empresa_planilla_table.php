<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Asociación entre el texto libre «Empresa» de los formularios de Evolución Consciente (normalizado:
 * minúsculas, sin tildes ni espacios de más) y la empresa cliente de App NM. La define un
 * administrador en «Evaluaciones EC → Datos y sincronización» y decide qué resultados ve cada
 * empresa en su portal (además de los de sus colaboradores vinculados por correo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ec_empresa_planilla', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->string('clave', 255);          // PanelEjecutivoEc::claveEmpresa()
            $table->bigInteger('empresa_id');
            $table->dateTime('creado_en', 6)->useCurrent();
            $table->dateTime('actualizado_en', 6)->useCurrent();

            $table->unique('clave', 'ec_empresa_planilla_clave_unique');
            $table->index('empresa_id', 'ec_empresa_planilla_empresa_index');
            $table->foreign('empresa_id', 'ec_empresa_planilla_empresa_fk')->references('id')->on('empresa')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ec_empresa_planilla');
    }
};
