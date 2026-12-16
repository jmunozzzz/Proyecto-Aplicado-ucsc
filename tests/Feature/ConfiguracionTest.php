<?php

namespace Tests\Feature;

use App\Mail\CorreoPrueba;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\Configuracion\EstadoSistema;
use App\Support\AdminNavigation;
use App\Support\RegistroTareas;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Configuración (fase 1): estado del sistema en solo lectura, registro de las tareas programadas
 * y correo de prueba. Nunca muestra claves ni tokens.
 */
class ConfiguracionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->timestamp('email_verified_at')->nullable();
            $t->string('password'); $t->boolean('is_active')->default(true); $t->rememberToken(); $t->timestamps();
        });
        Schema::create('usuario', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id')->nullable();
            $t->string('proveedor_auth'); $t->string('sujeto_auth'); $t->boolean('activo')->default(true);
        });
        Schema::create('usuario_rol', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('usuario_id'); $t->string('rol');
            $t->bigInteger('empresa_id')->nullable(); $t->bigInteger('empresa_scope')->default(0);
        });
        Schema::create('auditoria_acceso', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('origen')->default('usuario'); $t->bigInteger('usuario_id')->nullable();
            $t->bigInteger('empresa_id')->nullable(); $t->string('accion'); $t->string('recurso'); $t->string('registro_id')->nullable();
            $t->dateTime('ocurrido_en', 6)->useCurrent();
        });
        (require database_path('migrations/2026_12_14_000200_add_detalle_to_auditoria_acceso_table.php'))->up();
        Schema::create('ec_sincronizacion', function (Blueprint $t) {
            $t->id(); $t->dateTime('iniciada_en'); $t->dateTime('terminada_en')->nullable(); $t->string('estado'); $t->text('error')->nullable();
        });
        Schema::create('operacion_systeme', function (Blueprint $t) {
            $t->id(); $t->string('estado'); $t->dateTime('creada_en');
        });
    }

    private function cuenta(string $rol, string $nombre = 'Paula Admin', string $email = 'paula@ejemplo.test'): User
    {
        $user = User::factory()->create(['is_active' => true, 'name' => $nombre, 'email' => $email]);
        $usuario = Usuario::create(['proveedor_auth' => Usuario::PROVEEDOR_LOCAL, 'sujeto_auth' => (string) $user->id, 'activo' => true]);
        UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => $rol]);

        return $user;
    }

    /** Revisión de la pantalla por título. */
    private function revision(string $titulo): array
    {
        foreach (app(EstadoSistema::class)->secciones() as $seccion) {
            foreach ($seccion['revisiones'] as $r) {
                if ($r['titulo'] === $titulo) {
                    return $r;
                }
            }
        }
        $this->fail("No existe la revisión {$titulo}");
    }

    public function test_solo_administradores_ven_la_configuracion(): void
    {
        $this->get(route('configuracion.index'))->assertRedirect();
        $facilitador = $this->cuenta(UsuarioRol::ROL_FACILITADOR, 'Fede', 'fede@ejemplo.test');
        $this->actingAs($facilitador)->get(route('configuracion.index'))->assertForbidden();
        $this->actingAs($facilitador)->post(route('configuracion.correo-prueba'))->assertForbidden();

        $this->actingAs($this->cuenta(UsuarioRol::ROL_ADMINISTRADOR))->get(route('configuracion.index'))->assertOk()
            ->assertSee('Estado del sistema')->assertSee('Integraciones')->assertSee('Tareas programadas')
            ->assertSee('Colas y envíos')->assertSee('Enviar correo de prueba');

        $item = collect(AdminNavigation::sections())->flatMap(fn ($s) => $s['items'])->firstWhere('label', 'Configuración');
        $this->assertTrue($item['available']);
    }

    public function test_muestra_si_hay_claves_pero_nunca_su_valor(): void
    {
        config([
            'services.systeme.api_key'         => 'clave-secreta-systeme-123',
            'services.evaluaciones_ec.url'     => 'https://script.google.com/macros/s/xyz/exec',
            'services.evaluaciones_ec.token'   => 'token-secreto-ec-456',
            'services.calendly.event_url'      => null,
            'services.calendly.token'          => null,
            'services.calendly.webhook_signing_key' => null,
        ]);
        DB::table('ec_sincronizacion')->insert(['iniciada_en' => now()->subMinutes(20), 'terminada_en' => now()->subMinutes(19), 'estado' => 'error', 'error' => 'HTTP 401 del Apps Script']);

        $this->actingAs($this->cuenta(UsuarioRol::ROL_ADMINISTRADOR))->get(route('configuracion.index'))->assertOk()
            ->assertSee('Clave configurada')->assertSee('HTTP 401 del Apps Script')
            ->assertDontSee('clave-secreta-systeme-123')->assertDontSee('token-secreto-ec-456')->assertDontSee('xyz/exec');

        $this->assertSame('ok', $this->revision('Systeme.io (API)')['estado']);
        $this->assertSame('error', $this->revision('Evaluaciones EC (planilla)')['estado']);
        $this->assertSame('apagado', $this->revision('Calendly')['estado']);

        config(['services.systeme.api_key' => null]);
        $this->assertSame('apagado', $this->revision('Systeme.io (API)')['estado']);
    }

    public function test_las_tareas_programadas_quedan_registradas(): void
    {
        $titulo = RegistroTareas::TAREAS['ec:sincronizar'][0];
        $this->assertSame('aviso', $this->revision($titulo)['estado'], 'sin registro todavía');

        // Cada tarea del calendario deja registro al empezar
        $eventos = collect(app(Schedule::class)->events());
        foreach (array_keys(RegistroTareas::TAREAS) as $comando) {
            $this->assertNotNull($eventos->first(fn ($e) => str_contains((string) $e->command, $comando)), "{$comando} no está en el calendario");
        }
        $eventos->first(fn ($e) => str_contains((string) $e->command, 'ec:sincronizar'))->callBeforeCallbacks(app());
        $this->assertNotNull(RegistroTareas::ultima('ec:sincronizar')['inicio']);

        RegistroTareas::fin('ec:sincronizar', true);
        $this->assertSame('ok', $this->revision($titulo)['estado']);

        RegistroTareas::inicio('ec:sincronizar');
        RegistroTareas::fin('ec:sincronizar', false);
        $this->assertSame('error', $this->revision($titulo)['estado']);

        // Dejó de correr: aviso pasada la tolerancia (15 min × 2 + 5)
        RegistroTareas::inicio('ec:sincronizar');
        RegistroTareas::fin('ec:sincronizar', true);
        $this->travel(36)->minutes();
        $this->assertSame('aviso', $this->revision($titulo)['estado']);

        // Empezó y nunca terminó
        RegistroTareas::inicio('ec:sincronizar');
        $this->travel(36)->minutes();
        $this->assertSame('error', $this->revision($titulo)['estado']);
    }

    public function test_avisa_operaciones_fallidas_correo_sin_envio_y_depuracion_en_produccion(): void
    {
        DB::table('operacion_systeme')->insert([
            ['estado' => 'completada', 'creada_en' => now()],
            ['estado' => 'pendiente', 'creada_en' => now()->subHours(3)],
        ]);
        $this->assertSame('aviso', $this->revision('Operaciones hacia Systeme.io')['estado']);
        DB::table('operacion_systeme')->insert(['estado' => 'fallida', 'creada_en' => now()]);
        $this->assertSame('error', $this->revision('Operaciones hacia Systeme.io')['estado']);
        $this->assertSame('1 pendiente. 1 fallida.', $this->revision('Operaciones hacia Systeme.io')['resumen']);

        config(['mail.default' => 'log']);
        $this->assertSame('aviso', $this->revision('Correo')['estado']);
        config(['mail.default' => 'smtp', 'mail.from.address' => 'hola@ejemplo.test']);
        $this->assertSame('ok', $this->revision('Correo')['estado']);

        config(['app.env' => 'production', 'app.debug' => true]);
        $this->assertSame('error', $this->revision('Entorno')['estado']);
        config(['app.debug' => false]);
        $this->assertSame('ok', $this->revision('Entorno')['estado']);

        // En producción: correo en el log y responsable de privacidad incompleto son errores
        config(['mail.default' => 'log']);
        $this->assertSame('error', $this->revision('Correo')['estado']);
        config(['privacidad.responsable' => ['nombre' => 'NeuroManagement Chile', 'rut' => '[RUT por completar]', 'domicilio' => '', 'correo_derechos' => 'derechos@ejemplo.test']]);
        $responsable = $this->revision('Responsable de los datos personales');
        $this->assertSame(['error', 'Falta: RUT, domicilio.'], [$responsable['estado'], $responsable['resumen']]);
        config(['privacidad.responsable.rut' => '76.123.456-7', 'privacidad.responsable.domicilio' => 'Santiago']);
        $this->assertSame('ok', $this->revision('Responsable de los datos personales')['estado']);
    }

    public function test_el_seeder_del_administrador_exige_contrasena_propia_en_produccion(): void
    {
        $this->app['env'] = 'production';
        putenv('ADMIN_PASSWORD');
        unset($_ENV['ADMIN_PASSWORD'], $_SERVER['ADMIN_PASSWORD']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Define ADMIN_EMAIL y ADMIN_PASSWORD');
        (new \Database\Seeders\AdminUserSeeder())->run();
    }

    public function test_el_respaldo_solo_funciona_con_mysql(): void
    {
        $this->artisan('respaldo:base')->expectsOutputToContain('El respaldo es para MySQL/MariaDB')->assertFailed();
    }

    public function test_correo_de_prueba_al_administrador_y_queda_auditado(): void
    {
        Mail::fake();
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);
        config(['mail.default' => 'smtp']);

        $this->actingAs($admin)->post(route('configuracion.correo-prueba'))->assertRedirect(route('configuracion.index'))
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'Correo de prueba enviado a paula@ejemplo.test'));
        Mail::assertSent(CorreoPrueba::class, fn (CorreoPrueba $m) => $m->hasTo('paula@ejemplo.test'));

        $fila = DB::table('auditoria_acceso')->where('recurso', 'configuracion.correo_prueba')->sole();
        $this->assertSame(['mailer' => 'smtp', 'enviado' => true], json_decode($fila->detalle, true));
        $this->actingAs($admin)->get(route('actividad.index'))->assertSee('Envió un correo de prueba');
    }

    public function test_si_el_correo_falla_muestra_el_error(): void
    {
        config(['mail.default' => 'inexistente']);
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);

        $this->actingAs($admin)->post(route('configuracion.correo-prueba'))->assertSessionHasErrors('correo');
        $this->actingAs($admin)->get(route('configuracion.index'))->assertSee('No se pudo enviar el correo de prueba');
        $this->assertSame(['mailer' => 'inexistente', 'enviado' => false],
            json_decode(DB::table('auditoria_acceso')->where('recurso', 'configuracion.correo_prueba')->value('detalle'), true));
    }
}
