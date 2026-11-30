<?php

namespace Tests\Feature;

use App\Mail\EnlaceEvaluacion;
use App\Models\Cuestionario;
use App\Models\CuestionarioIntento;
use App\Models\CuestionarioPregunta;
use App\Models\OperacionSysteme;
use App\Models\Persona;
use App\Models\User;
use App\Models\UsuarioRol;
use App\Services\Cuestionarios\GestionIntentos;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Página del trabajador (/evaluacion/{token}), recuadro de la lección y acciones del panel sobre los intentos. */
class EvaluacionTest extends TestCase
{
    use EsquemaCuestionarios;

    private Cuestionario $cuestionario;
    private Persona $persona;
    private User $admin;
    /** @var list<CuestionarioPregunta> */
    private array $preguntas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaCuestionarios();
        Mail::fake();

        $this->cuestionario = Cuestionario::create([
            'modulo_id' => $this->modulo->id, 'titulo' => 'Evaluación: Liderazgo consciente', 'instrucciones' => 'Lee con calma.',
            'estado' => 'publicado', 'publicado_en' => now(), 'exigencia_pct' => 60,
        ]);
        // Pregunta 1 vale 1 punto (correcta: «Sí»); pregunta 2 vale 3 (correcta: «Escuchar»)
        $this->preguntas = [
            $this->pregunta('¿El estrés afecta la atención?', 1, ['Sí' => true, 'No' => false]),
            $this->pregunta('¿Qué hace primero un líder?', 3, ['Gritar' => false, 'Escuchar' => true, 'Esperar' => false]),
        ];
        $this->persona = Persona::create(['nombres' => 'Ana', 'apellidos' => 'Rojas', 'email' => 'ana@empresa.cl']);
        $this->admin = $this->usuario(UsuarioRol::ROL_ADMINISTRADOR);
    }

    private function pregunta(string $enunciado, int $puntaje, array $alternativas): CuestionarioPregunta
    {
        $p = $this->cuestionario->preguntas()->create([
            'orden' => $this->cuestionario->preguntas()->count() + 1, 'tipo' => 'alternativa_unica', 'enunciado' => $enunciado, 'puntaje' => $puntaje,
        ]);
        $orden = 0;
        foreach ($alternativas as $texto => $correcta) {
            $p->alternativas()->create(['orden' => ++$orden, 'texto' => $texto, 'es_correcta' => $correcta]);
        }

        return $p->load('alternativas');
    }

    private function alternativa(int $pregunta, string $texto): int
    {
        return $this->preguntas[$pregunta]->alternativas->firstWhere('texto', $texto)->id;
    }

    private function urlPanel(string $sufijo = ''): string
    {
        return "/programas/{$this->programa->id}/modulos/{$this->modulo->id}/cuestionario{$sufijo}";
    }

    /** Envía el enlace desde el panel y devuelve el token del correo. */
    private function enviarEnlace(string $email = 'ana@empresa.cl'): string
    {
        $this->actingAs($this->admin)->post($this->urlPanel('/enlaces'), ['email' => $email])->assertSessionHasNoErrors();

        return $this->ultimoToken();
    }

    private function ultimoToken(): string
    {
        $enlace = null;
        Mail::assertSent(EnlaceEvaluacion::class, function (EnlaceEvaluacion $mail) use (&$enlace) {
            $enlace = $mail->enlace;

            return true;
        });

        return basename(parse_url($enlace, PHP_URL_PATH));
    }

    // ── Envío del enlace desde el panel ──

    public function test_administrador_envia_el_enlace_y_el_token_solo_se_guarda_como_hash(): void
    {
        $respuesta = $this->actingAs($this->admin)->post($this->urlPanel('/enlaces'), ['email' => ' ANA@empresa.cl ']);
        $respuesta->assertRedirect($this->urlPanel())->assertSessionHas('enlace_evaluacion');

        $token = $this->ultimoToken();
        Mail::assertSent(EnlaceEvaluacion::class, fn ($m) => $m->hasTo('ana@empresa.cl') && str_contains($m->enlace, '/evaluacion/'));
        $intento = CuestionarioIntento::sole();
        $this->assertSame(1, $intento->numero);
        $this->assertSame(hash('sha256', $token), $intento->token_hash);
        $this->assertTrue($intento->vence_en->between(now()->addDays(13), now()->addDays(15)));

        $this->actingAs($this->admin)->get($this->urlPanel())->assertOk()->assertSee('Ana Rojas')->assertSee('Sin abrir')
            ->assertSee('Código para la lección de Systeme.io');
    }

    public function test_no_se_envia_a_correos_desconocidos_ni_a_personas_anonimizadas_ni_si_esta_en_borrador(): void
    {
        $this->actingAs($this->admin)->post($this->urlPanel('/enlaces'), ['email' => 'nadie@empresa.cl'])->assertSessionHasErrors('email');

        $this->persona->forceFill(['anonimizada_en' => now()])->save();
        $this->actingAs($this->admin)->post($this->urlPanel('/enlaces'), ['email' => 'ana@empresa.cl'])->assertSessionHasErrors('cuestionario');

        $this->persona->forceFill(['anonimizada_en' => null])->save();
        $this->cuestionario->update(['estado' => 'borrador', 'publicado_en' => null]);
        $this->actingAs($this->admin)->post($this->urlPanel('/enlaces'), ['email' => 'ana@empresa.cl'])->assertSessionHasErrors('cuestionario');

        Mail::assertNothingSent();
        $this->assertSame(0, CuestionarioIntento::count());
    }

    // ── Flujo del trabajador ──

    public function test_flujo_completo_responder_retomar_enviar_y_ver_la_nota(): void
    {
        $token = $this->enviarEnlace();

        $this->get("/evaluacion/{$token}")->assertOk()->assertSee('Hola, Ana')->assertSee('Un solo intento')->assertSee('Lee con calma.')
            ->assertSee('Comenzar')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Referrer-Policy', 'no-referrer');

        $this->post("/evaluacion/{$token}/comenzar")->assertRedirect("/evaluacion/{$token}/preguntas/1");
        $this->assertNotNull(CuestionarioIntento::sole()->iniciado_en);

        $this->get("/evaluacion/{$token}/preguntas/1")->assertOk()->assertSee('¿El estrés afecta la atención?')->assertSee('Pregunta 1 de 2');
        $this->post("/evaluacion/{$token}/preguntas/1", ['accion' => 'siguiente'])->assertSessionHasErrors('alternativa');

        // Responde mal la 1 y vuelve más tarde: se retoma donde quedó
        $this->post("/evaluacion/{$token}/preguntas/1", ['alternativa' => $this->alternativa(0, 'No'), 'accion' => 'siguiente'])
            ->assertRedirect("/evaluacion/{$token}/preguntas/2");
        $this->get("/evaluacion/{$token}")->assertOk()->assertSee('Ya respondiste 1 de 2')->assertSee('Continuar');
        $this->post("/evaluacion/{$token}/comenzar")->assertRedirect("/evaluacion/{$token}/preguntas/2");

        // Enviar con preguntas pendientes no se permite
        $this->get("/evaluacion/{$token}/confirmar")->assertOk()->assertSee('Te falta 1 pregunta');
        $this->post("/evaluacion/{$token}/enviar")->assertSessionHasErrors('enviar');

        // «Anterior» guarda la elección y retrocede
        $this->post("/evaluacion/{$token}/preguntas/2", ['alternativa' => $this->alternativa(1, 'Escuchar'), 'accion' => 'anterior'])
            ->assertRedirect("/evaluacion/{$token}/preguntas/1");
        $this->post("/evaluacion/{$token}/preguntas/2", ['alternativa' => $this->alternativa(1, 'Escuchar'), 'accion' => 'siguiente'])
            ->assertRedirect("/evaluacion/{$token}/confirmar");

        $this->post("/evaluacion/{$token}/enviar")->assertRedirect("/evaluacion/{$token}");

        // 3 de 4 puntos = 75 % → 4 + 3 × 0,15 / 0,4 = 5,1
        $intento = CuestionarioIntento::sole();
        $this->assertSame(3, $intento->puntaje);
        $this->assertSame(4, $intento->puntaje_total);
        $this->assertSame('5.1', $intento->nota);
        $this->assertTrue($intento->aprobado);
        $this->assertNotNull($intento->respondido_en);

        $this->get("/evaluacion/{$token}")->assertOk()->assertSee('5,1')->assertSee('Aprobado')->assertSee('3 de 4 puntos')
            ->assertSee('Volver al curso');
        $this->actingAs($this->admin)->get($this->urlPanel())->assertSee('Respondido')->assertSee('5,1')->assertSee('Habilitar otro intento');
    }

    public function test_un_intento_enviado_no_se_puede_modificar_ni_reenviar(): void
    {
        $token = $this->enviarEnlace();
        $this->post("/evaluacion/{$token}/preguntas/1", ['alternativa' => $this->alternativa(0, 'Sí')]);
        $this->post("/evaluacion/{$token}/preguntas/2", ['alternativa' => $this->alternativa(1, 'Gritar')]);
        $this->post("/evaluacion/{$token}/enviar");
        $nota = CuestionarioIntento::sole()->nota;

        $this->get("/evaluacion/{$token}/preguntas/1")->assertRedirect("/evaluacion/{$token}");
        $this->post("/evaluacion/{$token}/preguntas/2", ['alternativa' => $this->alternativa(1, 'Escuchar')])->assertRedirect("/evaluacion/{$token}");
        $this->post("/evaluacion/{$token}/enviar")->assertRedirect("/evaluacion/{$token}");
        $this->assertSame($nota, CuestionarioIntento::sole()->nota);
        $this->assertFalse((bool) DB::table('cuestionario_respuesta')->where('pregunta_id', $this->preguntas[1]->id)->value('es_correcta'));

        // 1 de 4 = 25 % → 1 + 3 × 0,25 / 0,6 = 2,3
        $this->assertSame('2.3', $nota);
        $this->assertFalse(CuestionarioIntento::sole()->aprobado);
        $this->get("/evaluacion/{$token}")->assertSee('No aprobado');

        // El panel ya no le reenvía el enlace: ofrece habilitar otro intento
        $this->actingAs($this->admin)->post($this->urlPanel('/enlaces'), ['email' => 'ana@empresa.cl'])->assertSessionHasErrors('cuestionario');
    }

    public function test_alternativa_de_otra_pregunta_y_pregunta_inexistente(): void
    {
        $token = $this->enviarEnlace();

        $this->post("/evaluacion/{$token}/preguntas/1", ['alternativa' => $this->alternativa(1, 'Escuchar')])->assertSessionHasErrors('alternativa');
        $this->assertSame(0, DB::table('cuestionario_respuesta')->count());
        $this->get("/evaluacion/{$token}/preguntas/3")->assertNotFound();
    }

    public function test_enlace_invalido_reemplazado_o_de_cuestionario_despublicado(): void
    {
        $this->get('/evaluacion/' . str_repeat('a', 48))->assertNotFound()->assertSee('Enlace no válido');
        $this->get('/evaluacion/corto')->assertNotFound();

        $viejo = $this->enviarEnlace();
        $intento = CuestionarioIntento::sole();
        $this->travel(5)->minutes();
        Mail::fake();
        $this->actingAs($this->admin)->post($this->urlPanel("/intentos/{$intento->id}/reenviar"))->assertSessionHasNoErrors();
        $nuevo = $this->ultimoToken();

        $this->assertNotSame($viejo, $nuevo);
        $this->get("/evaluacion/{$viejo}")->assertNotFound();
        $this->get("/evaluacion/{$nuevo}")->assertOk();
        $this->assertSame(1, CuestionarioIntento::count());

        $this->cuestionario->update(['estado' => 'borrador', 'publicado_en' => null]);
        $this->get("/evaluacion/{$nuevo}")->assertOk()->assertSee('Evaluación no disponible');
        $this->post("/evaluacion/{$nuevo}/comenzar")->assertRedirect("/evaluacion/{$nuevo}");
    }

    public function test_enlace_vencido_se_renueva_al_correo_registrado(): void
    {
        $viejo = $this->enviarEnlace();
        $this->post("/evaluacion/{$viejo}/preguntas/1", ['alternativa' => $this->alternativa(0, 'Sí')]);
        $this->travel(15)->days();

        $this->get("/evaluacion/{$viejo}")->assertOk()->assertSee('Tu enlace venció')->assertSee('Enviarme un enlace nuevo');
        $this->post("/evaluacion/{$viejo}/preguntas/2", ['alternativa' => $this->alternativa(1, 'Escuchar')])->assertRedirect("/evaluacion/{$viejo}");

        Mail::fake();
        $this->post("/evaluacion/{$viejo}/renovar")->assertOk()->assertSee('Te enviamos un enlace nuevo');
        $nuevo = $this->ultimoToken();
        Mail::assertSent(EnlaceEvaluacion::class, fn ($m) => $m->hasTo('ana@empresa.cl'));

        $this->get("/evaluacion/{$viejo}")->assertNotFound();
        // Conserva lo ya respondido
        $this->get("/evaluacion/{$nuevo}")->assertOk()->assertSee('Ya respondiste 1 de 2');
    }

    // ── Panel: despublicar y otro intento ──

    public function test_no_se_despublica_cuando_alguien_empezo_a_responder(): void
    {
        $token = $this->enviarEnlace();
        $this->actingAs($this->admin)->get($this->urlPanel())->assertSee('Cuando alguien empiece a responderlo');

        $this->post("/evaluacion/{$token}/comenzar");
        $this->actingAs($this->admin)->post($this->urlPanel('/despublicar'))->assertSessionHasErrors('cuestionario');
        $this->assertSame('publicado', $this->cuestionario->fresh()->estado);
        $this->actingAs($this->admin)->get($this->urlPanel())->assertSee('ya hay personas que empezaron a responderlo');
    }

    public function test_habilitar_otro_intento_solo_despues_de_responder(): void
    {
        $token = $this->enviarEnlace();
        $primero = CuestionarioIntento::sole();
        $this->actingAs($this->admin)->post($this->urlPanel("/intentos/{$primero->id}/habilitar"))->assertSessionHasErrors('cuestionario');

        $this->post("/evaluacion/{$token}/preguntas/1", ['alternativa' => $this->alternativa(0, 'No')]);
        $this->post("/evaluacion/{$token}/preguntas/2", ['alternativa' => $this->alternativa(1, 'Gritar')]);
        $this->post("/evaluacion/{$token}/enviar");

        Mail::fake();
        $this->actingAs($this->admin)->post($this->urlPanel("/intentos/{$primero->id}/habilitar"))->assertSessionHasNoErrors();
        $nuevo = $this->ultimoToken();

        $segundo = CuestionarioIntento::where('numero', 2)->sole();
        $this->assertNotNull($segundo->habilitado_por);
        $this->assertNull($segundo->respondido_en);
        $this->get("/evaluacion/{$nuevo}")->assertOk()->assertSee('Comenzar');
        $this->get("/evaluacion/{$token}")->assertOk()->assertSee('No aprobado'); // el primero conserva su resultado
        Mail::assertSent(EnlaceEvaluacion::class, fn ($m) => $m->intento->numero === 2);
    }

    public function test_limites_por_enlace_y_correo_no_por_ip_compartida(): void
    {
        $tokenAna = $this->enviarEnlace();
        $luis = Persona::create(['nombres' => 'Luis', 'apellidos' => 'Soto', 'email' => 'luis@empresa.cl']);
        Mail::fake();
        $this->actingAs($this->admin)->post($this->urlPanel('/enlaces'), ['email' => $luis->email])->assertSessionHasNoErrors();
        $tokenLuis = $this->ultimoToken();

        // Ana agota su límite; Luis, desde la misma IP, sigue respondiendo
        for ($i = 0; $i < 60; $i++) {
            $this->get("/evaluacion/{$tokenAna}");
        }
        $this->get("/evaluacion/{$tokenAna}")->assertStatus(429);
        $this->get("/evaluacion/{$tokenLuis}")->assertOk();

        // El recuadro de la lección sigue disponible para otros correos de la misma IP
        $url = "/evaluacion/modulo/{$this->cuestionario->id}/acceso";
        for ($i = 0; $i < 5; $i++) {
            $this->post($url, ['email' => 'ana@empresa.cl']);
        }
        $this->post($url, ['email' => 'ana@empresa.cl'])->assertStatus(429);
        $this->post($url, ['email' => 'luis@empresa.cl'])->assertOk();
    }

    // ── Fase 4: envío a quienes ya completaron, recordatorio y etiquetas ──

    private function completoModulo(Persona $persona): void
    {
        DB::table('modulo_completado')->insert([
            'id_systeme_contacto' => (string) (9000 + $persona->id), 'id_systeme_modulo' => '2700001',
            'modulo_id' => $this->modulo->id, 'persona_id' => $persona->id, 'completado_en' => now(),
        ]);
    }

    public function test_envio_a_quienes_completaron_el_modulo_antes_de_publicar(): void
    {
        $luis = Persona::create(['nombres' => 'Luis', 'apellidos' => 'Soto', 'email' => 'luis@empresa.cl']);
        $eva = Persona::create(['nombres' => 'Eva', 'apellidos' => 'Paz', 'email' => 'eva@empresa.cl']);
        $eva->forceFill(['bloqueada_en' => now()])->save();
        foreach ([$this->persona, $luis, $eva] as $p) {
            $this->completoModulo($p);
        }
        $this->enviarEnlace(); // Ana ya tiene su enlace
        Mail::fake();

        // Solo Luis: Ana ya lo recibió y Eva tiene el tratamiento bloqueado
        $this->actingAs($this->admin)->get($this->urlPanel())->assertSee('1 persona completó este módulo');
        $this->actingAs($this->admin)->post($this->urlPanel('/enlaces/completaron'))->assertSessionHas('status', 'Se envió la evaluación a 1 persona.');

        Mail::assertSentCount(1);
        Mail::assertSent(EnlaceEvaluacion::class, fn ($m) => $m->hasTo('luis@empresa.cl'));
        $this->actingAs($this->admin)->get($this->urlPanel())->assertDontSee('completó este módulo');

        $this->cuestionario->update(['estado' => 'borrador', 'publicado_en' => null]);
        $this->actingAs($this->admin)->post($this->urlPanel('/enlaces/completaron'))->assertSessionHasErrors('cuestionario');
    }

    public function test_recordatorio_unico_a_los_tres_dias_con_enlace_nuevo(): void
    {
        $viejo = $this->enviarEnlace();
        $this->post("/evaluacion/{$viejo}/preguntas/1", ['alternativa' => $this->alternativa(0, 'Sí')]);

        // Luis ya respondió: no se le recuerda
        $luis = Persona::create(['nombres' => 'Luis', 'apellidos' => 'Soto', 'email' => 'luis@empresa.cl']);
        $this->actingAs($this->admin)->post($this->urlPanel('/enlaces'), ['email' => 'luis@empresa.cl']);
        $intentoLuis = CuestionarioIntento::where('persona_id', $luis->id)->sole();
        $intentoLuis->respuestas()->createMany([
            ['pregunta_id' => $this->preguntas[0]->id, 'alternativa_id' => $this->alternativa(0, 'Sí'), 'es_correcta' => true],
            ['pregunta_id' => $this->preguntas[1]->id, 'alternativa_id' => $this->alternativa(1, 'Escuchar'), 'es_correcta' => true],
        ]);
        app(\App\Services\Cuestionarios\GestionIntentos::class)->enviar($intentoLuis);

        // Antes de 3 días no hay recordatorio
        Mail::fake();
        $this->travel(2)->days();
        $this->artisan('evaluaciones:recordar')->assertSuccessful();
        Mail::assertNothingSent();

        $this->travel(1)->days();
        $this->travel(1)->hours();
        $this->artisan('evaluaciones:recordar')->expectsOutput('Recordatorios enviados: 1.')->assertSuccessful();
        Mail::assertSent(EnlaceEvaluacion::class, fn ($m) => $m->recordatorio && $m->hasTo('ana@empresa.cl')
            && str_contains($m->envelope()->subject, 'Recordatorio'));
        $nuevo = $this->ultimoToken();

        $this->get("/evaluacion/{$viejo}")->assertNotFound();
        $this->get("/evaluacion/{$nuevo}")->assertOk()->assertSee('Ya respondiste 1 de 2');
        $this->actingAs($this->admin)->get($this->urlPanel())->assertSee('Recordatorio enviado');

        // Una sola vez
        Mail::fake();
        $this->travel(2)->days();
        $this->artisan('evaluaciones:recordar')->assertSuccessful();
        Mail::assertNothingSent();
    }

    public function test_al_enviar_se_etiqueta_el_resultado_en_systeme_y_se_quita_la_etiqueta_contraria(): void
    {
        config(['services.systeme.api_key' => 'clave-ficticia']);
        $this->persona->forceFill(['id_systeme_contacto' => '447001'])->save();
        $etiquetas = [];
        Http::fake(function (HttpRequest $r) use (&$etiquetas) {
            if ($r->method() === 'GET' && str_contains($r->url(), '/api/tags')) {
                $nombre = $r->data()['query'] ?? '';
                $items = isset($etiquetas[$nombre]) ? [['id' => $etiquetas[$nombre], 'name' => $nombre]] : [];

                return Http::response(['items' => $items, 'hasMore' => false]);
            }
            if ($r->method() === 'POST' && str_ends_with($r->url(), '/api/tags')) {
                $etiquetas[$r['name']] = 500 + count($etiquetas);

                return Http::response(['id' => $etiquetas[$r['name']], 'name' => $r['name']], 201);
            }

            return Http::response(null, 204);
        });

        $aprobado = GestionIntentos::nombreEtiqueta($this->cuestionario, true);
        $reprobado = GestionIntentos::nombreEtiqueta($this->cuestionario, false);
        $this->assertSame('Eval · Evolución Consciente · M1 · Aprobado', $aprobado);

        // Primer intento: reprobado
        $token = $this->enviarEnlace();
        $this->post("/evaluacion/{$token}/preguntas/1", ['alternativa' => $this->alternativa(0, 'No')]);
        $this->post("/evaluacion/{$token}/preguntas/2", ['alternativa' => $this->alternativa(1, 'Gritar')]);
        $this->post("/evaluacion/{$token}/enviar");

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/tags') && $r['name'] === $reprobado);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/contacts/447001/tags') && $r['tagId'] === $etiquetas[$reprobado]);
        $this->assertSame(2, OperacionSysteme::where('estado', 'completada')->count());

        // Segundo intento: aprobado → pone «Aprobado» y quita «Reprobado»
        Mail::fake();
        $primero = CuestionarioIntento::sole();
        $this->actingAs($this->admin)->post($this->urlPanel("/intentos/{$primero->id}/habilitar"));
        $token2 = $this->ultimoToken();
        $this->post("/evaluacion/{$token2}/preguntas/1", ['alternativa' => $this->alternativa(0, 'Sí')]);
        $this->post("/evaluacion/{$token2}/preguntas/2", ['alternativa' => $this->alternativa(1, 'Escuchar')]);
        $this->post("/evaluacion/{$token2}/enviar");

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/contacts/447001/tags') && $r['tagId'] === $etiquetas[$aprobado]);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), "/api/contacts/447001/tags/{$etiquetas[$reprobado]}"));
        $this->assertSame(4, OperacionSysteme::where('estado', 'completada')->count());
    }

    public function test_sin_contacto_de_systeme_no_se_encola_etiqueta(): void
    {
        $token = $this->enviarEnlace();
        $this->post("/evaluacion/{$token}/preguntas/1", ['alternativa' => $this->alternativa(0, 'Sí')]);
        $this->post("/evaluacion/{$token}/preguntas/2", ['alternativa' => $this->alternativa(1, 'Escuchar')]);
        $this->post("/evaluacion/{$token}/enviar")->assertRedirect("/evaluacion/{$token}");

        $this->assertTrue(CuestionarioIntento::sole()->aprobado);
        $this->assertSame(0, OperacionSysteme::count());
    }

    // ── Recuadro de la lección ──

    public function test_recuadro_de_la_leccion_reenvia_solo_a_quien_completo_el_modulo_sin_revelar_correos(): void
    {
        $url = "/evaluacion/modulo/{$this->cuestionario->id}/acceso";
        $this->get($url)->assertOk()->assertSee('Liderazgo consciente')->assertSee('Reenviar mi enlace')->assertHeaderMissing('X-Frame-Options');

        $this->post($url, ['email' => 'no-es-correo'])->assertStatus(422)->assertSee('Escribe un correo válido');

        // Correo desconocido o persona que no completó el módulo: mismo mensaje y ningún correo
        $this->post($url, ['email' => 'nadie@empresa.cl'])->assertOk()->assertSee('Si tu correo está inscrito');
        $this->post($url, ['email' => 'ana@empresa.cl'])->assertOk()->assertSee('Si tu correo está inscrito');
        Mail::assertNothingSent();

        // Completó el módulo: recibe su enlace (una vez; un segundo pedido inmediato no envía otro)
        DB::table('modulo_completado')->insert([
            'id_systeme_contacto' => '9001', 'id_systeme_modulo' => '2700001', 'modulo_id' => $this->modulo->id,
            'persona_id' => $this->persona->id, 'completado_en' => now(),
        ]);
        $this->post($url, ['email' => 'Ana@Empresa.cl'])->assertOk()->assertSee('Si tu correo está inscrito');
        $this->post($url, ['email' => 'ana@empresa.cl'])->assertOk();
        Mail::assertSentCount(1);
        $this->assertSame(1, CuestionarioIntento::count());

        // Cuestionario en borrador: el recuadro avisa que no está disponible
        $this->cuestionario->update(['estado' => 'borrador', 'publicado_en' => null]);
        $this->get($url)->assertOk()->assertSee('todavía no está disponible');
    }
}
