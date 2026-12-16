<?php

namespace Tests\Feature;

use App\Models\Contrato;
use App\Models\Pago;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\Pagos\CobrosContrato;
use App\Support\AdminNavigation;
use App\Support\Dinero;
use DomainException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Módulo Pagos: listado de todos los pagos, registro de pagos de contratos con empresas,
 * saldos «Por cobrar», anulación con motivo y exportación. Datos ficticios en SQLite en memoria.
 */
class PagosTest extends TestCase
{
    private int $empresa;
    private int $programa;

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
            $t->bigInteger('id', true); $t->bigInteger('persona_id')->nullable();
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
            $t->bigInteger('id', true); $t->string('nombre');
        });
        Schema::create('contrato', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('empresa_id'); $t->bigInteger('programa_id'); $t->integer('participantes');
            $t->decimal('valor', 14, 2); $t->char('moneda', 3)->default('CLP'); $t->string('etapa'); $t->string('motivo_perdida')->nullable();
            $t->bigInteger('vendedor_id')->nullable(); $t->date('fecha_propuesta'); $t->date('fecha_cierre')->nullable();
        });
        Schema::create('venta', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_pagadora_id')->nullable(); $t->bigInteger('empresa_pagadora_id')->nullable();
            $t->bigInteger('contrato_id')->nullable(); $t->bigInteger('vendedor_id')->nullable(); $t->dateTime('fecha', 6);
            $t->char('moneda', 3)->default('CLP'); $t->string('canal'); $t->string('campana')->nullable(); $t->string('cupon')->nullable();
            $t->string('id_systeme_pedido')->nullable()->unique();
        });
        Schema::create('venta_detalle', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('venta_id'); $t->bigInteger('programa_id'); $t->bigInteger('inscripcion_id')->nullable();
            $t->text('descripcion'); $t->integer('cantidad'); $t->decimal('precio_unitario', 14, 2); $t->decimal('descuento', 14, 2)->default(0);
            $t->decimal('total', 14, 2)->storedAs('cantidad * precio_unitario - descuento');
        });
        Schema::create('pago', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('venta_id'); $t->decimal('monto', 14, 2); $t->char('moneda', 3);
            $t->string('medio'); $t->string('proveedor'); $t->string('id_transaccion'); $t->string('estado');
            $t->dateTime('fecha', 6); $t->decimal('comision', 14, 2)->default(0); $t->unique(['proveedor', 'id_transaccion']);
        });
        Schema::create('auditoria_acceso', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('origen')->default('usuario'); $t->bigInteger('usuario_id')->nullable();
            $t->bigInteger('empresa_id')->nullable(); $t->string('accion'); $t->string('recurso'); $t->string('registro_id')->nullable();
            $t->dateTime('ocurrido_en', 6)->useCurrent();
        });
        (require database_path('migrations/2026_12_14_000200_add_detalle_to_auditoria_acceso_table.php'))->up();
        (require database_path('migrations/2026_12_16_000100_create_pago_manual_table.php'))->up();

        $this->empresa = DB::table('empresa')->insertGetId(['rut' => '76086428-5', 'razon_social' => 'Comercial Ficticia SpA']);
        $this->programa = DB::table('programa')->insertGetId(['nombre' => 'Liderazgo Consciente']);
    }

    // ── Ayudantes ──

    private function cuenta(string $rol, string $nombre = 'Paula Admin', string $email = 'paula@ejemplo.test'): User
    {
        $user = User::factory()->create(['is_active' => true, 'name' => $nombre, 'email' => $email]);
        $usuario = Usuario::create(['proveedor_auth' => Usuario::PROVEEDOR_LOCAL, 'sujeto_auth' => (string) $user->id, 'activo' => true]);
        UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => $rol]);

        return $user;
    }

    private function contrato(array $datos = []): Contrato
    {
        return Contrato::query()->create($datos + [
            'empresa_id' => $this->empresa, 'programa_id' => $this->programa, 'participantes' => 10,
            'valor' => 3000000, 'moneda' => 'CLP', 'etapa' => 'ganada',
            'fecha_propuesta' => '2026-10-01', 'fecha_cierre' => '2026-11-01',
        ]);
    }

    private function pagar(User $admin, Contrato $c, array $datos = [])
    {
        return $this->actingAs($admin)->post(route('pagos.store', $c->id), $datos + [
            'monto' => '1.200.000', 'fecha' => '2026-12-10', 'medio' => 'deposito', 'comprobante' => 'F-101', 'nota' => 'Primera cuota',
        ]);
    }

    /** Pago de Systeme.io ficticio de una persona. */
    private function pagoSysteme(): int
    {
        $persona = DB::table('persona')->insertGetId(['nombres' => 'Ana', 'apellidos' => 'Ficticia', 'email' => 'ana@ejemplo.test']);
        $venta = DB::table('venta')->insertGetId(['persona_pagadora_id' => $persona, 'fecha' => '2026-12-05 10:00:00', 'moneda' => 'CLP', 'canal' => 'systeme.io', 'id_systeme_pedido' => 'ord-1']);
        DB::table('venta_detalle')->insert(['venta_id' => $venta, 'programa_id' => $this->programa, 'descripcion' => 'Evolución Consciente', 'cantidad' => 1, 'precio_unitario' => 89000]);

        return DB::table('pago')->insertGetId(['venta_id' => $venta, 'monto' => 89000, 'moneda' => 'CLP', 'medio' => 'stripe', 'proveedor' => 'systeme.io',
            'id_transaccion' => 'txn-ficticia-1', 'estado' => 'aprobado', 'fecha' => '2026-12-05 10:00:00']);
    }

    // ── Pruebas ──

    public function test_solo_administradores_gestionan_pagos(): void
    {
        $this->get(route('pagos.index'))->assertRedirect();
        $facilitador = $this->cuenta(UsuarioRol::ROL_FACILITADOR, 'Fede', 'fede@ejemplo.test');
        $c = $this->contrato();
        $this->actingAs($facilitador)->get(route('pagos.index'))->assertForbidden();
        $this->actingAs($facilitador)->post(route('pagos.store', $c->id), ['monto' => '1'])->assertForbidden();

        $this->actingAs($this->cuenta(UsuarioRol::ROL_ADMINISTRADOR))->get(route('pagos.index'))->assertOk()
            ->assertSee('Aún no hay pagos')->assertSee('Por cobrar');

        $item = collect(AdminNavigation::sections())->flatMap(fn ($s) => $s['items'])->firstWhere('label', 'Pagos');
        $this->assertTrue($item['available']);
    }

    public function test_registrar_un_pago_crea_venta_y_pago_y_baja_el_saldo(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);
        $c = $this->contrato();

        $this->actingAs($admin)->get(route('pagos.create', $c->id))->assertOk()
            ->assertSee('Comercial Ficticia SpA')->assertSee('3.000.000 CLP');

        $respuesta = $this->pagar($admin, $c);
        $pago = Pago::query()->sole();
        $respuesta->assertRedirect(route('pagos.show', $pago->id))->assertSessionHas('status', 'Pago registrado: 1.200.000 CLP.');

        $this->assertSame(['1200000.00', 'CLP', 'aprobado', 'manual', 'transferencia'], [(string) $pago->monto, $pago->moneda, $pago->estado, $pago->proveedor, $pago->medio]);
        $this->assertSame([$this->empresa, $c->id, 'contrato'], [(int) $pago->venta->empresa_pagadora_id, (int) $pago->venta->contrato_id, $pago->venta->canal]);
        $this->assertSame(1, DB::table('venta_detalle')->where('venta_id', $pago->venta_id)->where('programa_id', $this->programa)->count());
        $this->assertSame(['deposito', 'F-101', 'Primera cuota'], [$pago->manual->medio, $pago->manual->comprobante, $pago->manual->nota]);

        $saldo = app(CobrosContrato::class)->saldo($c);
        $this->assertSame(['3000000.00', '1200000.00', '1800000.00', 40, 1], [$saldo['valor'], $saldo['pagado'], $saldo['saldo'], $saldo['porcentaje'], $saldo['pagos']]);

        $this->assertDatabaseHas('auditoria_acceso', ['recurso' => 'pago.registro', 'registro_id' => (string) $pago->id, 'empresa_id' => $this->empresa]);

        $this->actingAs($admin)->get(route('pagos.show', $pago->id))->assertSee('1.200.000 CLP')->assertSee('Depósito')->assertSee('F-101')
            ->assertSee('Paula Admin')->assertSee('saldo 1.800.000 CLP')->assertSee('Anular pago');
        $this->actingAs($admin)->get(route('pagos.por-cobrar'))->assertSee('Comercial Ficticia SpA')->assertSee('1.800.000 CLP')->assertSee('Registrar pago');
        $this->actingAs($admin)->get(route('pagos.index'))->assertSee('Contrato #' . $c->id)->assertSee('Aprobado (1 pago)');
        $this->actingAs($admin)->get(route('actividad.index'))->assertSee('Registró un pago de un contrato');
    }

    public function test_el_exceso_sobre_el_saldo_pide_confirmacion(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);
        $c = $this->contrato();
        $this->pagar($admin, $c);

        $this->pagar($admin, $c, ['monto' => '2.000.000', 'comprobante' => 'F-102'])
            ->assertSessionHasErrors(['monto' => 'El monto (2.000.000 CLP) supera el saldo pendiente (1.800.000 CLP). Si es correcto, confirma que quieres registrarlo igual.'])
            ->assertSessionHas('exceso', true);
        $this->assertSame(1, Pago::query()->count());

        $this->pagar($admin, $c, ['monto' => '2.000.000', 'comprobante' => 'F-102', 'confirmar_exceso' => '1'])->assertSessionHasNoErrors();
        $saldo = app(CobrosContrato::class)->saldo($c);
        $this->assertSame(['0.00', '200000.00', 100], [$saldo['saldo'], $saldo['exceso'], $saldo['porcentaje']]);

        // Pagado completo: ya no aparece por cobrar
        $this->actingAs($admin)->get(route('pagos.por-cobrar'))->assertSee('No hay saldos por cobrar');
    }

    public function test_validaciones_del_registro(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);
        $c = $this->contrato();
        $this->pagar($admin, $c);

        // Mismo comprobante en la misma empresa (sin distinguir mayúsculas), aunque sea otro contrato
        $otro = $this->contrato();
        $this->pagar($admin, $otro, ['comprobante' => 'f-101'])->assertSessionHasErrors(['comprobante']);
        // Otra empresa sí puede usar el mismo número
        $empresa2 = DB::table('empresa')->insertGetId(['rut' => '5126663-3', 'razon_social' => 'Otra Ficticia']);
        $this->pagar($admin, $this->contrato(['empresa_id' => $empresa2]), ['comprobante' => 'F-101'])->assertSessionHasNoErrors();

        // CLP sin decimales, montos no válidos, fecha futura y medio desconocido
        foreach (['1.500,50', 'mil', '0', '-5'] as $malo) {
            $this->pagar($admin, $c, ['monto' => $malo, 'comprobante' => null])->assertSessionHasErrors('monto');
        }
        $this->pagar($admin, $c, ['fecha' => now()->addDay()->format('Y-m-d'), 'comprobante' => null])->assertSessionHasErrors('fecha');
        $this->pagar($admin, $c, ['medio' => 'bitcoin', 'comprobante' => null])->assertSessionHasErrors('medio');

        // Solo contratos ganados
        $abierto = $this->contrato(['etapa' => 'negociacion']);
        $this->actingAs($admin)->get(route('pagos.create', $abierto->id))->assertRedirect(route('empresas.show', $this->empresa));
        $this->pagar($admin, $abierto, ['comprobante' => null])->assertSessionHasErrors(['monto' => 'Solo se registran pagos de contratos ganados.']);

        $this->assertSame(2, Pago::query()->count());
    }

    public function test_lectura_de_montos(): void
    {
        $this->assertSame('1500000.00', Dinero::leer('1.500.000', 'CLP'));
        $this->assertSame('1500000.00', Dinero::leer('$ 1500000', 'CLP'));
        $this->assertNull(Dinero::leer('1.500,5', 'CLP'));
        $this->assertSame('1250.50', Dinero::leer('1.250,50', 'USD'));
        $this->assertSame('1250.50', Dinero::leer('1250.50', 'USD'));
        $this->assertSame('1250000.00', Dinero::leer('1.250.000', 'USD'));
        $this->assertSame('1.250,50 USD', Dinero::formato('1250.5', 'USD'));
        $this->assertSame('1.500.000 CLP', Dinero::formato('1500000', 'CLP'));
    }

    public function test_anular_un_pago_manual_devuelve_el_saldo(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);
        $c = $this->contrato();
        $this->pagar($admin, $c);
        $pago = Pago::query()->sole();

        $this->actingAs($admin)->post(route('pagos.anular', $pago->id), ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->actingAs($admin)->post(route('pagos.anular', $pago->id), ['motivo' => 'Transferencia devuelta por el banco'])
            ->assertRedirect(route('pagos.show', $pago->id))->assertSessionHasNoErrors();

        $this->assertSame('anulado', $pago->fresh()->estado);
        $this->assertSame('3000000.00', app(CobrosContrato::class)->saldo($c)['saldo']);
        $fila = DB::table('auditoria_acceso')->where('recurso', 'pago.anulacion')->sole();
        $this->assertSame(['antes' => 'Aprobado', 'despues' => 'Anulado'], json_decode($fila->detalle, true));

        $this->actingAs($admin)->get(route('pagos.show', $pago->id))->assertSee('Anulado el')->assertSee('Transferencia devuelta por el banco')->assertDontSee('Anular pago');
        $this->actingAs($admin)->post(route('pagos.anular', $pago->id), ['motivo' => 'Otra vez'])->assertSessionHasErrors('motivo');

        // Anulado, el comprobante se puede volver a usar
        $this->pagar($admin, $c)->assertSessionHasNoErrors();

        // Los de Systeme.io no se anulan aquí
        $systeme = $this->pagoSysteme();
        $this->actingAs($admin)->get(route('pagos.show', $systeme))->assertSee('Systeme.io')->assertDontSee('Anular pago');
        $this->actingAs($admin)->post(route('pagos.anular', $systeme), ['motivo' => 'x'])->assertSessionHasErrors(['motivo' => 'Los pagos de Systeme.io se anulan desde Systeme.io.']);
        $this->assertSame('aprobado', DB::table('pago')->where('id', $systeme)->value('estado'));
    }

    public function test_filtros_y_exportacion(): void
    {
        $admin = $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);
        $c = $this->contrato();
        $this->pagar($admin, $c, ['comprobante' => '=HYPERLINK("x")']);
        $this->pagoSysteme();

        $ids = fn (array $f) => collect($this->actingAs($admin)->get(route('pagos.index', $f))->viewData('pagos')->items())->pluck('proveedor')->all();
        $this->assertSame(['manual', 'systeme.io'], $ids([]));
        $this->assertSame(['manual'], $ids(['origen' => 'manual']));
        $this->assertSame(['systeme.io'], $ids(['origen' => 'systeme']));
        $this->assertSame(['systeme.io'], $ids(['medio' => 'stripe']));
        $this->assertSame(['manual'], $ids(['medio' => 'deposito']));
        $this->assertSame(['systeme.io'], $ids(['q' => 'ANA ficti']));
        $this->assertSame(['manual'], $ids(['q' => 'comercial']));
        $this->assertSame(['manual'], $ids(['empresa' => $this->empresa]));
        $this->assertSame(['systeme.io'], $ids(['desde' => '2026-12-01', 'hasta' => '2026-12-06']));
        $this->assertSame([], $ids(['estado' => 'anulado']));

        $csv = $this->actingAs($admin)->get(route('pagos.exportar', ['origen' => 'manual']))->assertOk()->streamedContent();
        $lineas = array_values(array_filter(explode("\n", trim($csv))));
        $this->assertCount(2, $lineas);
        $this->assertStringStartsWith("\xEF\xBB\xBFFecha;Pagador", $lineas[0]);
        $this->assertStringContainsString('Comercial Ficticia SpA', $lineas[1]);
        $this->assertStringContainsString(";1200000;CLP;", $lineas[1]);
        $this->assertStringContainsString("'=HYPERLINK", $lineas[1], 'el comprobante no se interpreta como fórmula');
        $this->assertDatabaseHas('auditoria_acceso', ['accion' => 'exportacion', 'recurso' => 'pago.listado', 'registro_id' => 'filas:1']);
    }
}
