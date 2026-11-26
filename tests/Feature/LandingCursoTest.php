<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Sección de enganche de la landing: el botón «Comprar el curso» lleva a la página de venta en Systeme.io.
 */
class LandingCursoTest extends TestCase
{
    public function test_con_url_configurada_el_boton_lleva_a_systeme_con_utm(): void
    {
        config(['landing.curso.url_compra' => 'https://neuromanagement.systeme.io/evolucion-consciente', 'landing.curso.precio' => '$290.000 CLP']);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('id="curso"', $html);
        $this->assertStringContainsString('Comprar el curso', $html);
        $this->assertStringContainsString(
            'href="https://neuromanagement.systeme.io/evolucion-consciente?utm_source=landing&amp;utm_medium=web&amp;utm_campaign=curso-online"', $html);
        $this->assertStringContainsString('$290.000 CLP', $html);
    }

    public function test_sin_url_valida_no_muestra_el_boton_de_compra(): void
    {
        foreach ([null, '', 'http://inseguro.test/curso', 'javascript:alert(1)'] as $url) {
            config(['landing.curso.url_compra' => $url, 'landing.curso.precio' => null]);

            $html = $this->get('/')->assertOk()->getContent();

            $this->assertStringContainsString('id="curso"', $html);
            $this->assertStringNotContainsString('id="curso-comprar"', $html);
            $this->assertStringContainsString('Consultar inscripción', $html);
        }
    }
}
