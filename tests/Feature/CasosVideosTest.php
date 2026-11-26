<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Testimonios en video de la sección «Casos y Resultados»: se entregan desde Laravel con soporte de rangos.
 */
class CasosVideosTest extends TestCase
{
    public function test_la_landing_muestra_los_tres_videos_de_casos(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        foreach (['caso-1', 'caso-2', 'caso-3'] as $video) {
            $this->assertStringContainsString(route('casos.video', $video), $html);
        }
        $this->assertStringContainsString('Karen Carrasco Montoya', $html);
        $this->assertStringContainsString('Claudio Fernández', $html);
    }

    public function test_responde_206_con_rangos_y_solo_entrega_los_videos_permitidos(): void
    {
        $tamano = filesize(public_path('videos/casos/caso-2.mp4'));

        $this->get('/media/casos/caso-2.mp4', ['Range' => 'bytes=0-999'])
            ->assertStatus(206)
            ->assertHeader('Content-Range', "bytes 0-999/{$tamano}")
            ->assertHeader('Content-Type', 'video/mp4');

        $this->get('/media/casos/caso-4.mp4')->assertNotFound();
    }
}
