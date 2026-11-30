<?php

namespace Tests\Feature;

use App\Models\Cuestionario;
use App\Models\CuestionarioPregunta;
use App\Models\Modulo;
use App\Models\Programa;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\Cuestionarios\EscalaNota;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CuestionarioModuleTest extends TestCase
{
    private Programa $programa;
    private Modulo $modulo;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('programa', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('id_systeme_curso')->nullable();
            $table->boolean('systeme_activo')->nullable();
            $table->boolean('systeme_presente')->nullable();
            $table->string('estructura_estado', 30)->nullable();
            $table->dateTime('estructura_confirmada_en')->nullable();
            $table->string('sincronizacion_mensaje', 500)->nullable();
        });
        Schema::create('modulo', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('programa_id');
            $table->string('titulo');
            $table->integer('orden');
            $table->string('id_systeme_modulo')->nullable();
            $table->boolean('systeme_presente')->nullable();
        });
        Schema::create('leccion', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('modulo_id');
            $table->string('titulo');
            $table->integer('orden');
            $table->boolean('systeme_activo')->nullable();
            $table->boolean('systeme_presente')->nullable();
            $table->string('id_systeme_leccion')->nullable();
        });
        Schema::create('usuario', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('persona_id')->nullable();
            $table->string('proveedor_auth');
            $table->string('sujeto_auth');
            $table->boolean('activo')->default(true);
        });
        Schema::create('usuario_rol', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('usuario_id');
            $table->string('rol');
            $table->unsignedBigInteger('empresa_id')->nullable();
            $table->unsignedBigInteger('empresa_scope')->default(0);
        });
        (require database_path('migrations/2026_12_01_000200_create_cuestionario_tables.php'))->up();

        $this->programa = (new Programa)->forceFill([
            'nombre' => 'Evolución Consciente', 'systeme_presente' => true,
            'estructura_estado' => Programa::ESTRUCTURA_COMPLETA, 'estructura_confirmada_en' => now(),
        ]);
        $this->programa->save();
        $this->modulo = Modulo::create(['programa_id' => $this->programa->id, 'titulo' => 'Liderazgo consciente', 'orden' => 1, 'id_systeme_modulo' => '2700001']);
        $this->modulo->systeme_presente = true;
        $this->modulo->save();
    }

    private function usuario(string $rol): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $usuario = Usuario::create(['proveedor_auth' => 'local', 'sujeto_auth' => (string) $user->id, 'activo' => true]);
        UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => $rol]);

        return $user;
    }

    private function url(string $sufijo = ''): string
    {
        return "/programas/{$this->programa->id}/modulos/{$this->modulo->id}/cuestionario{$sufijo}";
    }

    private function crearCuestionario(): Cuestionario
    {
        return Cuestionario::create(['modulo_id' => $this->modulo->id, 'titulo' => 'Evaluación', 'estado' => 'borrador', 'exigencia_pct' => 60]);
    }

    private function preguntaValida(array $cambios = []): array
    {
        return array_merge([
            'tipo'         => 'alternativa_unica',
            'enunciado'    => '¿Qué hace un líder ante el estrés del equipo?',
            'puntaje'      => 2,
            'alternativas' => [['texto' => 'Lo ignora'], ['texto' => ''], ['texto' => 'Escucha y prioriza'], ['texto' => 'Sube la presión']],
            'correcta'     => 2,
        ], $cambios);
    }

    // ── Escala de notas ──

    public function test_escala_de_1_a_7_con_60_por_ciento_de_exigencia(): void
    {
        $this->assertSame(1.0, EscalaNota::nota(0, 10));
        $this->assertSame(2.5, EscalaNota::nota(3, 10));
        $this->assertSame(4.0, EscalaNota::nota(6, 10));
        $this->assertSame(5.5, EscalaNota::nota(8, 10));
        $this->assertSame(7.0, EscalaNota::nota(10, 10));
        $this->assertSame(6, EscalaNota::puntajeMinimoAprobacion(10));
        $this->assertSame(5, EscalaNota::puntajeMinimoAprobacion(7)); // 4/7 = 57 % → 3,9
        $this->assertFalse(EscalaNota::aprueba(EscalaNota::nota(4, 7)));
        $this->assertCount(11, EscalaNota::tabla(10));
    }

    // ── Acceso ──

    public function test_facilitador_ve_el_cuestionario_pero_no_lo_crea_ni_edita(): void
    {
        $facilitador = $this->usuario(UsuarioRol::ROL_FACILITADOR);

        $this->actingAs($facilitador)->get($this->url())->assertOk()->assertSee('Sin cuestionario')->assertDontSee('Crear cuestionario');
        $this->actingAs($facilitador)->post($this->url())->assertForbidden();

        $this->crearCuestionario();
        $this->actingAs($facilitador)->post($this->url('/preguntas'), $this->preguntaValida())->assertForbidden();
        $this->actingAs($facilitador)->post($this->url('/publicar'))->assertForbidden();
        $this->assertSame(0, CuestionarioPregunta::count());
    }

    public function test_modulo_de_otro_programa_responde_404(): void
    {
        $admin = $this->usuario(UsuarioRol::ROL_ADMINISTRADOR);
        $otro = Programa::create(['nombre' => 'Otro programa']);

        $this->actingAs($admin)->get("/programas/{$otro->id}/modulos/{$this->modulo->id}/cuestionario")->assertNotFound();
    }

    // ── Creación y preguntas ──

    public function test_administrador_crea_el_cuestionario_en_borrador_una_sola_vez(): void
    {
        $admin = $this->usuario(UsuarioRol::ROL_ADMINISTRADOR);

        $this->actingAs($admin)->get("/programas/{$this->programa->id}")->assertOk()->assertSee('Crear cuestionario');
        $this->actingAs($admin)->post($this->url())->assertRedirect($this->url());

        $cuestionario = Cuestionario::sole();
        $this->assertSame('borrador', $cuestionario->estado);
        $this->assertSame('Evaluación: Liderazgo consciente', $cuestionario->titulo);
        $this->assertSame('60.00', $cuestionario->exigencia_pct);
        $this->assertNotNull($cuestionario->creado_por);

        $this->actingAs($admin)->post($this->url())->assertSessionHasErrors('cuestionario');
        $this->assertSame(1, Cuestionario::count());
    }

    public function test_no_se_crea_cuestionario_en_un_modulo_ausente_de_systeme(): void
    {
        $this->modulo->systeme_presente = false;
        $this->modulo->save();

        $this->actingAs($this->usuario(UsuarioRol::ROL_ADMINISTRADOR))->post($this->url())->assertSessionHasErrors('cuestionario');
        $this->assertSame(0, Cuestionario::count());
    }

    public function test_pregunta_de_alternativa_unica_ignora_casillas_vacias_y_guarda_la_correcta(): void
    {
        $admin = $this->usuario(UsuarioRol::ROL_ADMINISTRADOR);
        $this->crearCuestionario();

        $this->actingAs($admin)->post($this->url('/preguntas'), $this->preguntaValida())->assertRedirect($this->url())->assertSessionHasNoErrors();

        $pregunta = CuestionarioPregunta::with('alternativas')->sole();
        $this->assertSame(1, $pregunta->orden);
        $this->assertSame(2, $pregunta->puntaje);
        $this->assertSame(['Lo ignora', 'Escucha y prioriza', 'Sube la presión'], $pregunta->alternativas->pluck('texto')->all());
        $this->assertSame('Escucha y prioriza', $pregunta->alternativas->firstWhere('es_correcta', true)->texto);
    }

    public function test_pregunta_de_verdadero_o_falso_crea_dos_alternativas(): void
    {
        $admin = $this->usuario(UsuarioRol::ROL_ADMINISTRADOR);
        $this->crearCuestionario();

        $this->actingAs($admin)->post($this->url('/preguntas'), [
            'tipo' => 'verdadero_falso', 'enunciado' => 'El estrés crónico reduce la atención.', 'puntaje' => 1, 'vf_correcta' => 'verdadero',
            'alternativas' => [['texto' => 'texto ignorado']],
        ])->assertSessionHasNoErrors();

        $alternativas = CuestionarioPregunta::sole()->alternativas;
        $this->assertSame(['Verdadero', 'Falso'], $alternativas->pluck('texto')->all());
        $this->assertSame([true, false], $alternativas->pluck('es_correcta')->all());
    }

    public function test_validaciones_de_pregunta(): void
    {
        $admin = $this->usuario(UsuarioRol::ROL_ADMINISTRADOR);
        $this->crearCuestionario();

        $this->actingAs($admin)->post($this->url('/preguntas'), $this->preguntaValida(['correcta' => null]))->assertSessionHasErrors('correcta');
        $this->actingAs($admin)->post($this->url('/preguntas'), $this->preguntaValida(['correcta' => 1]))->assertSessionHasErrors('correcta'); // casilla vacía
        $this->actingAs($admin)->post($this->url('/preguntas'), $this->preguntaValida(['alternativas' => [['texto' => 'Solo una']], 'correcta' => 0]))->assertSessionHasErrors('alternativas');
        $this->actingAs($admin)->post($this->url('/preguntas'), $this->preguntaValida(['puntaje' => 11]))->assertSessionHasErrors('puntaje');
        $this->actingAs($admin)->post($this->url('/preguntas'), $this->preguntaValida(['enunciado' => '  ']))->assertSessionHasErrors('enunciado');
        $this->actingAs($admin)->post($this->url('/preguntas'), ['tipo' => 'verdadero_falso', 'enunciado' => 'Afirmación', 'puntaje' => 1])->assertSessionHasErrors('vf_correcta');
        $this->actingAs($admin)->post($this->url('/preguntas'), $this->preguntaValida([
            'alternativas' => [['texto' => 'Sí'], ['texto' => ' sí ']], 'correcta' => 0,
        ]))->assertSessionHasErrors('cuestionario'); // repetidas

        $this->assertSame(0, CuestionarioPregunta::count());
    }

    public function test_editar_reemplaza_alternativas_y_mover_y_eliminar_renumeran(): void
    {
        $admin = $this->usuario(UsuarioRol::ROL_ADMINISTRADOR);
        $this->crearCuestionario();
        foreach (['Primera', 'Segunda', 'Tercera'] as $enunciado) {
            $this->actingAs($admin)->post($this->url('/preguntas'), $this->preguntaValida(['enunciado' => $enunciado]))->assertSessionHasNoErrors();
        }
        [$p1, $p2, $p3] = CuestionarioPregunta::orderBy('orden')->get()->all();

        $this->actingAs($admin)->get($this->url("/preguntas/{$p2->id}/editar"))->assertOk()->assertSee('Segunda');
        $this->actingAs($admin)->put($this->url("/preguntas/{$p2->id}"), $this->preguntaValida([
            'enunciado' => 'Segunda editada', 'alternativas' => [['texto' => 'X'], ['texto' => 'Y']], 'correcta' => 0,
        ]))->assertSessionHasNoErrors();
        $this->assertSame(['X', 'Y'], $p2->fresh()->alternativas->pluck('texto')->all());

        $this->actingAs($admin)->patch($this->url("/preguntas/{$p3->id}/mover"), ['direccion' => 'subir'])->assertSessionHasNoErrors();
        $this->assertSame(['Primera', 'Tercera', 'Segunda editada'], CuestionarioPregunta::orderBy('orden')->pluck('enunciado')->all());

        $this->actingAs($admin)->delete($this->url("/preguntas/{$p1->id}"))->assertSessionHasNoErrors();
        $this->assertSame([1, 2], CuestionarioPregunta::orderBy('orden')->pluck('orden')->all());
        $this->assertSame(0, \App\Models\CuestionarioAlternativa::where('pregunta_id', $p1->id)->count());
    }

    public function test_formulario_muestra_solo_las_alternativas_en_uso_y_permite_agregar_y_eliminar(): void
    {
        $admin = $this->usuario(UsuarioRol::ROL_ADMINISTRADOR);
        $this->crearCuestionario();

        // Pregunta nueva: dos filas
        $html = $this->actingAs($admin)->get($this->url('/preguntas/nueva'))->assertOk()
            ->assertSee('Agregar alternativa')->getContent();
        $this->assertSame(2, substr_count($html, 'name="alternativas['));
        $this->assertSame(2, substr_count($html, 'aria-label="Eliminar la alternativa'));

        // Editar: tantas filas como alternativas guardadas
        $this->actingAs($admin)->post($this->url('/preguntas'), $this->preguntaValida())->assertSessionHasNoErrors();
        $pregunta = CuestionarioPregunta::sole();
        $html = $this->actingAs($admin)->get($this->url("/preguntas/{$pregunta->id}/editar"))->assertOk()->getContent();
        $this->assertSame(3, substr_count($html, 'name="alternativas['));

        // Eliminar una alternativa al editar (el formulario envía la lista renumerada)
        $this->actingAs($admin)->put($this->url("/preguntas/{$pregunta->id}"), $this->preguntaValida([
            'alternativas' => [['texto' => 'Escucha y prioriza'], ['texto' => 'Sube la presión']], 'correcta' => 0,
        ]))->assertSessionHasNoErrors();
        $this->assertSame(['Escucha y prioriza', 'Sube la presión'], $pregunta->fresh()->alternativas->pluck('texto')->all());

        // No se aceptan más de seis
        $siete = array_map(fn ($n) => ['texto' => "Opción {$n}"], range(1, 7));
        $this->actingAs($admin)->put($this->url("/preguntas/{$pregunta->id}"), $this->preguntaValida(['alternativas' => $siete, 'correcta' => 0]))
            ->assertSessionHasErrors('alternativas');
        $this->assertCount(2, $pregunta->fresh()->alternativas);
    }

    public function test_pregunta_de_otro_cuestionario_responde_404(): void
    {
        $admin = $this->usuario(UsuarioRol::ROL_ADMINISTRADOR);
        $this->crearCuestionario();
        $otroModulo = Modulo::create(['programa_id' => $this->programa->id, 'titulo' => 'Otro', 'orden' => 2]);
        $otro = Cuestionario::create(['modulo_id' => $otroModulo->id, 'titulo' => 'Otro', 'estado' => 'borrador', 'exigencia_pct' => 60]);
        $ajena = $otro->preguntas()->create(['orden' => 1, 'tipo' => 'verdadero_falso', 'enunciado' => 'Ajena', 'puntaje' => 1]);

        $this->actingAs($admin)->delete($this->url("/preguntas/{$ajena->id}"))->assertNotFound();
        $this->assertNotNull($ajena->fresh());
    }

    // ── Publicación ──

    public function test_publicar_exige_preguntas_y_bloquea_la_edicion_hasta_despublicar(): void
    {
        $admin = $this->usuario(UsuarioRol::ROL_ADMINISTRADOR);
        $cuestionario = $this->crearCuestionario();

        $this->actingAs($admin)->get($this->url())->assertOk()->assertSee('Agrega al menos una pregunta.');
        $this->actingAs($admin)->post($this->url('/publicar'))->assertSessionHasErrors('cuestionario');
        $this->assertSame('borrador', $cuestionario->fresh()->estado);

        $this->actingAs($admin)->post($this->url('/preguntas'), $this->preguntaValida())->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($this->url('/publicar'))->assertSessionHasNoErrors();
        $cuestionario->refresh();
        $this->assertSame('publicado', $cuestionario->estado);
        $this->assertNotNull($cuestionario->publicado_en);

        // Publicado: no se agregan, editan, mueven ni eliminan preguntas, ni se cambian los datos
        $pregunta = CuestionarioPregunta::sole();
        $this->actingAs($admin)->post($this->url('/preguntas'), $this->preguntaValida())->assertSessionHasErrors('cuestionario');
        $this->actingAs($admin)->delete($this->url("/preguntas/{$pregunta->id}"))->assertSessionHasErrors('cuestionario');
        $this->actingAs($admin)->patch($this->url(), ['titulo' => 'Nuevo'])->assertSessionHasErrors('cuestionario');
        $this->actingAs($admin)->get($this->url('/preguntas/nueva'))->assertRedirect($this->url());
        $this->assertSame(1, CuestionarioPregunta::count());
        $this->assertSame('Evaluación', $cuestionario->fresh()->titulo);

        $this->actingAs($admin)->get($this->url())->assertOk()->assertSee('Despublicar para editar')->assertDontSee('Agregar pregunta');

        $this->actingAs($admin)->post($this->url('/despublicar'))->assertSessionHasNoErrors();
        $this->assertSame('borrador', $cuestionario->fresh()->estado);
        $this->assertNull($cuestionario->fresh()->publicado_en);
    }

    public function test_ficha_muestra_reglas_y_vista_previa_muestra_correctas_solo_si_se_pide(): void
    {
        $admin = $this->usuario(UsuarioRol::ROL_ADMINISTRADOR);
        $this->crearCuestionario();
        $this->actingAs($admin)->post($this->url('/preguntas'), $this->preguntaValida(['puntaje' => 5]))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($this->url('/preguntas'), $this->preguntaValida(['puntaje' => 5, 'enunciado' => 'Otra']))->assertSessionHasNoErrors();

        $this->actingAs($admin)->get($this->url())->assertOk()
            ->assertSee('6 de 10 puntos')
            ->assertSee('Nota y si aprobó');

        $this->actingAs($admin)->get($this->url('/vista-previa'))->assertOk()
            ->assertSee('Escucha y prioriza')->assertDontSee('Respuesta correcta');
        $this->actingAs($admin)->get($this->url('/vista-previa?correctas=1'))->assertOk()
            ->assertSee('Respuesta correcta');
    }
}
