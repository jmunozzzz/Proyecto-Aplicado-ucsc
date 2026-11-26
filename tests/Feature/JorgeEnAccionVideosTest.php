<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Los videos de «Jorge en Acción» se entregan desde Laravel para responder a peticiones por
 * rangos (206), que el reproductor necesita para adelantar con la barra.
 */
class JorgeEnAccionVideosTest extends TestCase
{
    public function test_la_landing_usa_la_ruta_de_videos_con_rangos(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        foreach (['video-1', 'video-2', 'video-3'] as $video) {
            $this->assertStringContainsString('src="' . route('jorge-en-accion.video', $video) . '"', $html);
            $this->assertStringContainsString('poster="' . asset("videos/jorge-en-accion/{$video}.jpg") . '"', $html);
        }
    }

    public function test_responde_206_con_el_rango_solicitado(): void
    {
        $archivo = public_path('videos/jorge-en-accion/video-1.mp4');
        $tamano = filesize($archivo);

        $respuesta = $this->get('/media/jorge-en-accion/video-1.mp4', ['Range' => 'bytes=1000-1999']);

        $respuesta->assertStatus(206)
            ->assertHeader('Accept-Ranges', 'bytes')
            ->assertHeader('Content-Range', "bytes 1000-1999/{$tamano}")
            ->assertHeader('Content-Length', '1000')
            ->assertHeader('Content-Type', 'video/mp4');

        ob_start();
        $respuesta->baseResponse->sendContent();
        $contenido = ob_get_clean();

        $this->assertSame(file_get_contents($archivo, false, null, 1000, 1000), $contenido);
    }

    public function test_sin_rango_entrega_el_archivo_completo_y_anuncia_rangos(): void
    {
        $this->get('/media/jorge-en-accion/video-2.mp4')
            ->assertOk()
            ->assertHeader('Accept-Ranges', 'bytes')
            ->assertHeader('Content-Length', (string) filesize(public_path('videos/jorge-en-accion/video-2.mp4')));
    }

    public function test_solo_entrega_los_tres_videos_permitidos(): void
    {
        $this->get('/media/jorge-en-accion/video-4.mp4')->assertNotFound();
        $this->get('/media/jorge-en-accion/..%2F..%2F.env.mp4')->assertNotFound();
    }
}
