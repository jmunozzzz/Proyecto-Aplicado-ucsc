<?php

namespace Tests\Unit;

use App\Support\ErroresSinDatos;
use App\Support\Fecha;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use PDOException;
use Tests\TestCase;

class FechaYErroresTest extends TestCase
{
    public function test_muestra_la_hora_de_chile_y_filtra_por_dias_de_chile(): void
    {
        // 16/12/2026 17:30 UTC = 14:30 en Chile (verano, UTC−3)
        $this->assertSame('16/12/2026 14:30', Fecha::hora('2026-12-16 17:30:00'));
        $this->assertSame('16/12/2026 14:30', Carbon::parse('2026-12-16 17:30:00', 'UTC')->local()->format('d/m/Y H:i'));
        $this->assertSame('—', Fecha::hora(null));

        // El día 16 en Chile va de 03:00 UTC del 16 a 03:00 UTC del 17
        $this->assertSame('2026-12-16 03:00:00', Fecha::inicioDia('2026-12-16')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-17 03:00:00', Fecha::finDia('2026-12-16')->format('Y-m-d H:i:s'));
        $this->assertNull(Fecha::inicioDia('16-12-2026'));
    }

    public function test_el_error_de_base_de_datos_no_lleva_los_valores(): void
    {
        $e = new QueryException('mysql', 'insert into persona (email) values (?)', ['ana@ejemplo.cl'], new PDOException('SQLSTATE[23000]'));
        $e->errorInfo = ['23000', 1062, "Duplicate entry 'ana@ejemplo.cl' for key 'persona_email_unique'"];

        $this->assertSame("Duplicate entry '?' for key '?'", ErroresSinDatos::mensaje($e));
    }
}
