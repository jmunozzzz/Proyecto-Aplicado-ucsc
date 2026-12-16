<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Hasta el 16-dic-2026 la conexión MySQL usaba la zona del servidor (SYSTEM) mientras la app escribía en UTC.
 * Desde entonces la conexión va en UTC (config database: timezone +00:00). Esta migración arregla lo antiguo:
 *
 * 1. DATETIME con DEFAULT CURRENT_TIMESTAMP(6) que puso MySQL: quedaron en hora del servidor. Se reconocen
 *    por los microsegundos (la app guarda siempre «.000000»). Se pasan de la zona del servidor a UTC.
 * 2. TIMESTAMP (users, failed_jobs…): MySQL los guardó interpretando el texto UTC de la app como hora del
 *    servidor. Se releen en la zona del servidor y se vuelven a escribir en UTC, con el mismo texto.
 *
 * Si el servidor ya estaba en UTC no hay nada que corregir y no hace nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::statement("SET time_zone = 'SYSTEM'");
        $desfase = (int) DB::selectOne('SELECT TIMESTAMPDIFF(MINUTE, UTC_TIMESTAMP(), NOW()) AS m')->m;
        $zonaServidor = (string) DB::selectOne('SELECT @@system_time_zone AS z')->z;

        if ($desfase === 0) {
            DB::statement("SET time_zone = '+00:00'");

            return;
        }

        // Zona del servidor con sus cambios de horario si PHP la reconoce (America/Santiago); si no, desfase fijo
        $zona = in_array($zonaServidor, timezone_identifiers_list(), true)
            ? $zonaServidor
            : sprintf('%+03d:%02d', intdiv($desfase, 60), abs($desfase % 60));

        // 2. TIMESTAMP: leer en la zona del servidor (antes de cambiar la sesión)
        $timestamps = [];
        foreach ($this->columnas("c.data_type = 'timestamp'") as $col) {
            $filas = DB::table($col->t)->whereNotNull($col->c)->get();
            foreach ($filas as $fila) {
                $timestamps[] = [$col->t, $col->c, (array) $fila, $fila->{$col->c}];
            }
        }

        DB::statement("SET time_zone = '+00:00'");

        DB::transaction(function () use ($timestamps, $zona) {
            foreach ($timestamps as [$tabla, $columna, $fila, $texto]) {
                DB::table($tabla)->where($this->clave($tabla, $fila))->update([$columna => $texto]);
            }

            // 1. DATETIME puestos por MySQL (con microsegundos)
            foreach ($this->columnas("c.data_type = 'datetime' AND c.column_default LIKE '%current_timestamp%'") as $col) {
                $filas = DB::table($col->t)->whereNotNull($col->c)->whereRaw("MICROSECOND(`{$col->c}`) <> 0")->get();
                foreach ($filas as $fila) {
                    $utc = Carbon::parse($fila->{$col->c}, $zona)->utc()->format('Y-m-d H:i:s.u');
                    DB::table($col->t)->where($this->clave($col->t, (array) $fila))->update([$col->c => $utc]);
                }
            }
        });
    }

    public function down(): void
    {
        // Corrección de datos: no se deshace.
    }

    /** @return list<object{t: string, c: string}> */
    private function columnas(string $condicion): array
    {
        return DB::select("
            SELECT c.table_name AS t, c.column_name AS c
            FROM information_schema.columns c
            JOIN information_schema.tables tb ON tb.table_schema = c.table_schema AND tb.table_name = c.table_name AND tb.table_type = 'BASE TABLE'
            WHERE c.table_schema = DATABASE() AND {$condicion}
        ");
    }

    /** Clave primaria de la fila (o todas sus columnas si la tabla no tiene). */
    private function clave(string $tabla, array $fila): array
    {
        $pk = array_map(fn ($r) => $r->c, DB::select("
            SELECT column_name AS c FROM information_schema.key_column_usage
            WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = 'PRIMARY'
        ", [$tabla]));

        return array_intersect_key($fila, array_flip($pk ?: array_keys($fila)));
    }
};
