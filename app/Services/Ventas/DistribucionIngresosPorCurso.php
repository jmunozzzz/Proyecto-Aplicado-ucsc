<?php

namespace App\Services\Ventas;

/**
 * Reparte el importe de cada pago aprobado entre los cursos de su venta.
 *
 * En la base no existe una asignación de pagos a líneas de venta: un pago pertenece a una
 * venta y la venta tiene 0..n líneas (`venta_detalle`). Por eso cada pago se distribuye en
 * proporción al importe de las líneas de su venta (`venta_detalle.total`, columna generada
 * como `cantidad * precio_unitario - descuento`). Los pagos parciales usan la misma proporción.
 *
 * El cálculo usa aritmética decimal exacta (bcmath) en unidades mínimas de la moneda
 * (pesos para CLP, centavos para el resto). El residuo de redondeo se asigna con el método
 * del mayor resto y un desempate fijo, de modo que la suma de las partes es siempre
 * exactamente el importe del pago.
 */
class DistribucionIngresosPorCurso
{
    /** Clave de la categoría «Sin curso identificado». */
    public const SIN_CURSO = 'sin_curso';

    /** Escala decimal de los importes almacenados (decimal(14,2)). */
    private const ESCALA = 2;

    /** Decimales con que se expresa cada moneda (mismo criterio que el formato del panel). */
    public static function decimales(string $moneda): int
    {
        return strtoupper($moneda) === 'CLP' ? 0 : 2;
    }

    /**
     * Distribuye un pago entre los cursos de su venta.
     *
     * @param  string  $monto   importe del pago, como decimal en texto (p. ej. «150000.00»)
     * @param  string  $moneda  código ISO de la moneda del pago
     * @param  iterable<array{programa_id: int|string|null, importe: string|null}>  $lineas  líneas de la venta
     * @return array<string, string>  importe asignado por clave (ID del programa o SIN_CURSO), con 2 decimales
     */
    public function repartir(string $monto, string $moneda, iterable $lineas): array
    {
        // Pesos por curso: importes de las líneas en centavos. Las líneas sin programa van a «Sin curso identificado».
        $pesos = [];
        foreach ($lineas as $linea) {
            $clave = $linea['programa_id'] !== null && $linea['programa_id'] !== '' ? (string) $linea['programa_id'] : self::SIN_CURSO;
            $centavos = $this->aUnidades((string) ($linea['importe'] ?? '0'), self::ESCALA);
            if (bccomp($centavos, '0') < 0) {
                $centavos = '0';
            }
            $pesos[$clave] = bcadd($pesos[$clave] ?? '0', $centavos);
        }

        $sumaPesos = array_reduce($pesos, fn (string $acc, string $p) => bcadd($acc, $p), '0');
        $montoNormalizado = bcadd($monto, '0', self::ESCALA);

        // Venta sin líneas o con todas en cero: el pago completo va a «Sin curso identificado».
        if (bccomp($sumaPesos, '0') === 0) {
            return [self::SIN_CURSO => $montoNormalizado];
        }

        // Unidad mínima de la moneda; si el monto no es múltiplo de ella (p. ej. CLP con centavos), se usan centavos
        // para no alterar el total cobrado.
        $decimales = self::decimales($moneda);
        if (bccomp($this->aUnidades($montoNormalizado, $decimales), $this->aUnidadesExactas($montoNormalizado, $decimales), self::ESCALA) !== 0) {
            $decimales = self::ESCALA;
        }
        $unidades = $this->aUnidades($montoNormalizado, $decimales);

        // Parte entera y resto de cada curso: unidades × peso / suma de pesos
        $base = [];
        $restos = [];
        foreach ($pesos as $clave => $peso) {
            $producto = bcmul($unidades, $peso);
            $base[$clave] = bcdiv($producto, $sumaPesos, 0);   // trunca (valores no negativos)
            $restos[$clave] = bcmod($producto, $sumaPesos);
        }

        // Residuo: unidades que faltan para llegar al monto; una por curso, a los de mayor resto.
        $faltante = (int) bcsub($unidades, array_reduce($base, fn (string $acc, string $b) => bcadd($acc, $b), '0'));
        $orden = array_keys($pesos);
        usort($orden, function (string $a, string $b) use ($restos) {
            $porResto = bccomp($restos[$b], $restos[$a]);   // mayor resto primero

            return $porResto !== 0 ? $porResto : $this->compararClaves($a, $b);
        });
        foreach (array_slice($orden, 0, $faltante) as $clave) {
            $base[$clave] = bcadd($base[$clave], '1');
        }

        $divisor = bcpow('10', (string) $decimales);

        return array_map(fn (string $u) => bcdiv($u, $divisor, self::ESCALA), $base);
    }

    /** Desempate fijo: programas por ID ascendente y «Sin curso identificado» al final. */
    private function compararClaves(string $a, string $b): int
    {
        if ($a === self::SIN_CURSO || $b === self::SIN_CURSO) {
            return ($a === self::SIN_CURSO) <=> ($b === self::SIN_CURSO);
        }

        return bccomp($a, $b);
    }

    /** Importe decimal → unidades enteras con la cantidad de decimales indicada (trunca). */
    private function aUnidades(string $importe, int $decimales): string
    {
        return bcmul($importe, bcpow('10', (string) $decimales), 0);
    }

    /** Importe decimal → unidades con la escala completa, para detectar si sobran decimales. */
    private function aUnidadesExactas(string $importe, int $decimales): string
    {
        return bcmul($importe, bcpow('10', (string) $decimales), self::ESCALA);
    }
}
