<?php

namespace Tests\Feature;

use App\Mail\InvitacionEquipo;
use App\Mail\RestablecerClave;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\Equipo\GestionEquipo;
use App\Support\AdminNavigation;
use DomainException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Equipo y permisos: invitar al equipo interno, activar la cuenta, cambiar el rol, desactivar,
 * reactivar, restablecer la contraseña («Olvidé mi contraseña») y la matriz de permisos.
 */
class EquipoTest extends TestCase
{
    private int $empresa;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->timestamp('email_verified_at')->nullable();
            $t->string('password'); $t->boolean('is_active')->default(true); $t->rememberToken(); $t->timestamps();
        });
        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary(); $t->string('token'); $t->timestamp('created_at')->nullable();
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
            $t->bigInteger('id', true); $t->string('rut')->unique(); $t->string('razon_social');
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

    private function cuenta(?string $rol, string $nombre, ?int $empresaId = null): User
    {
        $email = strtolower(str_replace(' ', '.', $nombre)) . '@ejemplo.test';
        $user = User::factory()->create(['is_active' => true, 'name' => $nombre, 'email' => $email,
            'password' => Hash::make('clave-actual-123'), 'email_verified_at' => now()]);
        $usuario = Usuario::create(['proveedor_auth' => Usuario::PROVEEDOR_LOCAL, 'sujeto_auth' => (string) $user->id, 'activo' => true]);
        if ($rol !== null) {
            UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => $rol, 'empresa_id' => $empresaId]);
        }

        return $user;
    }

    private function usuarioDe(User $user): Usuario
    {
        return $user->usuarioDominio();
    }

    /** Invita a alguien desde el panel y devuelve [usuario, enlace del correo]. */
    private function invitar(User $admin, string $email = 'nueva@ejemplo.test', string $rol = 'facilitador'): array
    {
        $this->actingAs($admin)->post(route('equipo.store'), ['nombre' => 'Nueva Persona', 'email' => $email, 'rol' => $rol])->assertRedirect();

        $email = strtolower($email);
        $usuario = User::query()->where('email', $email)->sole()->usuarioDominio();
        $enlace = null;
        Mail::assertSent(InvitacionEquipo::class, function (InvitacionEquipo $m) use ($email, &$enlace) {
            $enlace = $m->enlace;

            return $m->hasTo($email);
        });

        return [$usuario, $enlace];
    }

    private function ruta(string $url): string
    {
        return substr($url, strlen(config('app.url')));
    }

    // ── Acceso ──

    public function test_solo_administradores_gestionan_el_equipo(): void
    {
        $this->get(route('equipo.index'))->assertRedirect();
        $facilitador = $this->cuenta(UsuarioRol::ROL_FACILITADOR, 'Fede Facilitador');
        $this->actingAs($facilitador)->get(route('equipo.index'))->assertForbidden();
        $this->actingAs($facilitador)->post(route('equipo.store'), ['nombre' => 'X', 'email' => 'x@ejemplo.test', 'rol' => 'administrador_nm'])->assertForbidden();

        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR, 'Paula Admin');
        $this->cuenta(UsuarioRol::ROL_RRHH, 'Rita Rrhh', $this->empresa);

        $this->actingAs($admin)->get(route('equipo.index'))->assertOk()
            ->assertSee('Paula Admin')->assertSee('(tú)', false)->assertSee('Fede Facilitador')->assertSee('Facilitador')
            ->assertSee('Cuentas del Portal de RRHH')->assertSee('Rita Rrhh')->assertSee('Comercial Ficticia SpA');

        // Las cuentas del portal no se abren desde aquí
        $rrhh = User::query()->where('name', 'Rita Rrhh')->sole()->usuarioDominio();
        $this->actingAs($admin)->get(route('equipo.show', $rrhh->id))->assertNotFound();

        $item = collect(AdminNavigation::sections())->flatMap(fn ($s) => $s['items'])->firstWhere('label', 'Equipo y permisos');
        $this->assertTrue($item['available']);
    }

    // ── Invitación y activación ──

    public function test_invitar_crea_la_cuenta_inactiva_y_la_activa_con_el_enlace(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR, 'Paula Admin');
        [$usuario, $enlace] = $this->invitar($admin, 'Nueva@Ejemplo.test');

        $user = $usuario->cuentaAcceso();
        $this->assertSame('nueva@ejemplo.test', $user->email);
        $this->assertFalse((bool) $user->is_active);
        $this->assertSame('facilitador', app(GestionEquipo::class)->rolInterno($usuario));
        $this->assertDatabaseHas('auditoria_acceso', ['recurso' => 'equipo.invitacion', 'registro_id' => (string) $usuario->id]);

        // El enlace se muestra al administrador porque en pruebas no se envían correos reales
        $this->actingAs($admin)->get(route('equipo.show', $usuario->id))->assertSee('Invitación pendiente')->assertSee('Reenviar invitación');

        // No puede entrar antes de activar
        auth()->logout();
        $this->post('/login', ['email' => 'nueva@ejemplo.test', 'password' => 'clave-nueva-123'])->assertSessionHasErrors('email');

        $this->get($this->ruta($enlace))->assertOk()->assertSee('Activa tu acceso')->assertSee('nueva@ejemplo.test');
        $this->post($this->ruta($enlace), ['password' => 'corta1', 'password_confirmation' => 'corta1'])->assertSessionHasErrors('password');
        $this->post($this->ruta($enlace), ['password' => 'clave-nueva-123', 'password_confirmation' => 'clave-nueva-123'])
            ->assertRedirect(route('login'));

        $this->assertTrue((bool) $user->fresh()->is_active);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseHas('auditoria_acceso', ['recurso' => 'equipo.activacion', 'usuario_id' => $usuario->id]);

        // El enlace sirve una sola vez
        $this->post($this->ruta($enlace), ['password' => 'otra-clave-123', 'password_confirmation' => 'otra-clave-123'])->assertSessionHasErrors('password');

        // Los límites de intentos de visitantes comparten contador por IP: se deja pasar el minuto
        $this->travel(61)->seconds();
        $this->post('/login', ['email' => 'nueva@ejemplo.test', 'password' => 'clave-nueva-123'])->assertRedirect();
        $this->assertAuthenticatedAs($user->fresh());
    }

    public function test_la_invitacion_rechaza_correos_con_cuenta_enlaces_alterados_y_vencidos(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR, 'Paula Admin');
        $this->cuenta(UsuarioRol::ROL_RRHH, 'Rita Rrhh', $this->empresa);

        $this->actingAs($admin)->post(route('equipo.store'), ['nombre' => 'Rita', 'email' => 'RITA.RRHH@ejemplo.test', 'rol' => 'facilitador'])
            ->assertSessionHasErrors('email');
        $this->actingAs($admin)->post(route('equipo.store'), ['nombre' => 'X', 'email' => 'x@ejemplo.test', 'rol' => 'rrhh'])
            ->assertSessionHasErrors('rol');

        [$usuario, $enlace] = $this->invitar($admin);
        auth()->logout();

        $this->get($this->ruta($enlace) . 'x')->assertForbidden();
        $this->get(str_replace('/equipo/activar/' . $usuario->id . '/', '/equipo/activar/' . $usuario->id . '/otro', $this->ruta($enlace)))->assertForbidden();

        $this->travel(GestionEquipo::HORAS_INVITACION + 1)->hours();
        $this->get($this->ruta($enlace))->assertForbidden();
    }

    public function test_reenviar_invalida_el_enlace_anterior(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR, 'Paula Admin');
        [$usuario, $primero] = $this->invitar($admin);

        $this->actingAs($admin)->post(route('equipo.reenviar', $usuario->id))->assertRedirect()->assertSessionHas('enlace_equipo');
        $segundo = session('enlace_equipo');
        auth()->logout();

        $this->post($this->ruta($primero), ['password' => 'clave-nueva-123', 'password_confirmation' => 'clave-nueva-123'])->assertSessionHasErrors('password');
        $this->post($this->ruta($segundo), ['password' => 'clave-nueva-123', 'password_confirmation' => 'clave-nueva-123'])->assertRedirect(route('login'));
    }

    // ── Rol, desactivar y reactivar ──

    public function test_cambiar_el_rol_queda_auditado_con_antes_y_despues(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR, 'Paula Admin');
        $fede = $this->usuarioDe($this->cuenta(UsuarioRol::ROL_FACILITADOR, 'Fede Facilitador'));

        $this->actingAs($admin)->patch(route('equipo.rol', $fede->id), ['rol' => 'administrador_nm'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['administrador_nm'], UsuarioRol::query()->where('usuario_id', $fede->id)->pluck('rol')->all());

        $fila = DB::table('auditoria_acceso')->where('recurso', 'equipo.rol')->sole();
        $this->assertSame(['antes' => 'Facilitador', 'despues' => 'Administrador'], json_decode($fila->detalle, true));

        $this->actingAs($admin)->get(route('actividad.index'))->assertSee('Cambió el rol de una cuenta del equipo')
            ->assertSee('Cambió de «Facilitador» a «Administrador»');

        // No puede cambiar su propio rol
        $this->actingAs($admin)->patch(route('equipo.rol', $this->usuarioDe($admin)->id), ['rol' => 'facilitador'])
            ->assertSessionHasErrors('equipo');
        $this->assertSame('administrador_nm', app(GestionEquipo::class)->rolInterno($this->usuarioDe($admin)));
    }

    public function test_desactivar_bloquea_el_ingreso_y_reactivar_lo_devuelve(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR, 'Paula Admin');
        $fedeUser = $this->cuenta(UsuarioRol::ROL_FACILITADOR, 'Fede Facilitador');
        $fede = $this->usuarioDe($fedeUser);

        $this->actingAs($admin)->post(route('equipo.desactivar', $fede->id))->assertRedirect();
        $this->assertFalse((bool) $fede->fresh()->activo);
        $this->actingAs($admin)->get(route('equipo.show', $fede->id))->assertSee('Desactivada')->assertSee('Reactivar cuenta');

        auth()->logout();
        $this->post('/login', ['email' => $fedeUser->email, 'password' => 'clave-actual-123'])->assertSessionHasErrors('email');

        $this->actingAs($admin)->post(route('equipo.reactivar', $fede->id))->assertRedirect();
        auth()->logout();
        $this->post('/login', ['email' => $fedeUser->email, 'password' => 'clave-actual-123'])->assertRedirect();
        $this->assertAuthenticatedAs($fedeUser->fresh());

        // Una invitación nunca aceptada vuelve como pendiente
        [$nueva] = $this->invitar($admin);
        $this->actingAs($admin)->post(route('equipo.desactivar', $nueva->id));
        $this->actingAs($admin)->post(route('equipo.reactivar', $nueva->id));
        $this->assertSame('invitada', app(GestionEquipo::class)->estado($nueva->fresh(), $nueva->cuentaAcceso()));

        foreach (['equipo.desactivacion', 'equipo.reactivacion'] as $recurso) {
            $this->assertDatabaseHas('auditoria_acceso', ['recurso' => $recurso, 'registro_id' => (string) $fede->id]);
        }
    }

    public function test_no_se_desactiva_a_si_mismo_ni_al_ultimo_administrador(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR, 'Paula Admin');
        $this->actingAs($admin)->post(route('equipo.desactivar', $this->usuarioDe($admin)->id))->assertSessionHasErrors('equipo');
        $this->assertTrue((bool) $this->usuarioDe($admin)->fresh()->activo);

        // Desde el servicio (p. ej. otro proceso): el único administrador activo no se puede quitar
        $otro = $this->cuenta(UsuarioRol::ROL_FACILITADOR, 'Fede Facilitador');
        $equipo = app(GestionEquipo::class);
        foreach ([fn () => $equipo->desactivar($this->usuarioDe($admin), $otro), fn () => $equipo->cambiarRol($this->usuarioDe($admin), 'facilitador', $otro)] as $accion) {
            try {
                $accion();
                $this->fail('Debió rechazarse');
            } catch (DomainException $e) {
                $this->assertSame('Debe quedar al menos un administrador activo.', $e->getMessage());
            }
        }

        // Con otro administrador activo sí se puede
        $segundo = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR, 'Sergio Admin');
        $this->actingAs($segundo)->post(route('equipo.desactivar', $this->usuarioDe($admin)->id))->assertSessionHasNoErrors();
    }

    // ── Contraseñas ──

    public function test_olvide_mi_clave_envia_el_enlace_solo_a_cuentas_activas_sin_revelarlo(): void
    {
        $fede = $this->cuenta(UsuarioRol::ROL_FACILITADOR, 'Fede Facilitador');
        $this->get(route('login'))->assertSee(route('password.request'), false);
        $this->get(route('password.request'))->assertOk()->assertSee('Olvidé mi contraseña');

        $mensaje = 'Si el correo corresponde a una cuenta activa';
        $this->post(route('password.email'), ['email' => 'nadie@ejemplo.test'])->assertRedirect(route('login'))->assertSessionHas('status', fn ($s) => str_contains($s, $mensaje));
        Mail::assertNothingSent();

        $this->post(route('password.email'), ['email' => 'FEDE.FACILITADOR@ejemplo.test'])->assertSessionHas('status', fn ($s) => str_contains($s, $mensaje));
        $enlace = null;
        Mail::assertSent(RestablecerClave::class, function (RestablecerClave $m) use (&$enlace) {
            $enlace = $m->enlace;

            return $m->hasTo('fede.facilitador@ejemplo.test');
        });
        $this->assertStringNotContainsString('ejemplo.test', $enlace, 'el correo no va en el enlace');

        $this->get($this->ruta($enlace))->assertOk()->assertSee('Elige una contraseña nueva');
        $this->post($this->ruta($enlace), ['password' => 'clave-nueva-456', 'password_confirmation' => 'clave-nueva-456'])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('clave-nueva-456', $fede->fresh()->password));

        // Un solo uso y vence a los 60 minutos
        $this->post($this->ruta($enlace), ['password' => 'otra-clave-789', 'password_confirmation' => 'otra-clave-789'])->assertSessionHasErrors('password');

        $this->assertSame([[null, 'sesion.restablecimiento_solicitado'], [null, 'sesion.restablecimiento_solicitado'], [$this->usuarioDe($fede)->id, 'sesion.restablecimiento']],
            DB::table('auditoria_acceso')->orderBy('id')->get()->map(fn ($f) => [$f->usuario_id === null ? null : (int) $f->usuario_id, $f->recurso])->all());
    }

    public function test_el_enlace_de_restablecer_vence_y_no_sirve_para_cuentas_desactivadas(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR, 'Paula Admin');
        $fede = $this->usuarioDe($this->cuenta(UsuarioRol::ROL_FACILITADOR, 'Fede Facilitador'));

        $this->actingAs($admin)->post(route('equipo.restablecer', $fede->id))->assertSessionHasNoErrors()->assertSessionHas('enlace_equipo');
        $enlace = session('enlace_equipo');
        Mail::assertSent(RestablecerClave::class);
        $this->assertDatabaseHas('auditoria_acceso', ['recurso' => 'equipo.restablecimiento', 'registro_id' => (string) $fede->id]);

        $this->actingAs($admin)->post(route('equipo.desactivar', $fede->id));
        auth()->logout();
        $this->post($this->ruta($enlace), ['password' => 'clave-nueva-456', 'password_confirmation' => 'clave-nueva-456'])->assertSessionHasErrors('password');

        $this->travel(GestionEquipo::MINUTOS_RESTABLECER + 1)->minutes();
        $this->get($this->ruta($enlace))->assertForbidden();
    }

    // ── Permisos ──

    public function test_la_matriz_de_permisos_coincide_con_los_gates(): void
    {
        $cuentas = [
            'administrador_nm' => $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR, 'Paula Admin'),
            'facilitador'      => $this->cuenta(UsuarioRol::ROL_FACILITADOR, 'Fede Facilitador'),
            'rrhh'             => $this->cuenta(UsuarioRol::ROL_RRHH, 'Rita Rrhh', $this->empresa),
        ];

        foreach (config('permisos.matriz') as $fila) {
            if ($fila['gate'] === null) {
                continue;
            }
            foreach ($cuentas as $rol => $user) {
                $this->assertSame($fila['roles'][$rol] !== null, Gate::forUser($user->fresh())->allows($fila['gate']),
                    "La matriz dice otra cosa que el gate {$fila['gate']} para {$rol}");
            }
        }

        $this->actingAs($cuentas['administrador_nm'])->get(route('equipo.permisos'))->assertOk()
            ->assertSee('Permisos por rol', false)->assertSee('Programas / Cursos (consulta)')->assertSee('Sin acceso');
    }
}
