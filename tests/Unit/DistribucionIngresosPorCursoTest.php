<?php

namespace Tests\Unit;

use App\Services\Ventas\DistribucionIngresosPorCurso as Distribucion;
use PHPUnit\Framework\TestCase;

/**
 * Reparto proporcional de un pago entre los cursos de su venta (sin base de datos).
 */
class DistribucionIngresosPorCursoTest extends TestCase
{
    private function repartir(string $monto, string $moneda, array $lineas): array
    {
        $filas = array_map(fn ($l) => ['programa_id' => $l[0], 'importe' => $l[1]], $lineas);

        return (new Distribucion())->repartir($monto, $moneda, $filas);
    }

    private function suma(array $partes): string
    {
        return array_reduce($partes, fn ($acc, $p) => bcadd($acc, $p, 2), '0.00');
    }

    public function test_venta_de_un_curso_recibe_el_pago_completo(): void
    {
        $this->assertSame(['7' => '150000.00'], $this->repartir('150000.00', 'CLP', [[7, '150000.00']]));
        // Un pago parcial también va completo al único curso
        $this->assertSame(['7' => '50000.00'], $this->repartir('50000.00', 'CLP', [[7, '150000.00']]));
    }

    public function test_varios_cursos_se_reparten_en_proporcion_al_importe_de_las_lineas(): void
    {
        // 100.000 y 50.000 → 2/3 y 1/3
        $this->assertSame(['7' => '100000.00', '9' => '50000.00'], $this->repartir('150000.00', 'CLP', [[7, '100000.00'], [9, '50000.00']]));
        // Pago parcial con la misma proporción
        $this->assertSame(['7' => '20000.00', '9' => '10000.00'], $this->repartir('30000.00', 'CLP', [[7, '100000.00'], [9, '50000.00']]));
        // Varias líneas del mismo curso se suman antes de repartir
        $this->assertSame(['7' => '75.00', '9' => '25.00'], $this->repartir('100.00', 'USD', [[7, '10.00'], [9, '10.00'], [7, '20.00']]));
    }

    public function test_el_residuo_va_al_mayor_resto_y_respeta_los_decimales_de_la_moneda(): void
    {
        // 10.000 CLP en 2/3 y 1/3 → 6.666,67 y 3.333,33: en pesos enteros, 6.667 y 3.333
        $this->assertSame(['7' => '6667.00', '9' => '3333.00'], $this->repartir('10000', 'CLP', [[7, '100000.00'], [9, '50000.00']]));
        // 10,00 USD en 2/3 y 1/3 → centavos: 6,67 y 3,33
        $this->assertSame(['7' => '6.67', '9' => '3.33'], $this->repartir('10.00', 'USD', [[7, '100.00'], [9, '50.00']]));
    }

    public function test_empate_de_restos_se_resuelve_de_forma_fija_por_id_de_programa(): void
    {
        $esperado = ['3' => '34.00', '5' => '33.00', '8' => '33.00'];
        $this->assertSame($esperado, $this->repartir('100', 'CLP', [[3, '10.00'], [5, '10.00'], [8, '10.00']]));

        // El orden de las líneas no cambia el resultado
        $invertido = $this->repartir('100', 'CLP', [[8, '10.00'], [5, '10.00'], [3, '10.00']]);
        ksort($invertido);
        $this->assertSame($esperado, $invertido);

        // USD: 33,34 + 33,33 + 33,33
        $usd = $this->repartir('100.00', 'USD', [[8, '1.00'], [3, '1.00'], [5, '1.00']]);
        $this->assertSame('33.34', $usd['3']);
        $this->assertSame('33.33', $usd['5']);
        $this->assertSame('33.33', $usd['8']);
    }

    public function test_lineas_sin_programa_se_incluyen_y_van_a_sin_curso_identificado(): void
    {
        $this->assertSame(
            ['7' => '60.00', Distribucion::SIN_CURSO => '40.00'],
            $this->repartir('100.00', 'USD', [[7, '60.00'], [null, '40.00']])
        );
        // Ante un empate, «Sin curso identificado» queda al final del desempate
        $partes = $this->repartir('1.00', 'USD', [[null, '1.00'], [7, '1.00'], [9, '1.00']]);
        $this->assertSame(['7' => '0.34', '9' => '0.33', Distribucion::SIN_CURSO => '0.33'], [
            '7' => $partes['7'], '9' => $partes['9'], Distribucion::SIN_CURSO => $partes[Distribucion::SIN_CURSO],
        ]);
    }

    public function test_si_las_lineas_suman_cero_o_no_hay_lineas_todo_va_a_sin_curso_identificado(): void
    {
        $this->assertSame([Distribucion::SIN_CURSO => '20000.00'], $this->repartir('20000', 'CLP', [[7, '0.00'], [9, '0.00']]));
        $this->assertSame([Distribucion::SIN_CURSO => '5000.00'], $this->repartir('5000', 'CLP', []));
    }

    public function test_clp_con_centavos_se_reparte_en_centavos_sin_perder_el_total(): void
    {
        $partes = $this->repartir('1000.50', 'CLP', [[7, '1.00'], [9, '1.00']]);
        $this->assertSame(['7' => '500.25', '9' => '500.25'], $partes);
        $this->assertSame('1000.50', $this->suma($partes));
    }

    public function test_precision_decimal_con_importes_grandes(): void
    {
        // Productos de más de 18 dígitos: sin bcmath se perdería precisión
        $partes = $this->repartir('999999999999.99', 'USD', [
            [1, '333333333333.33'], [2, '333333333333.33'], [3, '333333333333.34'],
        ]);
        $this->assertSame('999999999999.99', $this->suma($partes));
        $this->assertSame(['1' => '333333333333.33', '2' => '333333333333.33', '3' => '333333333333.33'], $partes);
    }

    public function test_las_partes_siempre_suman_exactamente_el_pago(): void
    {
        mt_srand(20261119);
        for ($i = 0; $i < 500; $i++) {
            $moneda = $i % 2 === 0 ? 'CLP' : 'USD';
            $monto = $moneda === 'CLP'
                ? (string) mt_rand(1, 5_000_000)
                : sprintf('%d.%02d', mt_rand(0, 99_999), mt_rand(1, 99));
            $lineas = [];
            for ($j = 0, $n = mt_rand(1, 6); $j < $n; $j++) {
                $lineas[] = [mt_rand(0, 4) === 0 ? null : mt_rand(1, 9), sprintf('%d.%02d', mt_rand(0, 900_000), mt_rand(0, 99))];
            }

            $partes = $this->repartir($monto, $moneda, $lineas);

            $this->assertSame(bcadd($monto, '0', 2), $this->suma($partes), "pago {$monto} {$moneda}");
            foreach ($partes as $parte) {
                $this->assertGreaterThanOrEqual(0, bccomp($parte, '0', 2));
                if ($moneda === 'CLP') {
                    $this->assertStringEndsWith('.00', $parte, 'CLP se reparte en pesos enteros');
                }
            }
        }
    }
}
