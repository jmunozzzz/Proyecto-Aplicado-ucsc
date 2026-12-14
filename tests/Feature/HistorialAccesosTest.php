<?php

namespace Tests\Feature;

use App\Models\InscripcionSysteme;
use App\Models\OperacionSysteme;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\Accesos\RegistroEventosSync;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Historial de accesos (fase 3): línea de tiempo unificada de accesos dados o quitados a mano, por
 * licencia de empresa, por reglas automáticas y directamente en Systeme.io. SQLite en memoria, sin red.
 */
class HistorialAccesosTest extends TestCase
{
    private int $programaA;
    private int $programaB;
    private int $empresa;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.systeme.api_key', 'test-api-key-no-real');
        $this->crearEsquema();

        $this->programaA = DB::table('programa')->insertGetId(['nombre' => 'Liderazgo Consciente', 'id_systeme_curso' => '100']);
        $this->programaB = DB::table('programa')->insertGetId(['nombre' => 'Comunicación Efectiva', 'id_systeme_curso' => '200']);
        $this->empresa = DB::table('empresa')->insertGetId(['rut' => '76086428-5', 'razon_social' => 'Comercial Ficticia SpA']);
    }

    private function crearEsquema(bool $conEventosSync = true): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->timestamp('email_verified_at')->nullable();
            $t->string('password'); $t->boolean('is_active')->default(true); $t->rememberToken(); $t->timestamps();
        });
        Schema::create('persona', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('nombres'); $t->string('apellidos'); $t->string('email');
            $t->string('telefono')->nullable(); $t->string('id_systeme_contacto')->nullable();
            $t->dateTime('anonimizada_en')->nullable(); $t->dateTime('bloqueada_en')->nullable();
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

        foreach ([
            '2026_11_06_000100_create_inscripcion_systeme_table',
            '2026_11_25_000100_create_operacion_systeme_table',
            '2026_11_27_000100_create_cupo_contrato_table',
            '2026_11_27_000200_create_licencia_table',
            '2026_11_27_000300_create_licencia_movimiento_table',
            '2026_12_03_000100_add_etiquetas_acceso_to_programa_table',
            '2026_12_03_000200_create_acceso_movimiento_table',
        ] as $m) {
            (require database_path("migrations/{$m}.php"))->up();
        }

        if ($conEventosSync) {
            $this->migrarEventosSync();
        }
    }

    private function migrarEventosSync(): void
    {
        (require database_path('migrations/2026_12_14_000100_create_acceso_evento_sync_table.php'))->up();
    }

    // ── Ayudantes ──

    private function cuentaConRol(?string $rol, string $nombre = 'Admin Prueba'): User
    {
        $user = User::factory()->create(['is_active' => true, 'name' => $nombre]);
        $usuario = Usuario::create(['proveedor_auth' => Usuario::PROVEEDOR_LOCAL, 'sujeto_auth' => (string) $user->id, 'activo' => true]);
        if ($rol !== null) {
            UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => $rol]);
        }

        return $user;
    }

    private function usuarioDe(User $user): int
    {
        return (int) $user->usuarioDominio()->id;
    }

    private function persona(string $nombre, string $apellido = 'Prueba'): int
    {
        return DB::table('persona')->insertGetId([
            'nombres' => $nombre, 'apellidos' => $apellido,
            'email' => strtolower($nombre . '.' . $apellido) . '@ejemplo.test',
        ]);
    }

    private function matricula(?int $personaId, int $programaId, string $id, bool $activa, ?string $fecha = '2026-11-10 10:00:00'): InscripcionSysteme
    {
        return InscripcionSysteme::query()->forceCreate([
            'id_systeme_inscripcion' => $id,
            'id_systeme_curso' => (string) DB::table('programa')->where('id', $programaId)->value('id_systeme_curso'),
            'curso_nombre_systeme' => 'Curso en Systeme',
            'id_systeme_contacto' => 'c-' . $id,
            'email_contacto' => 'm' . $id . '@ejemplo.test',
            'access_type' => 'full_access',
            'systeme_activo' => $activa,
            'programa_id' => $programaId,
            'persona_id' => $personaId,
            'vinculacion_estado' => $personaId ? 'vinculada' : 'pendiente',
            'fecha_matricula' => $fecha,
            'primera_sincronizacion_en' => '2026-11-10 10:05:00',
            'sincronizado_en' => '2026-12-01 08:00:00',
        ]);
    }

    private function operacion(string $tipo, array $payload, string $estado = 'completada', array $extra = []): int
    {
        return DB::table('operacion_systeme')->insertGetId($extra + [
            'tipo' => $tipo, 'estado' => $estado, 'clave_idempotencia' => uniqid($tipo, true),
            'payload' => json_encode($payload), 'respuesta' => $extra['respuesta'] ?? null,
            'intentos' => 1, 'disponible_en' => now(),
        ]);
    }

    /** Un movimiento de cada fuente, en fechas distintas. @return array<string, int> */
    private function escenario(User $admin): array
    {
        $p = ['ana' => $this->persona('Ana', 'Rojas'), 'bruno' => $this->persona('Bruno', 'Soto'),
              'carla' => $this->persona('Carla', 'Vera'), 'diego' => $this->persona('Diego', 'Mora')];

        // 1. Manual: acceso directo dado por el administrador
        $opManual = $this->operacion('matricular', ['course_id' => '100'], 'completada', ['referencia_tipo' => 'acceso_movimiento', 'referencia_id' => 1]);
        DB::table('acceso_movimiento')->insert([
            'id' => 1, 'persona_id' => $p['ana'], 'programa_id' => $this->programaA, 'accion' => 'otorgar',
            'motivo' => 'Beca de la fundación', 'operacion_id' => $opManual, 'usuario_id' => $this->usuarioDe($admin),
            'ocurrido_en' => '2026-12-01 09:00:00',
        ]);

        // 2. Licencia de empresa suspendida por el sistema (sin responsable)
        $cupo = DB::table('cupo_contrato')->insertGetId([
            'contrato_id' => DB::table('contrato')->insertGetId(['empresa_id' => $this->empresa, 'programa_id' => $this->programaB]),
            'empresa_id' => $this->empresa, 'programa_id' => $this->programaB, 'total' => 5, 'vigencia_desde' => '2026-11-01',
        ]);
        $licencia = DB::table('licencia')->insertGetId([
            'cupo_contrato_id' => $cupo, 'persona_id' => $p['bruno'], 'estado' => 'suspendida', 'habilitada_en' => '2026-11-15 09:00:00',
        ]);
        DB::table('licencia_movimiento')->insert([
            'licencia_id' => $licencia, 'accion' => 'suspender', 'estado_anterior' => 'activa', 'estado_nuevo' => 'suspendida',
            'motivo' => 'Regla automática «Bajas RRHH»', 'ocurrido_en' => '2026-12-02 09:00:00',
        ]);

        // 3. Regla automática: matrícula encolada sin referencia, pendiente
        $this->operacion('matricular', ['course_id' => '200', 'contact_id' => '555'], 'pendiente', [
            'persona_id' => $p['carla'], 'creada_en' => '2026-12-03 09:00:00',
        ]);

        // 4. Directo en Systeme.io: una baja detectada en la sincronización
        DB::table('acceso_evento_sync')->insert([
            'persona_id' => $p['diego'], 'programa_id' => $this->programaA, 'accion' => 'baja',
            'fecha_aproximada' => true, 'ocurrido_en' => '2026-12-04 09:00:00', 'detectado_en' => '2026-12-04 09:00:00',
        ]);

        return $p;
    }

    private function claves($respuesta): array
    {
        preg_match_all('/data-movimiento="([^"]+)"/', $respuesta->getContent(), $m);

        return $m[1];
    }

    // ── Pruebas ──

    public function test_solo_administradores_ven_y_exportan_el_historial(): void
    {
        $this->get(route('accesos.historial'))->assertRedirect();

        $facilitador = $this->cuentaConRol(UsuarioRol::ROL_FACILITADOR);
        $this->actingAs($facilitador)->get(route('accesos.historial'))->assertForbidden();
        $this->actingAs($facilitador)->get(route('accesos.historial.exportar'))->assertForbidden();

        $this->actingAs($this->cuentaConRol(UsuarioRol::ROL_ADMINISTRADOR))->get(route('accesos.historial'))
            ->assertOk()->assertSee('Aún no hay movimientos de acceso');
    }

    public function test_une_las_cuatro_fuentes_en_una_linea_de_tiempo(): void
    {
        $admin = $this->cuentaConRol(UsuarioRol::ROL_ADMINISTRADOR, 'Paula Admin');
        $this->escenario($admin);

        $respuesta = $this->actingAs($admin)->get(route('accesos.historial'))->assertOk();

        // De la más reciente a la más antigua; la operación del acceso manual no se repite como «operacion»
        $this->assertSame(['systeme-1', 'operacion-2', 'licencia-1', 'manual-1'], $this->claves($respuesta));

        $respuesta
            ->assertSee('Acceso directo dado')->assertSee('Beca de la fundación')->assertSee('Paula Admin')
            ->assertSee('Licencia suspendida')->assertSee('Comercial Ficticia SpA')
            ->assertSee('Matrícula en Systeme.io')->assertSee('Regla automática')->assertSee('Pendiente')
            ->assertSee('Baja hecha en Systeme.io')->assertSee('detectado')
            ->assertSee('Obtuvo acceso')->assertSee('Perdió acceso')->assertSee('4 movimientos');
    }

    public function test_filtra_por_origen_resultado_persona_curso_empresa_responsable_fechas_y_texto(): void
    {
        $admin = $this->cuentaConRol(UsuarioRol::ROL_ADMINISTRADOR);
        $p = $this->escenario($admin);
        $ver = fn (array $filtros) => $this->claves($this->actingAs($admin)->get(route('accesos.historial', $filtros))->assertOk());

        $this->assertSame(['licencia-1'], $ver(['origen' => 'licencia']));
        $this->assertSame(['systeme-1', 'licencia-1'], $ver(['sentido' => 'retirar']));
        $this->assertSame(['operacion-2'], $ver(['persona' => $p['carla']]));
        $this->assertSame(['systeme-1', 'manual-1'], $ver(['programa' => $this->programaA]));
        $this->assertSame(['licencia-1'], $ver(['empresa' => $this->empresa, 'origen' => 'licencia']));
        $this->assertSame(['manual-1'], $ver(['responsable' => $this->usuarioDe($admin)]));
        $this->assertSame(['systeme-1', 'operacion-2', 'licencia-1'], $ver(['responsable' => 'sistema']));
        $this->assertSame(['operacion-2', 'licencia-1'], $ver(['desde' => '2026-12-02', 'hasta' => '2026-12-03']));
        $this->assertSame(['manual-1'], $ver(['q' => 'ana rojas']));
        $this->assertSame([], $ver(['q' => 'nadie']));

        // Valores inválidos se ignoran
        $this->assertCount(4, $ver(['origen' => 'otro', 'desde' => '01-12-2026', 'persona' => 'x']));

        $this->actingAs($admin)->get(route('accesos.historial', ['persona' => $p['carla']]))
            ->assertSee('Historial de')->assertSee('Carla Vera')->assertSee('ver de todas las personas');
    }

    public function test_la_sincronizacion_registra_altas_y_bajas_hechas_en_systeme(): void
    {
        $eventos = new RegistroEventosSync();
        $ana = $this->persona('Ana');

        // Matrícula nueva activa: alta con la fecha real de Systeme.io
        $nueva = $this->matricula($ana, $this->programaA, '9001', true, '2026-11-20 15:30:00');
        $eventos->registrar($nueva, true, null);

        // Sin cambios: nada
        $eventos->registrar($nueva, false, true);

        // Pasó a inactiva: baja con fecha aproximada
        $nueva->systeme_activo = false;
        $eventos->registrar($nueva, false, true);

        // Nueva y ya inactiva: alta y baja
        $inactiva = $this->matricula($ana, $this->programaB, '9002', false, '2026-10-01 10:00:00');
        $eventos->registrar($inactiva, true, null);

        $filas = DB::table('acceso_evento_sync')->orderBy('id')->get();
        $this->assertSame([['9001', 'alta', 0], ['9001', 'baja', 1], ['9002', 'alta', 0], ['9002', 'baja', 1]],
            $filas->map(fn ($f) => [
                (string) DB::table('inscripcion_systeme')->where('id', $f->inscripcion_systeme_id)->value('id_systeme_inscripcion'),
                $f->accion, (int) $f->fecha_aproximada,
            ])->all());
        $this->assertStringStartsWith('2026-11-20 15:30:00', (string) $filas[0]->ocurrido_en);
        $this->assertSame($ana, (int) $filas[0]->persona_id);
    }

    public function test_no_registra_el_eco_de_una_matricula_o_baja_hecha_desde_la_app(): void
    {
        $eventos = new RegistroEventosSync();
        $bruno = $this->persona('Bruno');

        $this->operacion('matricular', ['course_id' => '100'], 'completada', ['referencia_tipo' => 'licencia', 'referencia_id' => 1, 'respuesta' => json_encode(['enrollment_id' => '7001'])]);
        $this->operacion('dar_de_baja_matricula', ['enrollment_id' => '7001'], 'completada', ['respuesta' => json_encode(['ok' => true, 'enrollment_id' => '7001'])]);

        $matricula = $this->matricula($bruno, $this->programaA, '7001', true);
        $eventos->registrar($matricula, true, null);
        $matricula->systeme_activo = false;
        $eventos->registrar($matricula, false, true);

        $this->assertSame(0, DB::table('acceso_evento_sync')->count());
    }

    public function test_la_migracion_parte_con_las_matriculas_ya_sincronizadas(): void
    {
        Schema::drop('acceso_evento_sync');
        $ana = $this->persona('Ana');

        $this->matricula($ana, $this->programaA, '8001', true, '2026-09-01 10:00:00');
        $this->matricula($ana, $this->programaB, '8002', false, null);
        $this->matricula($ana, $this->programaB, '8003', true);
        $this->operacion('matricular', ['course_id' => '200'], 'completada', ['respuesta' => json_encode(['enrollment_id' => '8003'])]);

        $this->migrarEventosSync();

        $filas = DB::table('acceso_evento_sync')->orderBy('id')->get(['accion', 'fecha_aproximada', 'ocurrido_en']);
        $this->assertSame([['alta', 0], ['alta', 1], ['baja', 1]], $filas->map(fn ($f) => [$f->accion, (int) $f->fecha_aproximada])->all());
        $this->assertStringStartsWith('2026-09-01 10:00:00', (string) $filas[0]->ocurrido_en);
        $this->assertStringStartsWith('2026-11-10 10:05:00', (string) $filas[1]->ocurrido_en, 'sin fecha de matrícula usa la primera sincronización');
        $this->assertStringStartsWith('2026-12-01 08:00:00', (string) $filas[2]->ocurrido_en);
    }

    public function test_sin_la_tabla_de_eventos_el_historial_sigue_funcionando(): void
    {
        Schema::drop('acceso_evento_sync');
        $admin = $this->cuentaConRol(UsuarioRol::ROL_ADMINISTRADOR);
        DB::table('acceso_movimiento')->insert([
            'persona_id' => $this->persona('Ana'), 'programa_id' => $this->programaA, 'accion' => 'retirar', 'motivo' => 'Fin de beca',
        ]);

        $this->actingAs($admin)->get(route('accesos.historial'))->assertOk()
            ->assertSee('Acceso directo quitado')->assertSee('Falta ejecutar la migración');

        // Y la sincronización no falla
        (new RegistroEventosSync())->registrar($this->matricula(null, $this->programaA, '1', true), true, null);
    }

    public function test_exporta_el_csv_filtrado_y_lo_audita(): void
    {
        $admin = $this->cuentaConRol(UsuarioRol::ROL_ADMINISTRADOR, 'Paula Admin');
        $this->escenario($admin);
        DB::table('acceso_movimiento')->where('id', 1)->update(['motivo' => '=HYPERLINK("http://x")']);

        $respuesta = $this->actingAs($admin)->get(route('accesos.historial.exportar', ['programa' => $this->programaA]))->assertOk();
        $csv = $respuesta->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lineas = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));
        $this->assertCount(3, $lineas, 'encabezado + 2 movimientos del curso A');
        $this->assertStringContainsString('Fecha;"Fecha aproximada";Persona;Correo;Curso', $lineas[0]);
        $this->assertStringContainsString('Diego Mora', $lineas[1]);
        $this->assertStringContainsString('"Perdió acceso"', $lineas[1]);
        $this->assertStringContainsString('ana.rojas@ejemplo.test', $lineas[2]);
        $this->assertStringContainsString("'=HYPERLINK", $lineas[2], 'neutraliza fórmulas');
        $this->assertStringContainsString('"Paula Admin"', $lineas[2]);

        $this->assertDatabaseHas('auditoria_acceso', ['accion' => 'exportacion', 'recurso' => 'acceso.historial', 'registro_id' => 'filas:2']);
    }
}
