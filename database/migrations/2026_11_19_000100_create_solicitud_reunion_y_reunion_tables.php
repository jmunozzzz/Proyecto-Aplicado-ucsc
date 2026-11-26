<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Agendamiento de reuniones con Jorge Vargas desde la landing.
 *
 * - solicitud_reunion: lo que el cliente envía en el formulario (origen «landing»), su estado y el
 *   seguimiento comercial (notas, resultado y próxima acción, separados de los datos del formulario).
 * - reunion: cada reserva de Calendly confirmada por webhook firmado. Una reprogramación crea una
 *   reserva nueva enlazada a la anterior.
 *
 * Las fechas se guardan en UTC (config app.timezone = UTC). Los ID siguen el esquema existente
 * (bigint con signo, como persona.id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitud_reunion', function (Blueprint $table) {
            $table->bigInteger('id', true);
            // Identificador público opaco (UUID v4 aleatorio): correlación con Calendly (utm_content) y consulta de estado
            $table->uuid('public_id')->unique();
            $table->string('origen')->default('landing');
            $table->string('estado')->default('solicitud_recibida');

            // Datos del formulario (el nombre completo se conserva tal como se escribió)
            $table->string('nombre_completo');
            $table->string('email');
            $table->string('empresa');
            $table->string('cargo');
            $table->string('tamano_organizacion');
            $table->text('desafio');

            // Vinculación con Persona (solo coincidencia única por correo; nunca se crea automáticamente)
            $table->bigInteger('persona_id')->nullable();
            $table->string('vinculacion_persona')->default('sin_coincidencia');

            // Seguimiento comercial
            $table->text('notas_reunion')->nullable();
            $table->string('resultado_comercial')->nullable();
            $table->text('proxima_accion')->nullable();
            $table->date('proxima_accion_fecha')->nullable();
            $table->unsignedBigInteger('seguimiento_actualizado_por')->nullable();
            $table->dateTime('seguimiento_actualizado_en', 6)->nullable();

            $table->dateTime('solicitado_en', 6)->useCurrent();
            $table->dateTime('actualizado_en', 6)->useCurrent();

            $table->foreign('persona_id')->references('id')->on('persona')->nullOnDelete();
            $table->index(['estado', 'solicitado_en']);
            $table->index('email');
        });

        Schema::create('reunion', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('solicitud_reunion_id')->nullable();
            $table->string('proveedor')->default('calendly');
            $table->string('estado');   // confirmada | cancelada | reprogramada

            // Identificadores externos de Calendly
            $table->string('id_externo_invitado', 512)->unique();   // payload.uri (invitee)
            $table->string('id_externo_evento', 512);               // payload.scheduled_event.uri
            $table->index('id_externo_evento');

            // Cómo se vinculó con la solicitud: utm_content verificado, conciliación por correo, heredada de la
            // reserva reprogramada, manual (panel) o pendiente de revisión.
            $table->string('correlacion')->default('pendiente_revision');

            // Invitado y responsable (anfitrión en Calendly)
            $table->string('invitado_nombre')->nullable();
            $table->string('invitado_email')->nullable();
            $table->string('invitado_zona_horaria')->nullable();
            $table->string('responsable_nombre')->nullable();
            $table->string('responsable_email')->nullable();
            $table->string('responsable_id_externo', 512)->nullable();

            // Horario (UTC) y videollamada
            $table->dateTime('inicio', 6);
            $table->dateTime('fin', 6);
            $table->string('enlace_videollamada', 2048)->nullable();
            $table->string('enlace_cancelar', 2048)->nullable();
            $table->string('enlace_reprogramar', 2048)->nullable();

            // Cancelación
            $table->dateTime('cancelada_en', 6)->nullable();
            $table->string('cancelada_por_tipo')->nullable();   // host | invitee
            $table->text('motivo_cancelacion')->nullable();

            // Reprogramación: enlaces a la reserva anterior y a la nueva (por URI, aunque lleguen fuera de orden)
            $table->bigInteger('reprogramada_desde_id')->nullable();
            $table->string('reprogramada_desde_invitado', 512)->nullable();
            $table->string('reprogramada_a_invitado', 512)->nullable();

            // created_at del último evento aplicado (Calendly no garantiza el orden de entrega)
            $table->dateTime('ultimo_evento_en', 6)->nullable();
            $table->dateTime('registrada_en', 6)->useCurrent();
            $table->dateTime('actualizado_en', 6)->useCurrent();

            $table->foreign('solicitud_reunion_id')->references('id')->on('solicitud_reunion')->nullOnDelete();
            $table->foreign('reprogramada_desde_id')->references('id')->on('reunion')->nullOnDelete();
            $table->index(['estado', 'inicio']);
            $table->index('reprogramada_a_invitado');
            $table->index('reprogramada_desde_invitado');
        });

        // Restricciones de dominio, como en el resto del esquema (solo MariaDB/MySQL)
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE solicitud_reunion ADD CONSTRAINT solicitud_reunion_estado CHECK (estado IN ('solicitud_recibida','reunion_confirmada','cancelada','reprogramada'))");
            DB::statement("ALTER TABLE solicitud_reunion ADD CONSTRAINT solicitud_reunion_vinculacion CHECK (vinculacion_persona IN ('vinculada','sin_coincidencia','conflicto'))");
            DB::statement("ALTER TABLE solicitud_reunion ADD CONSTRAINT solicitud_reunion_resultado CHECK (resultado_comercial IS NULL OR resultado_comercial IN ('pendiente','interesado','propuesta_enviada','ganado','perdido','no_asistio','sin_interes'))");
            DB::statement("ALTER TABLE solicitud_reunion ADD CONSTRAINT solicitud_reunion_email CHECK (email = LOWER(TRIM(email)))");
            DB::statement("ALTER TABLE reunion ADD CONSTRAINT reunion_estado CHECK (estado IN ('confirmada','cancelada','reprogramada'))");
            DB::statement("ALTER TABLE reunion ADD CONSTRAINT reunion_correlacion CHECK (correlacion IN ('utm_content','conciliacion_email','reprogramacion','manual','pendiente_revision','ambigua'))");
            DB::statement('ALTER TABLE reunion ADD CONSTRAINT reunion_horario CHECK (fin > inicio)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reunion');
        Schema::dropIfExists('solicitud_reunion');
    }
};
