<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de accesos (fase 3): altas y bajas de matrícula detectadas en la sincronización con Systeme.io.
 *
 * Los cambios hechos desde la App NM ya tienen su historial (acceso_movimiento, licencia_movimiento y la
 * cola operacion_systeme); aquí quedan solo los que se hicieron directamente en Systeme.io:
 * - alta: matrícula nueva (fecha = fecha_matricula de Systeme.io) o reactivada.
 * - baja: matrícula que pasó a inactiva. Systeme.io no informa cuándo: la fecha es la de la
 *   sincronización que la detectó (fecha_aproximada = true).
 * Una alta o baja que ya explica una operación completada de la cola no se registra (sería un eco).
 * Solo se insertan filas; no se editan ni borran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acceso_evento_sync', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('inscripcion_systeme_id')->nullable();
            $table->bigInteger('persona_id')->nullable();
            $table->bigInteger('programa_id')->nullable();
            $table->string('accion', 10);
            $table->boolean('fecha_aproximada')->default(false);
            $table->dateTime('ocurrido_en', 6);
            $table->dateTime('detectado_en', 6)->useCurrent();

            $table->index('ocurrido_en', 'acceso_evento_sync_ocurrido_index');
            $table->index(['persona_id', 'programa_id'], 'acceso_evento_sync_persona_programa_index');
            $table->index('inscripcion_systeme_id', 'acceso_evento_sync_inscripcion_index');

            $table->foreign('inscripcion_systeme_id', 'acceso_evento_sync_inscripcion_fk')->references('id')->on('inscripcion_systeme')->nullOnDelete();
            $table->foreign('persona_id', 'acceso_evento_sync_persona_fk')->references('id')->on('persona')->nullOnDelete();
            $table->foreign('programa_id', 'acceso_evento_sync_programa_fk')->references('id')->on('programa')->nullOnDelete();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE acceso_evento_sync ADD CONSTRAINT acceso_evento_sync_accion CHECK (accion IN ('alta','baja'))");
        }

        $this->registrarMatriculasExistentes();
    }

    /**
     * Punto de partida: una alta por cada matrícula ya sincronizada y una baja aproximada por cada una
     * inactiva, salvo las que explica una operación completada de la cola.
     */
    private function registrarMatriculasExistentes(): void
    {
        if (! Schema::hasTable('inscripcion_systeme') || ! Schema::hasTable('operacion_systeme')) {
            return;
        }

        $explicadas = fn (string $tipo) => DB::table('operacion_systeme')
            ->where('tipo', $tipo)->where('estado', 'completada')->whereNotNull('respuesta')
            ->pluck('respuesta')
            ->map(fn ($r) => (string) (json_decode((string) $r, true)['enrollment_id'] ?? ''))
            ->filter()->flip();

        $altasExplicadas = $explicadas('matricular');
        $bajasExplicadas = $explicadas('dar_de_baja_matricula');
        $ahora = now();

        DB::table('inscripcion_systeme')->orderBy('id')
            ->select(['id', 'id_systeme_inscripcion', 'persona_id', 'programa_id', 'systeme_activo', 'fecha_matricula', 'primera_sincronizacion_en', 'sincronizado_en'])
            ->chunk(500, function ($filas) use ($altasExplicadas, $bajasExplicadas, $ahora) {
                $eventos = [];
                foreach ($filas as $f) {
                    $base = ['inscripcion_systeme_id' => $f->id, 'persona_id' => $f->persona_id, 'programa_id' => $f->programa_id, 'detectado_en' => $ahora];
                    $clave = (string) $f->id_systeme_inscripcion;

                    if (! isset($altasExplicadas[$clave])) {
                        $eventos[] = $base + ['accion' => 'alta', 'fecha_aproximada' => $f->fecha_matricula === null,
                            'ocurrido_en' => $f->fecha_matricula ?? $f->primera_sincronizacion_en ?? $f->sincronizado_en ?? $ahora];
                    }
                    if (! $f->systeme_activo && ! isset($bajasExplicadas[$clave])) {
                        $eventos[] = $base + ['accion' => 'baja', 'fecha_aproximada' => true, 'ocurrido_en' => $f->sincronizado_en ?? $ahora];
                    }
                }
                if ($eventos !== []) {
                    DB::table('acceso_evento_sync')->insert($eventos);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('acceso_evento_sync');
    }
};
