<?php

namespace Tests\Feature;

use App\Models\EcResultadoLiderazgo;
use App\Models\EcResultadoQuiz;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\EvaluacionesEc\PanelEjecutivoEc;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Panel ejecutivo de Evolución Consciente: solo agregados y con un mínimo de 3 personas. */
class PanelEjecutivoEcTest extends TestCase
{
    private int $secuencia = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 12:00:00');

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
        (require database_path('migrations/2026_12_10_000200_create_ec_correo_excluido_table.php'))->up();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(string $rol): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $usuario = Usuario::create(['proveedor_auth' => 'local', 'sujeto_auth' => (string) $user->id, 'activo' => true]);
        UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => $rol]);

        return $user;
    }

    /** @param  array{0: int, 1: int}  $dims  puntajes de D1 y D2 (0, 10 o 20) */
    private function quiz(string $correo, float $puntaje, array $dims, array $extra = []): EcResultadoQuiz
    {
        return EcResultadoQuiz::create($extra + [
            'id_externo' => 'EC-' . str_pad((string) ++$this->secuencia, 4, '0', STR_PAD_LEFT), 'correo' => $correo,
            'empresa_texto' => 'Meneghello', 'modulo' => 'El Gobernador', 'medicion' => 'inicial', 'fecha' => '2026-12-01 10:00:00',
            'puntaje' => $puntaje, 'validacion' => 'aprobado', 'entrega' => 'Enviado', 'sincronizado_en' => now(),
            'dimensiones' => [
                ['codigo' => 'D1', 'nombre' => 'Autonomía y delegación', 'puntaje' => $dims[0], 'lectura' => 'x'],
                ['codigo' => 'D2', 'nombre' => 'Claridad estructural y coordinación', 'puntaje' => $dims[1], 'lectura' => 'x'],
            ],
        ]);
    }

    private function liderazgo(string $correo, array $dims, array $extra = []): EcResultadoLiderazgo
    {
        return EcResultadoLiderazgo::create($extra + [
            'id_externo' => 'LID-' . str_pad((string) ++$this->secuencia, 4, '0', STR_PAD_LEFT), 'correo' => $correo,
            'empresa_texto' => 'Meneghello', 'fecha' => '2026-12-02 10:00:00', 'validacion' => 'pendiente',
            'sincronizado_en' => now(), 'dimensiones' => $dims,
        ]);
    }

    public function test_promedios_niveles_y_dimensiones_con_tres_o_mas_personas(): void
    {
        $this->quiz('a@m.test', 60, [10, 10]);
        $this->quiz('b@m.test', 80, [20, 10]);
        $this->quiz('c@m.test', 100, [20, 20]);
        $this->quiz('retirado@m.test', 0, [0, 0], ['retirado_en' => now()]);   // anulada en la planilla: no cuenta

        $this->liderazgo('a@m.test', ['D01' => 85.0, 'D02' => 30.0]);
        $this->liderazgo('b@m.test', ['D01' => 75.0, 'D02' => 50.0]);
        $this->liderazgo('c@m.test', ['D01' => 79.6, 'D02' => 41.7]);

        $datos = app(PanelEjecutivoEc::class)->datos();
        $m = $datos['modulos'][0];

        $this->assertSame(3, $m['n']);
        $this->assertTrue($m['suficiente']);
        $this->assertSame(80.0, $m['promedio']);
        $this->assertSame([0, 1, 1, 1], array_column($m['niveles'], 'cantidad'));
        $this->assertSame([16.7, 13.3], array_column($m['dimensiones'], 'promedio'));
        $this->assertSame(['Autonomía y delegación', 'Claridad estructural y coordinación'], array_column($m['dimensiones'], 'nombre'));

        $l = $datos['liderazgo'];
        $this->assertTrue($l['suficiente']);
        $this->assertCount(12, $l['dimensiones']);
        $this->assertSame(79.9, $l['dimensiones'][0]['promedio']);
        // 79,6 se redondea a 80 → Fortaleza declarada (rangos sobre el puntaje redondeado)
        $this->assertSame([0, 0, 1, 2], array_column($l['dimensiones'][0]['distribucion'], 'cantidad'));
        $this->assertSame([1, 2, 0, 0], array_column($l['dimensiones'][1]['distribucion'], 'cantidad'));
        $this->assertNull($l['dimensiones'][2]['promedio']);   // D03 sin datos

        $html = $this->actingAs($this->usuario(UsuarioRol::ROL_ADMINISTRADOR))->get('/evaluaciones-ec/panel')
            ->assertOk()->assertSee('Panel ejecutivo')->assertSee('80,0')->assertSee('16,7')->assertSee('79,9')
            ->assertSee('Fortaleza declarada')->getContent();
        $this->assertStringNotContainsString('@m.test', $html, 'El panel ejecutivo no muestra correos');
    }

    public function test_con_menos_de_tres_personas_no_se_calcula_nada(): void
    {
        $this->quiz('a@m.test', 60, [10, 10]);
        $this->quiz('b@m.test', 90, [20, 20]);
        $this->quiz('b@m.test', 40, [0, 10], ['fecha' => '2026-12-05 10:00:00']);   // misma persona: cuenta una vez (la primera)
        $this->liderazgo('a@m.test', ['D01' => 85.0]);
        $this->liderazgo('b@m.test', ['D01' => 75.0]);

        $datos = app(PanelEjecutivoEc::class)->datos();
        $this->assertSame(2, $datos['modulos'][0]['n']);
        $this->assertFalse($datos['modulos'][0]['suficiente']);
        $this->assertNull($datos['modulos'][0]['promedio']);
        $this->assertSame([], $datos['modulos'][0]['dimensiones']);
        $this->assertFalse($datos['liderazgo']['suficiente']);
        $this->assertSame([], $datos['liderazgo']['dimensiones']);

        $this->actingAs($this->usuario(UsuarioRol::ROL_ADMINISTRADOR))->get('/evaluaciones-ec/panel')->assertOk()
            ->assertSee('se necesitan al menos 3')->assertSee('nunca muestra resultados individuales')
            ->assertDontSee('75,0')->assertDontSee('85,0')->assertDontSee('data-promedio', false);
    }

    public function test_filtro_por_empresa_agrupa_variantes_del_nombre(): void
    {
        $this->quiz('a@m.test', 60, [10, 10]);
        $this->quiz('b@m.test', 80, [20, 10], ['empresa_texto' => ' MENEGHELLO ']);
        $this->quiz('c@m.test', 100, [20, 20], ['empresa_texto' => 'Meneghello']);
        $this->quiz('x@otra.test', 20, [0, 0], ['empresa_texto' => 'Otra Empresa']);

        $panel = app(PanelEjecutivoEc::class);
        $todas = $panel->datos();
        $this->assertSame(['meneghello' => 'Meneghello', 'otra empresa' => 'Otra Empresa'], $todas['empresas']);
        $this->assertSame(4, $todas['modulos'][0]['n']);
        $this->assertCount(2, $todas['participacion']);

        $meneghello = $panel->datos('meneghello');
        $this->assertSame('Meneghello', $meneghello['empresaNombre']);
        $this->assertSame(3, $meneghello['modulos'][0]['n']);
        $this->assertSame(80.0, $meneghello['modulos'][0]['promedio']);
        $this->assertSame([['empresa' => 'Meneghello', 'personas_quiz' => 3, 'respuestas_quiz' => 3, 'personas_liderazgo' => 0]], $meneghello['participacion']);

        $otra = $panel->datos('otra empresa');
        $this->assertFalse($otra['modulos'][0]['suficiente']);

        $this->assertNull($panel->datos('no-existe')['empresa'], 'Una clave desconocida muestra todas las empresas');

        $this->actingAs($this->usuario(UsuarioRol::ROL_ADMINISTRADOR))->get('/evaluaciones-ec/panel?empresa=meneghello')
            ->assertOk()->assertSee('Panel ejecutivo · Meneghello');
    }

    public function test_medicion_a_90_dias_y_quienes_esperan_la_final(): void
    {
        foreach (['a', 'b', 'c'] as $i => $p) {
            $this->quiz("$p@m.test", 60, [10, 10], ['fecha' => '2026-09-01 10:00:00']);
            $this->quiz("$p@m.test", 80 + $i * 10, [20, 10], ['fecha' => '2026-11-15 10:00:00', 'medicion' => 'final']);
        }
        $this->quiz('d@m.test', 70, [10, 20], ['fecha' => '2026-09-20 10:00:00']);   // 81 días: ya puede rendir la final
        $this->quiz('e@m.test', 50, [10, 0], ['fecha' => '2026-12-01 10:00:00']);    // 9 días: aún no

        $datos = app(PanelEjecutivoEc::class)->datos();
        $a = $datos['avance'][0];

        $this->assertSame(3, $a['pares']);
        $this->assertTrue($a['suficiente']);
        $this->assertSame(60.0, $a['inicial']);
        $this->assertSame(90.0, $a['final']);
        $this->assertSame(30.0, $a['cambio']);
        $this->assertSame(2, $a['esperando']);
        $this->assertSame(1, $a['listos']);
        $this->assertSame([10.0, 0.0], array_column($a['dimensiones'], 'cambio'));

        // La medición final no se mezcla con los resultados por módulo
        $this->assertSame(5, $datos['modulos'][0]['n']);
        $this->assertSame(60.0, $datos['modulos'][0]['promedio']);

        $this->actingAs($this->usuario(UsuarioRol::ROL_ADMINISTRADOR))->get('/evaluaciones-ec/panel')->assertOk()
            ->assertSee('60,0')->assertSee('90,0')->assertSee('+30,0')->assertSee('2 personas esperan la evaluación final');
    }

    public function test_estado_de_los_informes(): void
    {
        $this->quiz('a@m.test', 60, [10, 10], ['validacion' => 'pendiente', 'entrega' => null]);
        $this->quiz('b@m.test', 60, [10, 10], ['validacion' => 'aprobado', 'entrega' => null]);
        $this->quiz('c@m.test', 60, [10, 10], ['validacion' => 'aprobado', 'entrega' => 'Enviado (prueba) 10-12-2026']);
        $this->quiz('d@m.test', 60, [10, 10], ['validacion' => 'aprobado', 'entrega' => 'Error: sin PDF']);
        $this->liderazgo('a@m.test', ['D01' => 50.0]);

        $datos = app(PanelEjecutivoEc::class)->datos();

        $this->assertSame(['pendientes' => 1, 'por_entregar' => 2, 'entregados' => 1, 'total' => 4], $datos['flujo']['quizzes']);
        $this->assertSame(['pendientes' => 1, 'por_entregar' => 0, 'entregados' => 0, 'total' => 1], $datos['flujo']['liderazgo']);
        $this->assertSame(2, $datos['resumen']['pendientes']);
        $this->assertSame(1, $datos['resumen']['entregados']);
    }

    public function test_acceso_y_pagina_vacia(): void
    {
        $admin = $this->usuario(UsuarioRol::ROL_ADMINISTRADOR);
        $this->actingAs($admin)->get('/evaluaciones-ec/panel')->assertOk()->assertSee('Todavía no hay resultados activos');

        $this->actingAs($this->usuario(UsuarioRol::ROL_FACILITADOR))->get('/evaluaciones-ec/panel')->assertForbidden();
        $this->post('/logout');
        $this->get('/evaluaciones-ec/panel')->assertRedirect('/login');
    }
}
