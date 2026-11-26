<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Cohortes.
 *
 * - Ciclo de vida: los estados pasan de planificada / en_curso / cerrada a
 *   planificada / activa / finalizada / cancelada. Las filas existentes se convierten
 *   (en_curso → activa, cerrada → finalizada).
 * - `codigo`: identificador corto y único de la edición (p. ej. «EC-2027-01»), opcional.
 *
 * La tabla `cohorte` es del esquema base (no la crea una migración): si no existe, no se hace nada.
 */
return new class extends Migration
{
    private const NUEVOS = "'planificada','activa','finalizada','cancelada'";
    private const ANTERIORES = "'planificada','en_curso','cerrada'";

    public function up(): void
    {
        if (! Schema::hasTable('cohorte')) {
            return;
        }

        if (! Schema::hasColumn('cohorte', 'codigo')) {
            Schema::table('cohorte', function (Blueprint $table) {
                $table->string('codigo', 50)->nullable()->after('nombre');
                $table->unique('codigo', 'cohorte_codigo_unique');
            });
        }

        $mysql = $this->esMysql();
        if ($mysql) {
            foreach ($this->restriccionesDeEstado('en_curso') as $nombre) {
                $this->quitarRestriccion($nombre);
            }
        }

        DB::table('cohorte')->where('estado', 'en_curso')->update(['estado' => 'activa']);
        DB::table('cohorte')->where('estado', 'cerrada')->update(['estado' => 'finalizada']);

        if ($mysql) {
            DB::statement('ALTER TABLE cohorte ADD CONSTRAINT cohorte_estado CHECK (estado IN (' . self::NUEVOS . '))');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('cohorte')) {
            return;
        }

        $mysql = $this->esMysql();
        if ($mysql) {
            DB::statement('ALTER TABLE cohorte DROP CONSTRAINT cohorte_estado');
        }

        DB::table('cohorte')->where('estado', 'activa')->update(['estado' => 'en_curso']);
        DB::table('cohorte')->whereIn('estado', ['finalizada', 'cancelada'])->update(['estado' => 'cerrada']);

        if ($mysql) {
            DB::statement('ALTER TABLE cohorte ADD CONSTRAINT estado CHECK (estado IN (' . self::ANTERIORES . '))');
        }

        if (Schema::hasColumn('cohorte', 'codigo')) {
            Schema::table('cohorte', function (Blueprint $table) {
                $table->dropUnique('cohorte_codigo_unique');
                $table->dropColumn('codigo');
            });
        }
    }

    /**
     * MySQL 8 convierte los CHECK de columna en restricciones de tabla (se quitan con DROP CHECK /
     * DROP CONSTRAINT). En MariaDB un CHECK escrito junto a la columna es parte de su definición y
     * DROP CONSTRAINT falla (error 1091): se quita redefiniendo la columna sin el CHECK.
     */
    private function quitarRestriccion(string $nombre): void
    {
        try {
            DB::statement("ALTER TABLE cohorte DROP CONSTRAINT `{$nombre}`");
        } catch (\Illuminate\Database\QueryException $e) {
            if (! str_contains($e->getMessage(), '1091')) {
                throw $e;
            }
            DB::statement("ALTER TABLE cohorte MODIFY `estado` VARCHAR(255) NOT NULL DEFAULT 'planificada'");
        }
    }

    private function esMysql(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    /**
     * Nombres de las restricciones CHECK de `cohorte` cuyo texto menciona el valor indicado.
     * MariaDB nombra las restricciones de columna como la columna («estado») y MySQL 8 como
     * «cohorte_chk_N», por eso se buscan por su contenido.
     *
     * @return list<string>
     */
    private function restriccionesDeEstado(string $valor): array
    {
        return collect(DB::select(
            "SELECT DISTINCT tc.CONSTRAINT_NAME AS nombre
               FROM information_schema.TABLE_CONSTRAINTS tc
               JOIN information_schema.CHECK_CONSTRAINTS cc
                 ON cc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
              WHERE tc.TABLE_SCHEMA = DATABASE() AND tc.TABLE_NAME = 'cohorte' AND tc.CONSTRAINT_TYPE = 'CHECK'
                AND cc.CHECK_CLAUSE LIKE ?",
            ['%' . $valor . '%'],
        ))->pluck('nombre')->all();
    }
};
