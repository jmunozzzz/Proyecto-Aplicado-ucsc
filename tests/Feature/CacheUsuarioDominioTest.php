<?php

namespace Tests\Feature;

use App\Models\Persona;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Support\CacheUsuarioDominio;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * User::usuarioDominio() se resuelve una vez por petición y nunca responde con datos anteriores
 * a un cambio de cuenta, rol o persona.
 */
class CacheUsuarioDominioTest extends TestCase
{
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
        Schema::create('persona', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->string('nombres');
            $table->string('apellidos');
            $table->string('email');
            $table->string('origen_lead');
            $table->string('estado')->nullable();
            $table->dateTime('creado_en')->nullable();
        });
        Schema::create('usuario', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('persona_id')->nullable()->unique();
            $table->string('proveedor_auth');
            $table->string('sujeto_auth');
            $table->boolean('activo')->default(true);
        });
        Schema::create('usuario_rol', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('usuario_id');
            $table->string('rol');
            $table->bigInteger('empresa_id')->nullable();
            $table->bigInteger('empresa_scope')->default(0);
        });
    }

    private function cuentaConRol(string $rol): array
    {
        $user = User::factory()->create(['is_active' => true]);
        $usuario = Usuario::create(['proveedor_auth' => Usuario::PROVEEDOR_LOCAL, 'sujeto_auth' => (string) $user->id, 'activo' => true]);
        UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => $rol]);

        return [$user->fresh(), $usuario];
    }

    private function contarConsultas(callable $accion): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $accion();
        $total = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $total;
    }

    public function test_varias_comprobaciones_de_rol_resuelven_la_cuenta_una_sola_vez(): void
    {
        [$user] = $this->cuentaConRol(UsuarioRol::ROL_ADMINISTRADOR);

        $primera = $this->contarConsultas(fn () => $this->assertTrue($user->esAdministradorActivo()));
        $siguientes = $this->contarConsultas(function () use ($user) {
            for ($i = 0; $i < 10; $i++) {
                $this->assertTrue($user->esAdministradorActivo());
                $this->assertTrue($user->tieneAlgunRol([UsuarioRol::ROL_FACILITADOR, UsuarioRol::ROL_ADMINISTRADOR]));
                $this->assertNotNull($user->usuarioDominio());
            }
        });

        $this->assertGreaterThan(0, $primera);
        $this->assertSame(0, $siguientes, 'Las comprobaciones repetidas no deben volver a consultar la base de datos.');
    }

    public function test_cambiar_o_quitar_un_rol_se_refleja_de_inmediato(): void
    {
        [$user, $usuario] = $this->cuentaConRol(UsuarioRol::ROL_FACILITADOR);
        $this->assertFalse($user->esAdministradorActivo());

        $rolAdmin = UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => UsuarioRol::ROL_ADMINISTRADOR]);
        $this->assertTrue($user->esAdministradorActivo());

        $rolAdmin->delete();
        $this->assertFalse($user->esAdministradorActivo());
    }

    public function test_desactivar_la_cuenta_de_dominio_o_vincular_otra_persona_quita_el_acceso(): void
    {
        [$user, $usuario] = $this->cuentaConRol(UsuarioRol::ROL_ADMINISTRADOR);
        $this->assertTrue($user->esAdministradorActivo());

        $usuario->update(['activo' => false]);
        $this->assertFalse($user->esAdministradorActivo());

        $usuario->update(['activo' => true]);
        $this->assertTrue($user->esAdministradorActivo());

        // Una persona con el mismo correo que no está vinculada vuelve ambigua la cuenta: se deniega.
        Persona::create(['nombres' => 'Otra', 'apellidos' => 'Persona', 'email' => $user->email, 'origen_lead' => 'manual']);
        $this->assertNull($user->usuarioDominio());
        $this->assertFalse($user->esAdministradorActivo());
    }

    public function test_la_memoria_no_pasa_de_una_peticion_a_otra(): void
    {
        [$user, $usuario] = $this->cuentaConRol(UsuarioRol::ROL_ADMINISTRADOR);
        Route::middleware('web')->get('/_prueba-cache-usuario', fn () => Gate::allows('manage-empresas') ? 'si' : 'no');

        $this->actingAs($user)->get('/_prueba-cache-usuario')->assertSee('si');

        // Cambio directo en la base de datos (sin eventos de modelo): solo la nueva petición lo ve.
        DB::table('usuario')->where('id', $usuario->id)->update(['activo' => false]);
        $this->actingAs($user)->get('/_prueba-cache-usuario')->assertSee('no');
    }

    public function test_es_una_instancia_por_peticion(): void
    {
        $antes = app(CacheUsuarioDominio::class);
        $this->assertSame($antes, app(CacheUsuarioDominio::class));

        // Laravel descarta las instancias scoped al iniciar cada petición y antes de cada job de la cola
        app()->forgetScopedInstances();
        $this->assertNotSame($antes, app(CacheUsuarioDominio::class));
    }
}
