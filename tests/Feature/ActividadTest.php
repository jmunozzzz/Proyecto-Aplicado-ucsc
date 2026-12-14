<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Support\AdminNavigation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Historial de actividad: pantalla de lectura de auditoria_acceso (filtros, textos, enlaces, exportación)
 * y nuevos registros: sesiones del panel y acciones auditadas por ruta con los campos cambiados.
 */
class ActividadTest extends TestCase
{
    private int $empresa;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->timestamp('email_verified_at')->nullable();
            $t->string('password'); $t->boolean('is_active')->default(true); $t->rememberToken(); $t->timestamps();
        });
        Schema::create('persona', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('nombres'); $t->string('apellidos'); $t->string('email');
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
            $t->bigInteger('id', true); $t->string('rut')->unique(); $t->string('razon_social'); $t->string('ciudad')->nullable();
        });
        Schema::create('auditoria_acceso', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('origen')->default('usuario'); $t->bigInteger('usuario_id')->nullable();
            $t->bigInteger('empresa_id')->nullable(); $t->string('accion'); $t->string('recurso'); $t->string('registro_id')->nullable();
            $t->dateTime('ocurrido_en', 6)->useCurrent();
        });
        (require database_path('migrations/2026_12_14_000200_add_detalle_to_auditoria_acceso_table.php'))->up();

        $this->empresa = DB::table('empresa')->insertGetId(['rut' => '76086428-5', 'razon_social' => 'Comercial Ficticia SpA']);
    }

    // ── Ayudantes ──

    private function cuenta(?string $rol, string $nombre = 'Paula Admin', string $email = 'paula@ejemplo.test'): User
    {
        $user = User::factory()->create(['is_active' => true, 'name' => $nombre, 'email' => $email, 'password' => Hash::make('clave-correcta')]);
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

    private function auditoria(array $fila): int
    {
        return DB::table('auditoria_acceso')->insertGetId($fila + ['origen' => isset($fila['usuario_id']) ? 'usuario' : 'sistema']);
    }

    private function claves($respuesta): array
    {
        preg_match_all('/data-actividad="(\d+)"/', $respuesta->getContent(), $m);

        return array_map('intval', $m[1]);
    }

    /** Ruta de prueba auditada que modifica una empresa (o falla, según la petición). */
    private function rutaDePrueba(): void
    {
        Config::set('actividad.rutas', [
            'prueba.empresa.update' => ['modificacion', 'empresa', 'empresa'],
            'prueba.empresa.store'  => ['creacion', 'empresa'],
        ]);

        Route::middleware(['web', 'auth'])->group(function () {
            Route::patch('/prueba/empresas/{empresa}', function (Empresa $empresa) {
                if (request()->boolean('fallar')) {
                    return back()->withErrors(['razon_social' => 'Inválida']);
                }
                abort_if(request()->boolean('prohibir'), 403);
                $empresa->update(request()->only(['razon_social', 'ciudad']));

                return redirect('/');
            })->name('prueba.empresa.update');

            Route::post('/prueba/empresas', function () {
                Empresa::query()->forceCreate(['rut' => '11111111-1', 'razon_social' => 'Nueva SpA']);

                return redirect('/');
            })->name('prueba.empresa.store');
        });
    }

    // ── Pantalla ──

    public function test_solo_administradores_ven_y_exportan_la_actividad(): void
    {
        $this->get(route('actividad.index'))->assertRedirect();

        $facilitador = $this->cuenta(UsuarioRol::ROL_FACILITADOR, 'Fede', 'fede@ejemplo.test');
        $this->actingAs($facilitador)->get(route('actividad.index'))->assertForbidden();
        $this->actingAs($facilitador)->get(route('actividad.exportar'))->assertForbidden();

        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);
        $this->actingAs($admin)->get(route('actividad.index'))->assertOk()->assertSee('Aún no hay actividad registrada');

        $item = collect(AdminNavigation::sections())->flatMap(fn ($s) => $s['items'])->firstWhere('label', 'Historial de actividad');
        $this->assertTrue($item['available']);
        $this->assertSame(route('actividad.index'), $item['url']);
    }

    public function test_muestra_quien_que_modulo_enlace_y_campos_cambiados(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);
        $u = $this->usuarioDe($admin);

        $ids = [
            'ingreso' => $this->auditoria(['usuario_id' => $u, 'accion' => 'consulta', 'recurso' => 'sesion.ingreso', 'ocurrido_en' => '2026-12-10 09:00:00']),
            'empresa' => $this->auditoria(['usuario_id' => $u, 'accion' => 'modificacion', 'recurso' => 'empresa', 'registro_id' => (string) $this->empresa,
                'empresa_id' => $this->empresa, 'ocurrido_en' => '2026-12-11 09:00:00',
                'detalle' => json_encode(['cambios' => [['tabla' => 'empresa', 'id' => $this->empresa, 'tipo' => 'modificacion', 'campos' => ['razon_social', 'ciudad']]]])]),
            'regla'   => $this->auditoria(['accion' => 'modificacion', 'recurso' => 'regla_automatica.ejecucion', 'registro_id' => '5', 'ocurrido_en' => '2026-12-12 09:00:00']),
            'fallido' => $this->auditoria(['accion' => 'consulta', 'recurso' => 'sesion.ingreso_fallido', 'registro_id' => (string) $u, 'ocurrido_en' => '2026-12-13 09:00:00']),
            'nuevo'   => $this->auditoria(['usuario_id' => $u, 'accion' => 'creacion', 'recurso' => 'algo.nuevo', 'ocurrido_en' => '2026-12-13 10:00:00']),
        ];

        $respuesta = $this->actingAs($admin)->get(route('actividad.index'))->assertOk();

        $this->assertSame([$ids['nuevo'], $ids['fallido'], $ids['regla'], $ids['empresa'], $ids['ingreso']], $this->claves($respuesta));
        $respuesta
            ->assertSee('Ingresó al panel')->assertSee('Paula Admin')
            ->assertSee('Modificó una empresa')->assertSee('Cambió empresa: razon social, ciudad')
            ->assertSee(route('empresas.show', $this->empresa), false)->assertSee('Comercial Ficticia SpA')
            ->assertSee('Se ejecutó una regla automática')->assertSee('Sistema')
            ->assertSee('Intento de ingreso fallido en la cuenta de Paula Admin')
            ->assertSee('Creó algo · nuevo')
            ->assertSee('5 acciones');
    }

    public function test_filtra_por_quien_modulo_tipo_empresa_y_fechas(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);
        $u = $this->usuarioDe($admin);

        $ingreso = $this->auditoria(['usuario_id' => $u, 'accion' => 'consulta', 'recurso' => 'sesion.ingreso', 'ocurrido_en' => '2026-12-01 09:00:00']);
        $licencia = $this->auditoria(['usuario_id' => $u, 'accion' => 'modificacion', 'recurso' => 'licencia', 'empresa_id' => $this->empresa, 'ocurrido_en' => '2026-12-05 09:00:00']);
        $export = $this->auditoria(['usuario_id' => $u, 'accion' => 'exportacion', 'recurso' => 'empresa.listado', 'ocurrido_en' => '2026-12-06 09:00:00']);
        $venta = $this->auditoria(['accion' => 'creacion', 'recurso' => 'venta.systeme', 'ocurrido_en' => '2026-12-07 09:00:00']);
        $consulta = $this->auditoria(['usuario_id' => $u, 'accion' => 'consulta', 'recurso' => 'solicitud_datos', 'ocurrido_en' => '2026-12-08 09:00:00']);

        $ver = fn (array $f) => $this->claves($this->actingAs($admin)->get(route('actividad.index', $f))->assertOk());

        $this->assertSame([$venta], $ver(['usuario' => 'sistema']));
        $this->assertSame([$consulta, $export, $licencia, $ingreso], $ver(['usuario' => $u]));
        $this->assertSame([$export, $licencia], $ver(['modulo' => 'empresas']));
        $this->assertSame([$ingreso], $ver(['tipo' => 'sesion']));
        $this->assertSame([$consulta], $ver(['tipo' => 'consulta']), 'las sesiones no cuentan como consultas');
        $this->assertSame([$licencia], $ver(['empresa' => $this->empresa]));
        $this->assertSame([$venta, $export, $licencia], $ver(['desde' => '2026-12-05', 'hasta' => '2026-12-07']));
        $this->assertCount(5, $ver(['modulo' => 'otro', 'tipo' => 'x', 'desde' => '05-12-2026']));
    }

    public function test_exporta_el_csv_filtrado_y_lo_audita(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);
        $u = $this->usuarioDe($admin);
        $this->auditoria(['usuario_id' => $u, 'accion' => 'modificacion', 'recurso' => 'empresa', 'registro_id' => '=1+1', 'empresa_id' => $this->empresa,
            'detalle' => json_encode(['cambios' => [['tabla' => 'empresa', 'id' => 1, 'tipo' => 'modificacion', 'campos' => ['ciudad']]]])]);
        $this->auditoria(['accion' => 'creacion', 'recurso' => 'venta.systeme']);

        $csv = $this->actingAs($admin)->get(route('actividad.exportar', ['usuario' => $u]))->assertOk()->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lineas = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));
        $this->assertCount(2, $lineas);
        $this->assertStringContainsString('"Modificó una empresa";Empresas;Modificaciones;empresa;', $lineas[1]);
        $this->assertStringContainsString("'=1+1", $lineas[1], 'neutraliza fórmulas');
        $this->assertStringContainsString('"empresa: ciudad"', $lineas[1]);

        $this->assertDatabaseHas('auditoria_acceso', ['accion' => 'exportacion', 'recurso' => 'actividad.historial', 'registro_id' => 'filas:1', 'usuario_id' => $u]);
    }

    // ── Nuevos registros ──

    public function test_registra_ingresos_salidas_e_intentos_fallidos_sin_el_correo(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);
        $u = $this->usuarioDe($admin);

        $this->post('/login', ['email' => 'Paula@Ejemplo.test', 'password' => 'mala'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'nadie@ejemplo.test', 'password' => 'mala'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => '', 'password' => ''])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'paula@ejemplo.test', 'password' => 'clave-correcta'])->assertRedirect();
        $this->post('/logout')->assertRedirect(route('login'));

        $filas = DB::table('auditoria_acceso')->orderBy('id')->get(['origen', 'usuario_id', 'recurso', 'registro_id']);
        $this->assertSame([
            ['sistema', null, 'sesion.ingreso_fallido', (string) $u],
            ['sistema', null, 'sesion.ingreso_fallido', null],
            ['usuario', $u, 'sesion.ingreso', null],
            ['usuario', $u, 'sesion.salida', null],
        ], $filas->map(fn ($f) => [$f->origen, $f->usuario_id === null ? null : (int) $f->usuario_id, $f->recurso, $f->registro_id])->all());
        $this->assertStringNotContainsString('ejemplo.test', DB::table('auditoria_acceso')->get()->toJson());
    }

    public function test_registra_la_accion_auditada_por_ruta_con_los_campos_cambiados(): void
    {
        $this->rutaDePrueba();
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);

        $this->actingAs($admin)->patch('/prueba/empresas/' . $this->empresa, ['razon_social' => 'Comercial Real SpA', 'ciudad' => 'Concepción'])->assertRedirect();

        $fila = DB::table('auditoria_acceso')->sole();
        $this->assertSame(['modificacion', 'empresa', (string) $this->empresa, $this->empresa, $this->usuarioDe($admin)],
            [$fila->accion, $fila->recurso, $fila->registro_id, (int) $fila->empresa_id, (int) $fila->usuario_id]);
        $this->assertSame(['cambios' => [['tabla' => 'empresa', 'id' => $this->empresa, 'tipo' => 'modificacion', 'campos' => ['razon_social', 'ciudad']]]],
            json_decode($fila->detalle, true));
        $this->assertStringNotContainsString('Concepción', $fila->detalle, 'nunca los valores');

        // Creación sin parámetro: el registro es el creado durante la petición
        $this->actingAs($admin)->post('/prueba/empresas')->assertRedirect();
        $nueva = DB::table('empresa')->where('rut', '11111111-1')->value('id');
        $this->assertDatabaseHas('auditoria_acceso', ['accion' => 'creacion', 'recurso' => 'empresa', 'registro_id' => (string) $nueva]);
    }

    public function test_no_registra_acciones_que_fallan_ni_las_consultas_ni_las_rutas_sin_mapa(): void
    {
        $this->rutaDePrueba();
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);

        $this->actingAs($admin)->from('/')->patch('/prueba/empresas/' . $this->empresa, ['fallar' => 1])->assertSessionHasErrors();
        $this->actingAs($admin)->patch('/prueba/empresas/' . $this->empresa, ['prohibir' => 1])->assertForbidden();
        $this->actingAs($admin)->patch('/prueba/empresas/999', ['razon_social' => 'X'])->assertNotFound();

        // Sin cambios reales: se registra la acción, pero sin campos
        $this->actingAs($admin)->patch('/prueba/empresas/' . $this->empresa, ['razon_social' => 'Comercial Ficticia SpA'])->assertRedirect();

        $fila = DB::table('auditoria_acceso')->sole();
        $this->assertNull($fila->detalle);

        // Una actualización fuera de una ruta auditada no se anota
        Empresa::query()->whereKey($this->empresa)->first()->update(['ciudad' => 'Talca']);
        $this->assertSame(1, DB::table('auditoria_acceso')->count());
    }

    public function test_la_auditoria_funciona_sin_la_columna_detalle(): void
    {
        Schema::table('auditoria_acceso', function (Blueprint $t) {
            $t->dropIndex('auditoria_acceso_ocurrido_index');
            $t->dropIndex('auditoria_acceso_recurso_index');
            $t->dropColumn('detalle');
        });
        $this->rutaDePrueba();
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);

        $this->actingAs($admin)->patch('/prueba/empresas/' . $this->empresa, ['ciudad' => 'Chillán'])->assertRedirect();

        $this->assertDatabaseHas('auditoria_acceso', ['recurso' => 'empresa', 'registro_id' => (string) $this->empresa]);
        $this->actingAs($admin)->get(route('actividad.index'))->assertOk()->assertSee('Modificó una empresa');
    }
}
