<?php

namespace Tests\Unit;

use App\Support\NumeroDecimal;
use App\Support\Rut;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RUT chileno (módulo 11) y normalización de montos escritos en formato chileno. */
class RutYNumeroDecimalTest extends TestCase
{
    public static function rutsNormalizados(): array
    {
        return [
            'con puntos'        => ['76.086.428-5', '76086428-5'],
            'k minúscula'       => ['12.345.678-k', '12345678-K'],
            'sin guion'         => ['760864285', '76086428-5'],
            'espacios'          => ['  5.126.663-3 ', '5126663-3'],
            'texto sin forma'   => ['x', 'x'],
        ];
    }

    #[DataProvider('rutsNormalizados')]
    public function test_normaliza_el_rut_al_formato_de_la_tabla(string $entrada, string $esperado): void
    {
        $this->assertSame($esperado, Rut::normalizar($entrada));
    }

    public function test_valida_el_digito_verificador(): void
    {
        $this->assertTrue(Rut::esValido('76086428-5'));
        $this->assertTrue(Rut::esValido('5126663-3'));
        $this->assertTrue(Rut::esValido('11111111-1'));
        $this->assertFalse(Rut::esValido('76086428-K'), 'dígito incorrecto');
        $this->assertFalse(Rut::esValido('123-4'), 'muy corto');
        $this->assertFalse(Rut::esValido('76.086.428-5'), 'sin normalizar');
        $this->assertSame('K', Rut::digitoVerificador('10000013'));
        $this->assertSame('0', Rut::digitoVerificador('10000004'));
    }

    public function test_formatea_con_puntos(): void
    {
        $this->assertSame('76.086.428-5', Rut::formatear('76086428-5'));
        $this->assertSame('5.126.663-3', Rut::formatear('5126663-3'));
        $this->assertSame('no-rut', Rut::formatear('no-rut'));
    }

    public static function montos(): array
    {
        return [
            'miles con puntos'     => ['4.500.000', '4500000'],
            'coma decimal'         => ['1.234,56', '1234.56'],
            'punto decimal'        => ['1234.5', '1234.5'],
            'signo pesos y espacio' => ['$ 15.000', '15000'],
            'vacío'                => ['  ', null],
            'negativo con coma'    => ['-12,5', '-12.5'],
        ];
    }

    #[DataProvider('montos')]
    public function test_normaliza_montos(string $entrada, ?string $esperado): void
    {
        $this->assertSame($esperado, NumeroDecimal::normalizar($entrada));
    }
}
