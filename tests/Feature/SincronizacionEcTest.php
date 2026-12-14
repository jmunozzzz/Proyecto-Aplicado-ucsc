<?php

namespace Tests\Feature;

use App\Models\EcResultadoLiderazgo;
use App\Models\EcResultadoQuiz;
use App\Models\EcSincronizacion;
use App\Models\Persona;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Sincronización de resultados de Evolución Consciente (doGet) y su página en el panel. */
class SincronizacionEcTest extends TestCase
{
    private const URL = 'https://script.google.com/macros/s/ficticio/exec';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.evaluaciones_ec.url' => self::URL, 'services.evaluaciones_ec.token' => str_repeat('a', 64)]);

        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->timestamp('email_verified_at')->nullable();
            $t->string('password'); $t->boolean('is_active')->default(true); $t->rememberToken(); $t->timestamps();
        });
        Schema::create('persona', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('nombres'); $t->string('apellidos'); $t->string('email')->nullable();
        });
        Schema::create('usuario', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('persona_id')->nullable(); $t->string('proveedor_auth'); $t->string('sujeto_auth'); $t->boolean('activo')->default(true);
        });
        Schema::create('usuario_rol', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('usuario_id'); $t->string('rol'); $t->unsignedBigInteger('empresa_id')->nullable(); $t->unsignedBigInteger('empresa_scope')->default(0);
        });
        (require database_path('migrations/2026_12_10_000100_create_ec_resultados_tables.php'))->up();
        Schema::create('empresa', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('rut'); $t->string('razon_social'); $t->string('nombre_fantasia')->nullable();
        });
        (require database_path('migrations/2026_12_10_000200_create_ec_correo_excluido_table.php'))->up();
        (require database_path('migrations/2026_12_11_000100_create_ec_empresa_planilla_table.php'))->up();
    }

    private function usuario(string $rol): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $usuario = Usuario::create(['proveedor_auth' => 'local', 'sujeto_auth' => (string) $user->id, 'activo' => true]);
        UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => $rol]);

        return $user;
    }

    private function quiz(string $id, string $correo, float $puntaje = 80, string $validacion = 'Aprobado', string $medicion = 'Inicial'): array
    {
        return ['id' => $id, 'correo' => $correo, 'empresa' => 'Meneghello', 'modulo' => 'El Gobernador', 'fecha' => '2026-12-09T14:30:00.000Z',
            'medicion' => $medicion, 'puntaje' => $puntaje, 'nivel' => 'Dominio satisfactorio', 'validacion' => $validacion, 'entrega' => 'Enviado',
            'dimensiones' => ['Autonomía y delegación', 20, 'Fortaleza', 'Claridad estructural y coordinación', 10, 'En consolidación']];
    }

    private function respuesta(array $quizzes, array $liderazgo = []): array
    {
        return [
            'ok' => true, 'version' => 1, 'generado_en' => '2026-12-10T15:00:00.000Z',
            'quizzes' => ['encabezados_dimensiones' => ['D1 Nombre', 'D1 Puntaje', 'D1 Lectura', 'D2 Nombre', 'D2 Puntaje', 'D2 Lectura'], 'filas' => $quizzes],
            'liderazgo' => ['dimensiones' => [['codigo' => 'D01', 'nombre' => 'Representación del equipo'], ['codigo' => 'D02', 'nombre' => 'Tolerancia a la incertidumbre']],
                'filas' => $liderazgo],
        ];
    }

    private function falsear(array ...$respuestas): void
    {
        $secuencia = Http::sequence();
        foreach ($respuestas as $r) {
            $secuencia->push($r);
        }
        Http::fake([self::URL . '*' => $secuencia]);
    }

    public function test_copia_quizzes_y_liderazgo_vincula_por_correo_y_registra_la_vuelta(): void
    {
        $ana = Persona::create(['nombres' => 'Ana', 'apellidos' => 'Rojas', 'email' => ' Ana@Meneghello.test ']);
        $this->falsear($this->respuesta(
            [$this->quiz('EC-0004', 'ana@meneghello.test'), $this->quiz('EC-0005', 'desconocido@meneghello.test', 55, 'Pendiente', 'Final')],
            [['id' => 'LID-0005', 'correo' => 'ana@meneghello.test', 'cargo' => 'Jefa de turno', 'empresa' => 'Meneghello', 'fecha' => '2026-12-08T10:00:00.000Z',
              'validacion' => 'Pendiente', 'entrega' => '', 'dimensiones' => ['D01' => 75.0, 'D02' => 58.3, 'X99' => 1]]],
        ));

        $this->artisan('ec:sincronizar')
            ->expectsOutput('Sincronizado. Quizzes vigentes: 2 · Liderazgo vigentes: 1.')
            ->expectsOutput('Nuevos: 3 · Actualizados: 0 · Retirados: 0 · Sin vincular a una persona: 1.')
            ->assertSuccessful();

        $q = EcResultadoQuiz::where('id_externo', 'EC-0004')->sole();
        $this->assertSame($ana->id, (int) $q->persona_id);
        $this->assertSame('inicial', $q->medicion);
        $this->assertSame('aprobado', $q->validacion);
        $this->assertSame('80.00', $q->puntaje);
        $this->assertSame([
            ['codigo' => 'D1', 'nombre' => 'Autonomía y delegación', 'puntaje' => 20, 'lectura' => 'Fortaleza'],
            ['codigo' => 'D2', 'nombre' => 'Claridad estructural y coordinación', 'puntaje' => 10, 'lectura' => 'En consolidación'],
        ], $q->dimensiones);

        $sinPersona = EcResultadoQuiz::where('id_externo', 'EC-0005')->sole();
        $this->assertNull($sinPersona->persona_id);
        $this->assertSame(['final', 'pendiente'], [$sinPersona->medicion, $sinPersona->validacion]);

        $l = EcResultadoLiderazgo::sole();
        $this->assertSame($ana->id, (int) $l->persona_id);
        $this->assertSame(['D01' => 75, 'D02' => 58.3], $l->dimensiones);
        $this->assertNull($l->entrega);

        $s = EcSincronizacion::sole();
        $this->assertSame(['ok', 'programada', 2, 1, 1], [$s->estado, $s->origen, $s->quizzes, $s->liderazgo, $s->sin_vincular]);
        $this->assertSame('D01', $s->dimensiones_liderazgo[0]['codigo']);
    }

    public function test_actualiza_retira_reactiva_y_vuelve_a_intentar_el_vinculo(): void
    {
        $this->falsear(
            $this->respuesta([$this->quiz('EC-0004', 'luis@meneghello.test', 70), $this->quiz('EC-0006', 'ana@meneghello.test')]),
            // EC-0004 cambia de puntaje y EC-0006 se anula (deja de venir)
            $this->respuesta([$this->quiz('EC-0004', 'luis@meneghello.test', 90)]),
            // EC-0006 vuelve; Luis ya existe como persona
            $this->respuesta([$this->quiz('EC-0004', 'luis@meneghello.test', 90), $this->quiz('EC-0006', 'ana@meneghello.test')]),
        );

        $this->artisan('ec:sincronizar')->assertSuccessful();
        $this->artisan('ec:sincronizar')
            ->expectsOutput('Nuevos: 0 · Actualizados: 1 · Retirados: 1 · Sin vincular a una persona: 1.')->assertSuccessful();
        $this->assertSame('90.00', EcResultadoQuiz::where('id_externo', 'EC-0004')->value('puntaje'));
        $this->assertNotNull(EcResultadoQuiz::where('id_externo', 'EC-0006')->value('retirado_en'));
        $this->assertSame(1, EcResultadoQuiz::vigentes()->count());

        $luis = Persona::create(['nombres' => 'Luis', 'apellidos' => 'Soto', 'email' => 'luis@meneghello.test']);
        $this->artisan('ec:sincronizar')->assertSuccessful();
        $this->assertNull(EcResultadoQuiz::where('id_externo', 'EC-0006')->value('retirado_en'));
        $this->assertSame($luis->id, (int) EcResultadoQuiz::where('id_externo', 'EC-0004')->value('persona_id'));
        $this->assertSame(2, EcResultadoQuiz::vigentes()->count());
    }

    public function test_correo_de_dos_personas_no_se_vincula(): void
    {
        Persona::create(['nombres' => 'Ana', 'apellidos' => 'Uno', 'email' => 'ana@meneghello.test']);
        Persona::create(['nombres' => 'Ana', 'apellidos' => 'Dos', 'email' => 'ANA@meneghello.test']);
        $this->falsear($this->respuesta([$this->quiz('EC-0004', 'ana@meneghello.test')]));

        $this->artisan('ec:sincronizar')->assertSuccessful();
        $this->assertNull(EcResultadoQuiz::sole()->persona_id);
    }

    public function test_un_error_del_origen_no_toca_lo_copiado_y_queda_registrado(): void
    {
        $this->falsear(
            $this->respuesta([$this->quiz('EC-0004', 'ana@meneghello.test')]),
            ['ok' => false, 'error' => 'no_autorizado'],
        );

        $this->artisan('ec:sincronizar')->assertSuccessful();
        $this->artisan('ec:sincronizar')->expectsOutputToContain('rechazó el token')->assertFailed();

        $this->assertSame(1, EcResultadoQuiz::vigentes()->count());
        $this->assertSame(['ok', 'error'], EcSincronizacion::orderBy('id')->pluck('estado')->all());
    }

    public function test_pagina_del_panel_y_boton_sincronizar(): void
    {
        $this->falsear($this->respuesta([$this->quiz('EC-0004', 'nadie@meneghello.test', 80, 'Pendiente')]));
        $admin = $this->usuario(UsuarioRol::ROL_ADMINISTRADOR);

        $this->actingAs($admin)->get('/evaluaciones-ec')->assertOk()->assertSee('Todavía no se ha sincronizado');
        $this->actingAs($admin)->post('/evaluaciones-ec/sincronizar')->assertRedirect('/evaluaciones-ec')->assertSessionHas('status');

        $this->actingAs($admin)->get('/evaluaciones-ec')->assertOk()
            ->assertSee('nadie@meneghello.test')->assertSee('Pendiente de aprobación')->assertSee('El Gobernador · Inicial')
            ->assertSee('Manual');
        $this->assertSame('manual', EcSincronizacion::sole()->origen);

        // Un facilitador no ve datos personales ni sincroniza
        $facilitador = $this->usuario(UsuarioRol::ROL_FACILITADOR);
        $this->actingAs($facilitador)->get('/evaluaciones-ec')->assertForbidden();
        $this->actingAs($facilitador)->post('/evaluaciones-ec/sincronizar')->assertForbidden();
        $this->post('/logout');
        $this->get('/evaluaciones-ec')->assertRedirect('/login');
    }
}
