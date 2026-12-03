<?php

namespace Tests\Feature;

use App\Jobs\ProcesarOperacionSysteme;
use App\Models\OperacionSysteme;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\Accesos\ConsultaAccesos;
use App\Support\AdminNavigation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Gestión de accesos (fase 1): listado unificado de accesos por persona y curso, problemas que
 * requieren atención y reintento de operaciones de acceso fallidas. SQLite en memoria, sin red.
 */
class AccesoModuleTest extends TestCase
{
    private int $programaA;
    private int $programaB;
    private int $empresa;
    private int $cohorte;
    private int $siguienteContrato = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquema();

        $this->programaA = DB::table('programa')->insertGetId(['nombre' => 'Liderazgo Consciente', 'id_systeme_curso' => '100']);
        $this->programaB = DB::table('programa')->insertGetId(['nombre' => 'Comunicación Efectiva', 'id_systeme_curso' => '200']);
        $this->empresa = DB::table('empresa')->insertGetId(['rut' => '76086428-5', 'razon_social' => 'Comercial Ficticia SpA']);
        $this->cohorte = DB::table('cohorte')->insertGetId(['programa_id' => $this->programaA, 'nombre' => 'Liderazgo 2026-1']);
    }

    private function crearEsquema(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->timestamp('email_verified_at')->nullable();
            $t->string('password'); $t->boolean('is_active')->default(true); $t->rememberToken(); $t->timestamps();
        });
        Schema::create('persona', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('nombres'); $t->string('apellidos'); $t->string('email');
            $t->string('id_systeme_contacto')->nullable();
        });
        Schema::create('usuario', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id')->nullable()->unique();
            $t->string('proveedor_auth'); $t->string('sujeto_auth'); $t->boolean('activo')->default(true);
        });
        Schema::create('usuario_rol', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('usuario_id'); $t->string('rol');
            $t->bigInteger('empresa_id')->nullable(); $t->bigInteger('empresa_scope')->default(0);
        });
        Schema::create('empresa', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('rut')->unique(); $t->string('razon_social');
        });
        Schema::create('programa', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('nombre'); $t->string('id_systeme_curso')->nullable();
        });
        Schema::create('cohorte', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('programa_id'); $t->bigInteger('empresa_id')->nullable(); $t->string('nombre');
        });
        Schema::create('inscripcion', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->bigInteger('cohorte_id'); $t->bigInteger('empresa_id')->nullable();
            $t->string('id_systeme_inscripcion')->nullable()->unique();
        });
        Schema::create('contrato', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('empresa_id'); $t->bigInteger('programa_id');
        });
        Schema::create('auditoria_acceso', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('usuario_id')->nullable(); $t->bigInteger('empresa_id')->nullable(); $t->string('accion');
            $t->string('recurso'); $t->string('registro_id')->nullable(); $t->dateTime('ocurrido_en', 6)->useCurrent(); $t->string('origen')->default('usuario');
        });

        // Tablas del dominio de accesos con sus migraciones reales
        foreach ([
            '2026_11_06_000100_create_inscripcion_systeme_table',
            '2026_11_25_000100_create_operacion_systeme_table',
            '2026_11_27_000100_create_cupo_contrato_table',
            '2026_11_27_000200_create_licencia_table',
        ] as $m) {
            (require database_path("migrations/{$m}.php"))->up();
        }
    }

    // ── Ayudantes ──

    private function cuentaConRol(?string $rol, ?int $empresaId = null): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $usuario = Usuario::create(['proveedor_auth' => Usuario::PROVEEDOR_LOCAL, 'sujeto_auth' => (string) $user->id, 'activo' => true]);
        if ($rol !== null) {
            UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => $rol, 'empresa_id' => $empresaId]);
        }

        return $user;
    }

    private function admin(): User
    {
        return $this->cuentaConRol(UsuarioRol::ROL_ADMINISTRADOR);
    }

    private function persona(string $nombre, string $apellido = 'Prueba'): int
    {
        return DB::table('persona')->insertGetId([
            'nombres' => $nombre, 'apellidos' => $apellido,
            'email' => strtolower($nombre . '.' . $apellido) . '@ejemplo.test',
        ]);
    }

    private function matriculaSysteme(?int $personaId, int $programaId, string $idMatricula, bool $activa, array $extra = []): int
    {
        $email = $personaId ? DB::table('persona')->where('id', $personaId)->value('email') : "sinvinculo{$idMatricula}@ejemplo.test";

        return DB::table('inscripcion_systeme')->insertGetId($extra + [
            'id_systeme_inscripcion' => $idMatricula,
            'id_systeme_curso' => (string) DB::table('programa')->where('id', $programaId)->value('id_systeme_curso'),
            'curso_nombre_systeme' => 'Curso en Systeme',
            'id_systeme_contacto' => 'c-' . $idMatricula,
            'email_contacto' => $email,
            'access_type' => 'full_access',
            'systeme_activo' => $activa,
            'programa_id' => $programaId,
            'persona_id' => $personaId,
            'vinculacion_estado' => $personaId ? 'vinculada' : 'pendiente',
            'vinculacion_motivo' => $personaId ? null : 'No se encontró una persona con ese correo.',
            'fecha_matricula' => '2026-11-10 10:00:00',
            'primera_sincronizacion_en' => '2026-11-10 10:05:00',
            'sincronizado_en' => '2026-12-01 08:00:00',
        ]);
    }

    private function cupo(int $programaId, ?int $cohorteId = null): int
    {
        $contrato = DB::table('contrato')->insertGetId(['id' => $this->siguienteContrato++, 'empresa_id' => $this->empresa, 'programa_id' => $programaId]);

        return DB::table('cupo_contrato')->insertGetId([
            'contrato_id' => $contrato, 'empresa_id' => $this->empresa, 'programa_id' => $programaId,
            'cohorte_id' => $cohorteId, 'total' => 10, 'vigencia_desde' => '2026-11-01',
        ]);
    }

    private function licencia(int $cupoId, int $personaId, string $estado, ?string $idMatricula): int
    {
        return DB::table('licencia')->insertGetId([
            'cupo_contrato_id' => $cupoId, 'persona_id' => $personaId, 'estado' => $estado,
            'id_systeme_inscripcion' => $idMatricula, 'habilitada_en' => '2026-11-15 09:00:00',
            'suspendida_en' => $estado === 'suspendida' ? '2026-11-20 09:00:00' : null,
            'revocada_en' => $estado === 'revocada' ? '2026-11-20 09:00:00' : null,
        ]);
    }

    private function operacion(string $tipo, string $estado, int $minutosAtras = 0, ?int $personaId = null): OperacionSysteme
    {
        $op = OperacionSysteme::query()->create([
            'tipo' => $tipo, 'estado' => $estado, 'clave_idempotencia' => uniqid($tipo, true),
            'payload' => ['course_id' => '100'], 'intentos' => $estado === 'fallida' ? 8 : 1,
            'ultimo_error' => $estado === 'fallida' ? 'HTTP 500 de Systeme.io' : null,
            'persona_id' => $personaId, 'empresa_id' => $this->empresa, 'disponible_en' => now(),
        ]);
        DB::table('operacion_systeme')->where('id', $op->id)->update(['creada_en' => now()->subMinutes($minutosAtras)]);

        return $op->refresh();
    }

    /** Escenario con un caso de cada estado y origen. @return array<string, int> */
    private function escenario(): array
    {
        $p = [];
        foreach (['ana', 'bruno', 'carla', 'diego', 'elena', 'fede', 'gabi', 'hugo'] as $n) {
            $p[$n] = $this->persona(ucfirst($n));
        }
        $cupo = $this->cupo($this->programaA, $this->cohorte);

        // Directos en Systeme
        $this->matriculaSysteme($p['ana'], $this->programaA, 'M-ANA', true);
        $this->matriculaSysteme($p['bruno'], $this->programaB, 'M-BRUNO', false);
        $this->matriculaSysteme(null, $this->programaB, 'M-SINV', true);

        // Licencia activa con matrícula confirmada: una sola fila (la de Systeme no se duplica)
        $this->licencia($cupo, $p['carla'], 'activa', 'M-CARLA');
        $this->matriculaSysteme($p['carla'], $this->programaA, 'M-CARLA', true);

        // Licencia activa con la matrícula aún en la cola
        $this->licencia($cupo, $p['diego'], 'activa', null);

        // Suspendida y ya dada de baja: la fila antigua de Systeme sigue «activa» (la sincronización
        // no desactiva lo que deja de ver) y no debe marcarse como inconsistente.
        $this->licencia($cupo, $p['elena'], 'suspendida', null);
        $this->matriculaSysteme($p['elena'], $this->programaA, 'M-ELENA', true);

        // Revocada con la baja aún pendiente
        $this->licencia($cupo, $p['fede'], 'revocada', 'M-FEDE');

        // Activa, pero Systeme informa su matrícula inactiva
        $this->licencia($cupo, $p['gabi'], 'activa', 'M-GABI');
        $this->matriculaSysteme($p['gabi'], $this->programaA, 'M-GABI', false);

        // Dos licencias del mismo programa: manda la activa aunque la revocada sea más reciente
        $this->licencia($cupo, $p['hugo'], 'activa', 'M-HUGO');
        $this->licencia($this->cupo($this->programaA), $p['hugo'], 'revocada', null);

        return $p;
    }

    /** @return array<string, string> email => estado */
    private function estados(array $filtros = []): array
    {
        return app(ConsultaAccesos::class)->consulta($filtros)->get()
            ->mapWithKeys(fn ($f) => [$f->email => $f->estado])->all();
    }

    // ── Permisos y menú ──

    public function test_solo_administradores_activos_entran_al_modulo(): void
    {
        $this->get(route('accesos.index'))->assertRedirect();

        $this->actingAs($this->cuentaConRol(UsuarioRol::ROL_FACILITADOR))->get(route('accesos.index'))->assertForbidden();
        $this->actingAs($this->cuentaConRol(null))->get(route('accesos.problemas'))->assertForbidden();
        $this->actingAs($this->cuentaConRol(UsuarioRol::ROL_RRHH, $this->empresa))->get(route('accesos.index'))
            ->assertRedirect(route('portal.inicio'));

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('accesos.index'))->assertOk()->assertSee('Gestión de accesos');
        $this->actingAs($admin)->get(route('accesos.problemas'))->assertOk()->assertSee('Todo en orden');
    }

    public function test_el_menu_muestra_gestion_de_accesos_solo_al_administrador(): void
    {
        $buscar = fn () => collect(AdminNavigation::sections())->flatMap(fn ($s) => $s['items'])->firstWhere('label', 'Gestión de accesos');

        $this->actingAs($this->admin());
        $item = $buscar();
        $this->assertTrue($item['available']);
        $this->assertSame(route('accesos.index'), $item['url']);

        $this->actingAs($this->cuentaConRol(UsuarioRol::ROL_FACILITADOR));
        $this->assertNull($buscar());
    }

    // ── Listado ──

    public function test_unifica_accesos_directos_y_de_licencia_con_su_estado(): void
    {
        $this->escenario();

        $esperado = [
            'ana.prueba@ejemplo.test'       => 'activo',
            'bruno.prueba@ejemplo.test'     => 'inactivo',
            'carla.prueba@ejemplo.test'     => 'activo',
            'diego.prueba@ejemplo.test'     => 'pendiente',
            'elena.prueba@ejemplo.test'     => 'suspendido',
            'fede.prueba@ejemplo.test'      => 'revocado',
            'gabi.prueba@ejemplo.test'      => 'inconsistente',
            'hugo.prueba@ejemplo.test'      => 'activo',
            'sinvinculoM-SINV@ejemplo.test' => 'activo',
        ];
        $obtenido = $this->estados();
        ksort($obtenido);
        $this->assertSame($esperado, $obtenido);

        // Una fila por persona y curso: 9, aunque haya 6 matrículas en Systeme y 7 licencias
        $this->assertCount(9, app(ConsultaAccesos::class)->consulta()->get());

        $totales = app(ConsultaAccesos::class)->totales();
        $this->assertSame(9, $totales['total']);
        $this->assertSame(4, $totales['activo']);
        $this->assertSame(1, $totales['pendiente']);
        $this->assertSame(1, $totales['suspendido']);
        $this->assertSame(1, $totales['revocado']);
        $this->assertSame(1, $totales['inactivo']);
        $this->assertSame(1, $totales['inconsistente']);
        // 1 inconsistente + 1 acceso activo sin persona vinculada
        $this->assertSame(2, $totales['problemas']);
    }

    public function test_la_licencia_muestra_empresa_cohorte_y_origen(): void
    {
        $p = $this->escenario();

        $carla = app(ConsultaAccesos::class)->consulta(['q' => 'Carla'])->first();
        $this->assertSame('licencia', $carla->origen);
        $this->assertSame('Comercial Ficticia SpA', $carla->empresa_nombre);
        $this->assertSame('Liderazgo 2026-1', $carla->cohorte_nombre);
        $this->assertSame('Liderazgo Consciente', $carla->programa_nombre);
        $this->assertStringStartsWith('2026-11-10 10:00', (string) $carla->fecha_matricula);

        // Systeme.io no informa la fecha de matrícula: la directa usa la primera sincronización
        $this->matriculaSysteme($this->persona('Iris'), $this->programaB, 'M-IRIS', true, ['fecha_matricula' => null]);
        $iris = app(ConsultaAccesos::class)->consulta(['q' => 'Iris'])->first();
        $this->assertStringStartsWith('2026-11-10 10:05', (string) $iris->fecha_matricula);

        $this->actingAs($this->admin())->get(route('accesos.index'))
            ->assertOk()
            ->assertSee('Carla Prueba')
            ->assertSee('Empresa (licencia)')
            ->assertSee('Directo (Systeme)')
            ->assertSee('Sin persona vinculada')
            ->assertSee('Baja en Systeme pendiente')
            ->assertSee('data-estado="inconsistente"', false)
            ->assertSee('data-problemas="2"', false);
    }

    public function test_filtra_por_estado_origen_empresa_curso_cohorte_y_texto(): void
    {
        $this->escenario();

        $this->assertSame(['diego.prueba@ejemplo.test'], array_keys($this->estados(['estado' => 'pendiente'])));
        $this->assertCount(3, $this->estados(['origen' => 'systeme']));
        $this->assertCount(6, $this->estados(['origen' => 'licencia']));
        $this->assertCount(6, $this->estados(['empresa' => (string) $this->empresa]));
        $this->assertCount(3, $this->estados(['empresa' => 'sin_empresa']));
        $this->assertCount(2, $this->estados(['programa' => (string) $this->programaB]));
        // Hugo usa la licencia activa, cuyo cupo tiene la cohorte
        $this->assertCount(6, $this->estados(['cohorte' => (string) $this->cohorte]));
        $this->assertSame(['gabi.prueba@ejemplo.test'], array_keys($this->estados(['q' => 'gabi'])));
        // Valores desconocidos no filtran
        $this->assertCount(9, $this->estados(['estado' => 'otro', 'origen' => 'x', 'programa' => 'abc']));

        $this->actingAs($this->admin())->get(route('accesos.index', ['estado' => 'revocado']))
            ->assertOk()->assertSee('Fede Prueba')->assertDontSee('Ana Prueba');
    }

    public function test_pagina_y_ordena_el_listado(): void
    {
        foreach (range(1, 25) as $i) {
            $this->matriculaSysteme($this->persona('Alumno', sprintf('N%02d', $i)), $this->programaA, "M-{$i}", true);
        }

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('accesos.index', ['sort' => 'persona', 'dir' => 'asc']))
            ->assertOk()->assertSee('Alumno N01')->assertDontSee('Alumno N21')->assertSee('de <span class="text-slate-200 font-medium">25</span> accesos', false);
        $this->actingAs($admin)->get(route('accesos.index', ['sort' => 'persona', 'dir' => 'asc', 'page' => 2]))
            ->assertOk()->assertSee('Alumno N25')->assertDontSee('Alumno N01');
    }

    // ── Requiere atención ──

    public function test_problemas_muestra_operaciones_fallidas_y_atascadas_inconsistencias_y_sin_vincular(): void
    {
        $p = $this->escenario();
        $fallida = $this->operacion('matricular', OperacionSysteme::ESTADO_FALLIDA, 5, $p['diego']);
        $atascada = $this->operacion('dar_de_baja_matricula', OperacionSysteme::ESTADO_PENDIENTE, 90, $p['fede']);
        $reciente = $this->operacion('matricular', OperacionSysteme::ESTADO_PENDIENTE, 10);
        $otroTipo = $this->operacion('crear_etiqueta', OperacionSysteme::ESTADO_FALLIDA, 5);
        $completada = $this->operacion('matricular', OperacionSysteme::ESTADO_COMPLETADA, 300);

        $ids = app(ConsultaAccesos::class)->operacionesConProblemas()->pluck('id')->all();
        $this->assertSame([$fallida->id, $atascada->id], $ids);
        $this->assertSame(4, app(ConsultaAccesos::class)->totales()['problemas']);

        $this->actingAs($this->admin())->get(route('accesos.problemas'))
            ->assertOk()
            ->assertSee('data-operacion="' . $fallida->id . '"', false)
            ->assertSee('data-operacion="' . $atascada->id . '"', false)
            ->assertDontSee('data-operacion="' . $reciente->id . '"', false)
            ->assertDontSee('data-operacion="' . $otroTipo->id . '"', false)
            ->assertDontSee('data-operacion="' . $completada->id . '"', false)
            ->assertSee(route('accesos.operaciones.reintentar', $fallida), false)
            ->assertDontSee(route('accesos.operaciones.reintentar', $atascada), false)
            ->assertSee('HTTP 500 de Systeme.io')
            ->assertSee('Gabi Prueba')
            ->assertSee('sinvinculoM-SINV@ejemplo.test')
            ->assertDontSee('Todo en orden');
    }

    // ── Reintentar ──

    public function test_reintentar_reencola_una_operacion_de_acceso_fallida_y_la_audita(): void
    {
        Queue::fake();
        $persona = $this->persona('Diego');
        $op = $this->operacion('matricular', OperacionSysteme::ESTADO_FALLIDA, 5, $persona);

        $this->actingAs($this->admin())->post(route('accesos.operaciones.reintentar', $op))
            ->assertRedirect(route('accesos.problemas'))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'reenviada a la cola'));

        $op->refresh();
        $this->assertSame(OperacionSysteme::ESTADO_PENDIENTE, $op->estado);
        $this->assertSame(11, $op->max_intentos);
        Queue::assertPushed(ProcesarOperacionSysteme::class);
        $this->assertDatabaseHas('auditoria_acceso', [
            'accion' => 'modificacion', 'recurso' => 'operacion_systeme.reintento',
            'registro_id' => (string) $op->id, 'empresa_id' => $this->empresa,
        ]);
    }

    public function test_reintentar_rechaza_operaciones_no_fallidas_ajenas_al_acceso_o_sin_permiso(): void
    {
        Queue::fake();
        $admin = $this->admin();

        $pendiente = $this->operacion('matricular', OperacionSysteme::ESTADO_PENDIENTE, 90);
        $this->actingAs($admin)->post(route('accesos.operaciones.reintentar', $pendiente))
            ->assertRedirect(route('accesos.problemas'))
            ->assertSessionHasErrors('operacion');
        $this->assertSame(OperacionSysteme::ESTADO_PENDIENTE, $pendiente->refresh()->estado);

        $etiqueta = $this->operacion('crear_etiqueta', OperacionSysteme::ESTADO_FALLIDA, 5);
        $this->actingAs($admin)->post(route('accesos.operaciones.reintentar', $etiqueta))->assertNotFound();
        $this->assertSame(OperacionSysteme::ESTADO_FALLIDA, $etiqueta->refresh()->estado);

        $fallida = $this->operacion('matricular', OperacionSysteme::ESTADO_FALLIDA, 5);
        $this->actingAs($this->cuentaConRol(UsuarioRol::ROL_FACILITADOR))
            ->post(route('accesos.operaciones.reintentar', $fallida))->assertForbidden();
        $this->assertSame(OperacionSysteme::ESTADO_FALLIDA, $fallida->refresh()->estado);

        Queue::assertNothingPushed();
        $this->assertDatabaseCount('auditoria_acceso', 0);
    }
}
