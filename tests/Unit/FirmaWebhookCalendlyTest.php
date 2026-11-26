<?php

namespace Tests\Unit;

use App\Services\Calendly\FirmaWebhook;
use PHPUnit\Framework\TestCase;

/**
 * Firma de webhooks de Calendly: HMAC-SHA256 (hex) de «t.cuerpo» con la clave de firma.
 */
class FirmaWebhookCalendlyTest extends TestCase
{
    private const CLAVE = 'clave-de-prueba';
    private const AHORA = 1_795_000_000;

    public function test_acepta_la_firma_calculada_como_indica_la_documentacion(): void
    {
        $cuerpo = '{"event":"invitee.created","payload":{}}';
        $firma = hash_hmac('sha256', self::AHORA . '.' . $cuerpo, self::CLAVE);

        $this->assertTrue((new FirmaWebhook())->esValida('t=' . self::AHORA . ',v1=' . $firma, $cuerpo, self::CLAVE, 180, self::AHORA));
        // Con espacios y en mayúsculas también
        $this->assertTrue((new FirmaWebhook())->esValida('t=' . self::AHORA . ', v1=' . strtoupper($firma), $cuerpo, self::CLAVE, 180, self::AHORA));
    }

    public function test_rechaza_firma_ajena_cuerpo_alterado_marca_vencida_o_cabecera_malformada(): void
    {
        $f = new FirmaWebhook();
        $cuerpo = '{"a":1}';
        $cabecera = FirmaWebhook::firmar($cuerpo, self::CLAVE, self::AHORA);

        $this->assertFalse($f->esValida($cabecera, $cuerpo, 'otra-clave', 180, self::AHORA));
        $this->assertFalse($f->esValida($cabecera, '{"a":2}', self::CLAVE, 180, self::AHORA));
        $this->assertFalse($f->esValida($cabecera, $cuerpo, self::CLAVE, 180, self::AHORA + 181));
        $this->assertTrue($f->esValida($cabecera, $cuerpo, self::CLAVE, 180, self::AHORA + 180));
        foreach ([null, '', 'v1=abc', 't=abc,v1=def', 't=' . self::AHORA, 'basura'] as $malformada) {
            $this->assertFalse($f->esValida($malformada, $cuerpo, self::CLAVE, 180, self::AHORA), (string) $malformada);
        }
        $this->assertFalse($f->esValida($cabecera, $cuerpo, '', 180, self::AHORA), 'sin clave nunca es válida');
    }
}
