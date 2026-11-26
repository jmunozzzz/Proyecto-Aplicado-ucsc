<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Support\AdminNavigation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Módulo «Ventas e ingresos» (solo lectura). Todos los datos son ficticios y viven
 * únicamente en SQLite en memoria (TestCase verifica la conexión antes de crear el esquema).
 */
class VentasModuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->crearEsquemaDePruebasEnMemoria();
    }

    private function crearEsquemaDePruebasEnMemoria(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(false);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('persona', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->string('nombres');
            $table->string('apellidos');
            $table->string('email');
            $table->string('origen_lead')->default('manual');
            $table->string('estado')->default('lead');
            $table->string('id_systeme_contacto')->nullable();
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

        Schema::create('programa', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->string('nombre');
            $table->string('id_systeme_curso')->nullable()->unique();
        });

        Schema::create('venta', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('persona_pagadora_id')->nullable();
            $table->bigInteger('empresa_pagadora_id')->nullable();
            $table->bigInteger('contrato_id')->nullable();
            $table->bigInteger('vendedor_id')->nullable();
            $table->dateTime('fecha', 6);
            $table->char('moneda', 3)->default('CLP');
            $table->string('canal');
            $table->string('id_systeme_pedido')->nullable()->unique();
        });

        Schema::create('venta_detalle', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('venta_id');
            $table->bigInteger('programa_id');
            $table->bigInteger('inscripcion_id')->nullable();
            $table->text('descripcion');
            $table->integer('cantidad');
            $table->decimal('precio_unitario', 14, 2);
            $table->decimal('descuento', 14, 2)->default(0);
            // Igual que en MariaDB: columna generada con el importe final de la línea
            $table->decimal('total', 14, 2)->storedAs('cantidad * precio_unitario - descuento');
        });

        Schema::create('pago', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->bigInteger('venta_id');
            $table->decimal('monto', 14, 2);
            $table->char('moneda', 3);
            $table->string('medio');
            $table->string('proveedor');
            $table->string('id_transaccion');
            $table->string('estado');
            $table->dateTime('fecha', 6);
            $table->decimal('comision', 14, 2)->default(0);
            $table->unique(['proveedor', 'id_transaccion']);
        });
    }

    private function crearCuenta(bool $activa = true): User
    {
        return User::factory()->create(['is_active' => $activa]);
    }

    private function asignarRol(User $user, string $rol, bool $usuarioActivo = true, ?int $empresaId = null): void
    {
        $usuario = Usuario::create([
            'proveedor_auth' => Usuario::PROVEEDOR_LOCAL,
            'sujeto_auth'    => (string) $user->id,
            'activo'         => $usuarioActivo,
        ]);

        UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => $rol, 'empresa_id' => $empresaId]);
    }

    private function administrador(): User
    {
        $admin = $this->crearCuenta();
        $this->asignarRol($admin, UsuarioRol::ROL_ADMINISTRADOR);

        return $admin;
    }

    /** Crea una venta ficticia (con o sin curso) y devuelve su ID. */
    private function crearVenta(?string $curso = null): int
    {
        $personaId = DB::table('persona')->insertGetId([
            'nombres' => 'Comprador', 'apellidos' => 'Ficticio', 'email' => 'comprador' . uniqid() . '@ejemplo.test',
        ]);
        $ventaId = DB::table('venta')->insertGetId([
            'persona_pagadora_id' => $personaId, 'fecha' => '2026-03-01 00:00:00', 'moneda' => 'CLP', 'canal' => 'systeme.io',
        ]);

        if ($curso !== null) {
            $programaId = DB::table('programa')->where('nombre', $curso)->value('id')
                ?? DB::table('programa')->insertGetId(['nombre' => $curso]);
            DB::table('venta_detalle')->insert([
                'venta_id' => $ventaId, 'programa_id' => $programaId, 'descripcion' => $curso,
                'cantidad' => 1, 'precio_unitario' => 1, 'descuento' => 0,
            ]);
        }

        return $ventaId;
    }

    /**
     * Crea una venta con varias líneas y devuelve su ID.
     *
     * @param  array<int, array{0: string|int|null, 1: int, 2: string, 3?: string}>  $lineas
     *         [curso (nombre o ID de un programa inexistente), cantidad, precio unitario, descuento]
     */
    private function crearVentaConLineas(array $lineas, string $moneda = 'CLP'): int
    {
        $ventaId = $this->crearVenta();
        DB::table('venta')->where('id', $ventaId)->update(['moneda' => $moneda]);

        foreach ($lineas as $linea) {
            [$curso, $cantidad, $precio] = $linea;
            $programaId = is_string($curso)
                ? (DB::table('programa')->where('nombre', $curso)->value('id') ?? DB::table('programa')->insertGetId(['nombre' => $curso]))
                : $curso;
            DB::table('venta_detalle')->insert([
                'venta_id' => $ventaId, 'programa_id' => $programaId, 'descripcion' => (string) $curso,
                'cantidad' => $cantidad, 'precio_unitario' => $precio, 'descuento' => $linea[3] ?? '0',
            ]);
        }

        return $ventaId;
    }

    private function crearPago(int $ventaId, string $monto, string $moneda, string $estado, string $fecha): void
    {
        DB::table('pago')->insert([
            'venta_id' => $ventaId, 'monto' => $monto, 'moneda' => $moneda, 'medio' => 'stripe',
            'proveedor' => 'stripe', 'id_transaccion' => 'tx_' . uniqid('', true), 'estado' => $estado,
            'fecha' => $fecha, 'comision' => 0,
        ]);
    }

    /** Texto visible de la tarjeta KPI con el atributo data-kpi indicado, o null si no existe. */
    private function tarjeta(string $html, string $kpi): ?string
    {
        // La tarjeta tiene dos <p>: la etiqueta y la cifra.
        if (! preg_match('#<div class="stat-card" data-kpi="' . preg_quote($kpi, '#') . '">((?:.*?</p>){2})#s', $html, $m)) {
            return null;
        }

        return trim(preg_replace('/\s+/', ' ', strip_tags($m[1])));
    }

    // ---------------------------------------------------------------------
    // Permisos
    // ---------------------------------------------------------------------

    public function test_solo_el_administrador_activo_puede_ver_ventas(): void
    {
        $this->get('/ventas')->assertRedirect('/login');

        $sinRol = $this->crearCuenta();
        $this->actingAs($sinRol)->get('/ventas')->assertForbidden();

        $facilitador = $this->crearCuenta();
        $this->asignarRol($facilitador, UsuarioRol::ROL_FACILITADOR);
        $this->actingAs($facilitador)->get('/ventas')->assertForbidden();

        $adminInactivo = $this->crearCuenta(activa: false);
        $this->asignarRol($adminInactivo, UsuarioRol::ROL_ADMINISTRADOR);
        $this->actingAs($adminInactivo)->get('/ventas')->assertForbidden();

        $adminDominioInactivo = $this->crearCuenta();
        $this->asignarRol($adminDominioInactivo, UsuarioRol::ROL_ADMINISTRADOR, usuarioActivo: false);
        $this->actingAs($adminDominioInactivo)->get('/ventas')->assertForbidden();

        $adminEmpresa = $this->crearCuenta();
        $this->asignarRol($adminEmpresa, UsuarioRol::ROL_ADMINISTRADOR, empresaId: 1);
        $this->actingAs($adminEmpresa)->get('/ventas')->assertForbidden();

        $admin = $this->administrador();
        $this->actingAs($admin)->get('/ventas')->assertOk()->assertSee('Ventas e ingresos');

        // Menú: el ítem solo aparece (y enlazado) para el administrador
        $this->actingAs($facilitador);
        $this->assertNotContains('Ventas e ingresos', collect(AdminNavigation::sections())->flatMap(fn ($s) => $s['items'])->pluck('label'));

        $this->actingAs($admin);
        $item = collect(AdminNavigation::sections())->flatMap(fn ($s) => $s['items'])->firstWhere('label', 'Ventas e ingresos');
        $this->assertNotNull($item);
        $this->assertTrue($item['available']);
        $this->assertSame(route('ventas.index'), $item['url']);
    }

    // ---------------------------------------------------------------------
    // Estado vacío
    // ---------------------------------------------------------------------

    public function test_sin_pagos_aprobados_muestra_el_estado_vacio(): void
    {
        // Pagos no aprobados no cuentan como datos del panel
        $venta = $this->crearVenta('Curso A');
        $this->crearPago($venta, '10000', 'CLP', 'pendiente', '2026-03-10 10:00:00');
        $this->crearPago($venta, '20000', 'CLP', 'reembolsado', '2026-03-11 10:00:00');

        $this->actingAs($this->administrador())->get('/ventas')
            ->assertOk()
            ->assertSee('Aún no hay pagos aprobados en el panel')
            ->assertDontSee('data-kpi', false)
            ->assertDontSee('Pagos aprobados recientes')
            ->assertDontSee('Sin pagos aprobados en el período seleccionado');
    }

    // ---------------------------------------------------------------------
    // KPI por moneda
    // ---------------------------------------------------------------------

    public function test_kpi_separan_monedas_y_usan_solo_pagos_aprobados(): void
    {
        $ventaA = $this->crearVenta('Curso A');
        $ventaB = $this->crearVenta();

        $this->crearPago($ventaA, '100000', 'CLP', 'aprobado', '2026-03-10 10:00:00');
        $this->crearPago($ventaB, '50000', 'CLP', 'aprobado', '2026-03-12 10:00:00');
        $this->crearPago($ventaA, '120.50', 'USD', 'aprobado', '2026-03-13 10:00:00');
        $this->crearPago($ventaA, '999999', 'CLP', 'pendiente', '2026-03-14 10:00:00');
        $this->crearPago($ventaA, '777777', 'CLP', 'reembolsado', '2026-03-14 11:00:00');
        $this->crearPago($ventaA, '444444', 'CLP', 'rechazado', '2026-03-14 12:00:00');

        $html = $this->actingAs($this->administrador())->get('/ventas')->assertOk()->getContent();

        $this->assertSame('Pagos aprobados (CLP) 2', $this->tarjeta($html, 'pagos-CLP'));
        $this->assertSame('Importe cobrado (CLP) 150.000 CLP', $this->tarjeta($html, 'importe-CLP'));
        $this->assertSame('Pagos aprobados (USD) 1', $this->tarjeta($html, 'pagos-USD'));
        $this->assertSame('Importe cobrado (USD) 120,50 USD', $this->tarjeta($html, 'importe-USD'));

        // Solo dos monedas: ninguna tarjeta suma monedas distintas
        $this->assertSame(4, substr_count($html, 'data-kpi="'));

        // Pagos no aprobados fuera de los KPI y de la tabla
        foreach (['999.999', '777.777', '444.444'] as $noAprobado) {
            $this->assertStringNotContainsString($noAprobado, $html);
        }

        // Tabla: 3 pagos aprobados, con curso o «Sin curso»
        preg_match('#<tbody>(.*?)</tbody>#s', $html, $tbody);
        $this->assertSame(3, substr_count($tbody[1], '<tr>'));
        $this->assertStringContainsString('Curso A', $tbody[1]);
        $this->assertStringContainsString('Sin curso', $tbody[1]);
    }

    // ---------------------------------------------------------------------
    // Filtro por fecha
    // ---------------------------------------------------------------------

    public function test_filtro_por_fecha_con_desde_hasta_o_ambos_y_hasta_incluye_todo_el_dia(): void
    {
        $venta = $this->crearVenta('Curso A');
        $this->crearPago($venta, '10000', 'CLP', 'aprobado', '2026-03-10 09:00:00');
        // Último instante del día 15 (datetime con microsegundos)
        $this->crearPago($venta, '20000', 'CLP', 'aprobado', '2026-03-15 23:59:59.999999');
        $this->crearPago($venta, '30.00', 'USD', 'aprobado', '2026-03-20 08:00:00');

        $admin = $this->administrador();

        // Solo «Desde»: desde el 15 en adelante
        $html = $this->actingAs($admin)->get('/ventas?desde=2026-03-15')->assertOk()->getContent();
        $this->assertSame('Pagos aprobados (CLP) 1', $this->tarjeta($html, 'pagos-CLP'));
        $this->assertSame('Importe cobrado (CLP) 20.000 CLP', $this->tarjeta($html, 'importe-CLP'));
        $this->assertSame('Pagos aprobados (USD) 1', $this->tarjeta($html, 'pagos-USD'));

        // Solo «Hasta»: hasta el 15 inclusive (incluye el pago de las 23:59:59.999999)
        $html = $this->actingAs($admin)->get('/ventas?hasta=2026-03-15')->assertOk()->getContent();
        $this->assertSame('Pagos aprobados (CLP) 2', $this->tarjeta($html, 'pagos-CLP'));
        $this->assertSame('Importe cobrado (CLP) 30.000 CLP', $this->tarjeta($html, 'importe-CLP'));
        $this->assertNull($this->tarjeta($html, 'pagos-USD'));

        // Ambos, el mismo día: solo los pagos de ese día completo
        $html = $this->actingAs($admin)->get('/ventas?desde=2026-03-15&hasta=2026-03-15')->assertOk()->getContent();
        $this->assertSame('Pagos aprobados (CLP) 1', $this->tarjeta($html, 'pagos-CLP'));
        preg_match('#<tbody>(.*?)</tbody>#s', $html, $tbody);
        $this->assertSame(1, substr_count($tbody[1], '<tr>'));

        // Período sin pagos: mensaje propio, distinto del estado vacío inicial
        $this->actingAs($admin)->get('/ventas?desde=2026-04-01&hasta=2026-04-30')
            ->assertOk()
            ->assertSee('Sin pagos aprobados en el período seleccionado')
            ->assertDontSee('Aún no hay pagos aprobados en el panel')
            ->assertDontSee('data-kpi', false);

        // «Hasta» anterior a «Desde»: error de validación
        $this->actingAs($admin)->from('/ventas')->get('/ventas?desde=2026-03-20&hasta=2026-03-10')
            ->assertRedirect('/ventas')
            ->assertSessionHasErrors('hasta');
    }

    // ---------------------------------------------------------------------
    // Gráficos por período
    // ---------------------------------------------------------------------

    /** Etiquetas accesibles («período: valor») de las barras del gráfico indicado. */
    private function barras(string $html, string $grafico): array
    {
        if (! preg_match('#<figure[^>]*aria-labelledby="' . $grafico . '-titulo">(.*?)</figure>#s', $html, $fig)) {
            return [];
        }
        preg_match_all('#class="chart-slot"[^>]*aria-label="([^"]*)"#', $fig[1], $m);

        return array_map(fn ($s) => html_entity_decode($s, ENT_QUOTES), $m[1]);
    }

    /** Porciones del gráfico de torta («curso: importe (porcentaje)»), en el orden en que se dibujan. */
    private function porciones(string $html): array
    {
        if (! preg_match('#<figure[^>]*aria-labelledby="grafico-cursos-titulo">(.*?)</figure>#s', $html, $fig)) {
            return [];
        }
        preg_match_all('#class="torta-slice"[^>]*aria-label="([^"]*)"#', $fig[1], $m);

        return array_map(fn ($s) => html_entity_decode($s, ENT_QUOTES), $m[1]);
    }

    /** Total mostrado en el gráfico de torta, o null si no hay ingresos. */
    private function totalTorta(string $html): ?string
    {
        return preg_match('#data-torta-total>([^<]*)<#', $html, $m) ? html_entity_decode($m[1], ENT_QUOTES) : null;
    }

    /** Color de la porción de un curso en el gráfico de torta. */
    private function colorPorcion(string $html, string $curso): ?string
    {
        return preg_match('#<path[^>]*fill="(\#[0-9a-f]{6})"[^>]*aria-label="' . preg_quote($curso, '#') . ':#', $html, $m) ? $m[1] : null;
    }

    /** Datos repartidos en varios meses (hoy fijado en 16/11/2026). */
    private function sembrarPagosEnVariosMeses(): void
    {
        Carbon::setTestNow('2026-11-16 12:00:00');

        $conCurso = $this->crearVenta('Curso A');
        $sinCurso = $this->crearVenta();

        $this->crearPago($conCurso, '100000', 'CLP', 'aprobado', '2026-09-05 10:00:00');
        $this->crearPago($sinCurso, '50000', 'CLP', 'aprobado', '2026-09-20 10:00:00');
        $this->crearPago($conCurso, '80000', 'CLP', 'aprobado', '2026-11-02 10:00:00');
        $this->crearPago($conCurso, '120.50', 'USD', 'aprobado', '2026-10-13 10:00:00');
        // Fuera de los últimos 6 meses (cuenta en KPI sin filtro, no en el gráfico por defecto)
        $this->crearPago($conCurso, '30000', 'CLP', 'aprobado', '2026-03-10 10:00:00');
        // No aprobados: nunca en los gráficos
        $this->crearPago($conCurso, '999999', 'CLP', 'pendiente', '2026-09-06 10:00:00');
        $this->crearPago($conCurso, '777777', 'CLP', 'reembolsado', '2026-09-07 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_sin_fechas_los_graficos_muestran_los_ultimos_6_meses_por_mes_con_ceros(): void
    {
        $this->sembrarPagosEnVariosMeses();

        $html = $this->actingAs($this->administrador())->get('/ventas')->assertOk()->getContent();

        $this->assertStringContainsString('Últimos 6 meses (Jun 2026 – Nov 2026)', html_entity_decode($html));
        $this->assertStringContainsString('Importe cobrado por período (CLP)', $html);
        $this->assertStringNotContainsString('Pagos aprobados por período', $html);
        $this->assertStringContainsString('Ingresos cobrados por curso (CLP)', $html);

        $this->assertSame([
            'Jun 2026: 0 CLP', 'Jul 2026: 0 CLP', 'Ago 2026: 0 CLP',
            'Sep 2026: 150.000 CLP', 'Oct 2026: 0 CLP', 'Nov 2026: 80.000 CLP',
        ], $this->barras($html, 'grafico-importe'));

        // Torta del mismo período: la venta sin detalles va a «Sin curso identificado»; suma = total de las barras
        $this->assertSame([
            'Curso A: 180.000 CLP (78,3 %)',
            'Sin curso identificado: 50.000 CLP (21,7 %)',
        ], $this->porciones($html));
        $this->assertSame('230.000 CLP', $this->totalTorta($html));
        $this->assertStringContainsString('Distribución proporcional según los importes de la venta.', $html);

        // Selector compartido con las dos monedas; las tarjetas siguen separadas por moneda
        $this->assertMatchesRegularExpression('#<select name="moneda" id="filter-moneda".*?value="CLP" selected.*?value="USD"#s', $html);
        $this->assertSame('Pagos aprobados (CLP) 4', $this->tarjeta($html, 'pagos-CLP'));
        $this->assertSame('Pagos aprobados (USD) 1', $this->tarjeta($html, 'pagos-USD'));
    }

    public function test_el_selector_de_moneda_cambia_ambos_graficos_sin_tocar_tarjetas_ni_tabla(): void
    {
        $this->sembrarPagosEnVariosMeses();

        $html = $this->actingAs($this->administrador())->get('/ventas?moneda=USD')->assertOk()->getContent();

        $this->assertStringContainsString('Importe cobrado por período (USD)', $html);
        $this->assertSame('Oct 2026: 120,50 USD', $this->barras($html, 'grafico-importe')[4]);
        $this->assertSame('Sep 2026: 0,00 USD', $this->barras($html, 'grafico-importe')[3]);
        $this->assertStringContainsString('Ingresos cobrados por curso (USD)', $html);
        $this->assertSame(['Curso A: 120,50 USD (100,0 %)'], $this->porciones($html));

        // Tarjetas y tabla sin cambios
        $this->assertSame('Importe cobrado (CLP) 260.000 CLP', $this->tarjeta($html, 'importe-CLP'));
        preg_match('#<table class="nm-table".*?<tbody>(.*?)</tbody>#s', $html, $tbody);
        $this->assertSame(5, substr_count($tbody[1], '<tr>'));

        // Una moneda sin pagos en el período muestra un mensaje en vez de gráficos vacíos
        DB::table('pago')->where('moneda', 'USD')->update(['fecha' => '2026-02-01 10:00:00']);
        $html = $this->actingAs($this->administrador())->get('/ventas?moneda=USD')->assertOk()->getContent();
        $this->assertStringContainsString('Sin pagos aprobados en USD para este período.', $html);
        $this->assertSame([], $this->barras($html, 'grafico-importe'));
        // …y la torta muestra su propio mensaje
        $this->assertStringContainsString('Sin ingresos para este período', $html);
        $this->assertSame([], $this->porciones($html));
        $this->assertNull($this->totalTorta($html));
    }

    public function test_agrupa_por_dia_hasta_31_dias_y_por_mes_en_rangos_mayores(): void
    {
        $this->sembrarPagosEnVariosMeses();
        $venta = $this->crearVenta('Curso A');
        // Último instante del 30/09: debe caer en ese día
        $this->crearPago($venta, '5000', 'CLP', 'aprobado', '2026-09-30 23:59:59.999999');
        $admin = $this->administrador();

        // 30 días → por día
        $html = $this->actingAs($admin)->get('/ventas?desde=2026-09-01&hasta=2026-09-30')->assertOk()->getContent();
        $barras = $this->barras($html, 'grafico-importe');
        $this->assertStringContainsString('Del 01/09/2026 al 30/09/2026', $html);
        $this->assertStringContainsString('por día', $html);
        $this->assertCount(30, $barras);
        $this->assertSame('01/09/2026: 0 CLP', $barras[0]);
        $this->assertSame('05/09/2026: 100.000 CLP', $barras[4]);
        $this->assertSame('30/09/2026: 5.000 CLP', $barras[29]);

        // 31 días (límite) → todavía por día
        $html = $this->actingAs($admin)->get('/ventas?desde=2026-09-01&hasta=2026-10-01')->assertOk()->getContent();
        $this->assertCount(31, $this->barras($html, 'grafico-importe'));

        // 32 días → por mes
        $html = $this->actingAs($admin)->get('/ventas?desde=2026-09-01&hasta=2026-10-02')->assertOk()->getContent();
        $this->assertStringContainsString('por mes', $html);
        $this->assertSame(['Sep 2026: 155.000 CLP', 'Oct 2026: 0 CLP'], $this->barras($html, 'grafico-importe'));
    }

    public function test_con_solo_desde_o_solo_hasta_el_grafico_cubre_el_rango_del_filtro(): void
    {
        $this->sembrarPagosEnVariosMeses();
        $admin = $this->administrador();

        // Solo «Desde»: hasta hoy (16/11/2026)
        $html = $this->actingAs($admin)->get('/ventas?desde=2026-09-01')->assertOk()->getContent();
        $this->assertStringContainsString('Del 01/09/2026 al 16/11/2026', $html);
        $this->assertSame(['Sep 2026: 150.000 CLP', 'Oct 2026: 0 CLP', 'Nov 2026: 80.000 CLP'], $this->barras($html, 'grafico-importe'));

        // Solo «Hasta»: desde el primer pago aprobado del filtro (10/03/2026)
        $html = $this->actingAs($admin)->get('/ventas?hasta=2026-09-30')->assertOk()->getContent();
        $this->assertStringContainsString('Del 10/03/2026 al 30/09/2026', $html);
        $barras = $this->barras($html, 'grafico-importe');
        $this->assertCount(7, $barras);
        $this->assertSame('Mar 2026: 30.000 CLP', $barras[0]);
        $this->assertSame('Sep 2026: 150.000 CLP', $barras[6]);
    }

    public function test_los_graficos_usan_todos_los_pagos_del_filtro_antes_de_paginar(): void
    {
        Carbon::setTestNow('2026-11-16 12:00:00');
        $venta = $this->crearVenta('Curso A');
        for ($i = 1; $i <= 25; $i++) {
            $this->crearPago($venta, '1000', 'CLP', 'aprobado', sprintf('2026-10-%02d 10:00:00', $i));
        }

        $html = $this->actingAs($this->administrador())->get('/ventas')->assertOk()->getContent();

        // Una sola moneda: se muestra su código, sin selector
        $this->assertStringNotContainsString('id="filter-moneda"', $html);
        $this->assertStringContainsString('id="grafico-moneda">CLP<', $html);

        $this->assertSame('Oct 2026: 25.000 CLP', $this->barras($html, 'grafico-importe')[4]);
        $this->assertSame(['Curso A: 25.000 CLP (100,0 %)'], $this->porciones($html));
        preg_match('#<table class="nm-table".*?<tbody>(.*?)</tbody>#s', $html, $tbody);
        $this->assertSame(20, substr_count($tbody[1], '<tr>'));
    }

    public function test_el_estado_vacio_no_muestra_graficos(): void
    {
        $this->actingAs($this->administrador())->get('/ventas')
            ->assertOk()
            ->assertSee('Aún no hay pagos aprobados en el panel')
            ->assertDontSee('Importe cobrado por período')
            ->assertDontSee('<figure', false);
    }

    // ---------------------------------------------------------------------
    // Ingresos cobrados por curso (torta)
    // ---------------------------------------------------------------------

    public function test_torta_reparte_ventas_de_varios_cursos_y_pagos_parciales_en_proporcion_a_las_lineas(): void
    {
        Carbon::setTestNow('2026-11-16 12:00:00');
        // Venta de dos cursos: Liderazgo 2 × 30.000 − 10.000 = 50.000; Evolución 1 × 25.000 = 25.000 (2/3 y 1/3)
        $venta = $this->crearVentaConLineas([['Liderazgo', 2, '30000', '10000'], ['Evolución', 1, '25000']]);
        // Dos pagos parciales (cuotas): cada uno se reparte con la misma proporción
        $this->crearPago($venta, '30000', 'CLP', 'aprobado', '2026-10-05 10:00:00');
        $this->crearPago($venta, '45000', 'CLP', 'aprobado', '2026-11-05 10:00:00');
        // Venta de un solo curso: el pago completo va a ese curso
        $this->crearPago($this->crearVentaConLineas([['Evolución', 1, '99000']]), '99000', 'CLP', 'aprobado', '2026-11-06 10:00:00');

        $html = $this->actingAs($this->administrador())->get('/ventas')->assertOk()->getContent();

        // Liderazgo: 20.000 + 30.000; Evolución: 10.000 + 15.000 + 99.000
        $this->assertSame([
            'Evolución: 124.000 CLP (71,3 %)',
            'Liderazgo: 50.000 CLP (28,7 %)',
        ], $this->porciones($html));
        $this->assertSame('174.000 CLP', $this->totalTorta($html));
        $this->assertSame('Importe cobrado (CLP) 174.000 CLP', $this->tarjeta($html, 'importe-CLP'));

        // Solo noviembre: el pago parcial de octubre queda fuera y la proporción se mantiene en el de noviembre
        $html = $this->actingAs($this->administrador())->get('/ventas?desde=2026-11-01&hasta=2026-11-30')->assertOk()->getContent();
        $this->assertSame([
            'Evolución: 114.000 CLP (79,2 %)',
            'Liderazgo: 30.000 CLP (20,8 %)',
        ], $this->porciones($html));
        $this->assertSame('144.000 CLP', $this->totalTorta($html));
        $this->assertSame('Importe cobrado (CLP) 144.000 CLP', $this->tarjeta($html, 'importe-CLP'));
    }

    public function test_torta_ajusta_el_redondeo_para_que_las_porciones_sumen_el_total_de_cada_moneda(): void
    {
        Carbon::setTestNow('2026-11-16 12:00:00');
        // Tres cursos con el mismo importe: 100 CLP y 100,00 USD no se dividen exacto entre 3
        $clp = $this->crearVentaConLineas([['Curso A', 1, '500'], ['Curso B', 1, '500'], ['Curso C', 1, '500']]);
        $usd = $this->crearVentaConLineas([['Curso A', 1, '50'], ['Curso B', 1, '50'], ['Curso C', 1, '50']], 'USD');
        $this->crearPago($clp, '100', 'CLP', 'aprobado', '2026-11-03 10:00:00');
        $this->crearPago($usd, '100.00', 'USD', 'aprobado', '2026-11-03 10:00:00');
        $admin = $this->administrador();

        // CLP sin decimales: 34 + 33 + 33 (la unidad sobrante va al primer curso por ID, de forma fija)
        $html = $this->actingAs($admin)->get('/ventas?moneda=CLP')->assertOk()->getContent();
        $this->assertSame([
            'Curso A: 34 CLP (34,0 %)', 'Curso B: 33 CLP (33,0 %)', 'Curso C: 33 CLP (33,0 %)',
        ], $this->porciones($html));
        $this->assertSame('100 CLP', $this->totalTorta($html));

        // USD con 2 decimales: 33,34 + 33,33 + 33,33
        $html = $this->actingAs($admin)->get('/ventas?moneda=USD')->assertOk()->getContent();
        $this->assertSame([
            'Curso A: 33,34 USD (33,3 %)', 'Curso B: 33,33 USD (33,3 %)', 'Curso C: 33,33 USD (33,3 %)',
        ], $this->porciones($html));
        $this->assertSame('100,00 USD', $this->totalTorta($html));
        // Las monedas no se mezclan: la torta en USD no incluye el pago en CLP
        $this->assertSame('Importe cobrado (USD) 100,00 USD', $this->tarjeta($html, 'importe-USD'));
    }

    public function test_torta_agrupa_lineas_sin_programa_y_ventas_sin_importe_en_sin_curso_identificado(): void
    {
        Carbon::setTestNow('2026-11-16 12:00:00');
        // Línea cuyo programa no existe: su parte (40 %) va a «Sin curso identificado»
        $mixta = $this->crearVentaConLineas([['Curso A', 1, '60000'], [999999, 1, '40000']]);
        $this->crearPago($mixta, '100000', 'CLP', 'aprobado', '2026-11-02 10:00:00');
        // Líneas que suman cero: el pago completo va a «Sin curso identificado»
        $gratis = $this->crearVentaConLineas([['Curso B', 1, '0']]);
        $this->crearPago($gratis, '20000', 'CLP', 'aprobado', '2026-11-03 10:00:00');
        // Venta sin detalles
        $this->crearPago($this->crearVenta(), '5000', 'CLP', 'aprobado', '2026-11-04 10:00:00');

        $html = $this->actingAs($this->administrador())->get('/ventas')->assertOk()->getContent();

        $this->assertSame([
            'Curso A: 60.000 CLP (48,0 %)',
            'Sin curso identificado: 65.000 CLP (52,0 %)',
        ], $this->porciones($html));
        $this->assertSame('125.000 CLP', $this->totalTorta($html));
        $this->assertStringNotContainsString('Curso B:', $html);
    }

    public function test_torta_conserva_el_color_de_cada_curso_al_filtrar_por_fecha(): void
    {
        Carbon::setTestNow('2026-11-16 12:00:00');
        $a = $this->crearVentaConLineas([['Curso A', 1, '1000']]);
        $b = $this->crearVentaConLineas([['Curso B', 1, '1000']]);
        $this->crearPago($a, '300000', 'CLP', 'aprobado', '2026-09-10 10:00:00');
        $this->crearPago($b, '100000', 'CLP', 'aprobado', '2026-10-10 10:00:00');
        $this->crearPago($a, '10000', 'CLP', 'aprobado', '2026-10-11 10:00:00');
        $admin = $this->administrador();

        $todo = $this->actingAs($admin)->get('/ventas')->assertOk()->getContent();
        $octubre = $this->actingAs($admin)->get('/ventas?desde=2026-10-01&hasta=2026-10-31')->assertOk()->getContent();

        // En octubre Curso B pasa a ser el mayor, pero cada curso mantiene su color
        $this->assertSame('Curso B: 100.000 CLP (90,9 %)', $this->porciones($octubre)[0]);
        $this->assertSame($this->colorPorcion($todo, 'Curso A'), $this->colorPorcion($octubre, 'Curso A'));
        $this->assertSame($this->colorPorcion($todo, 'Curso B'), $this->colorPorcion($octubre, 'Curso B'));
        $this->assertNotSame($this->colorPorcion($todo, 'Curso A'), $this->colorPorcion($todo, 'Curso B'));
    }

    public function test_con_mas_de_8_cursos_los_menores_se_agrupan_en_otros_cursos(): void
    {
        Carbon::setTestNow('2026-11-16 12:00:00');
        // 9 cursos con ingresos de 9.000, 8.000, …, 1.000
        foreach (range(1, 9) as $n) {
            $venta = $this->crearVentaConLineas([['Curso ' . $n, 1, '1000']]);
            $this->crearPago($venta, (string) ((10 - $n) * 1000), 'CLP', 'aprobado', '2026-11-0' . $n . ' 10:00:00');
        }

        $porciones = $this->porciones($this->actingAs($this->administrador())->get('/ventas')->assertOk()->getContent());

        $this->assertCount(8, $porciones);
        $this->assertSame('Curso 1: 9.000 CLP (20,0 %)', $porciones[0]);
        $this->assertSame('Curso 7: 3.000 CLP (6,7 %)', $porciones[6]);
        // Cursos 8 y 9 (2.000 + 1.000) se agrupan
        $this->assertSame('Otros cursos: 3.000 CLP (6,7 %)', $porciones[7]);
    }

    public function test_torta_muestra_tooltip_y_leyenda_con_curso_importe_y_porcentaje(): void
    {
        Carbon::setTestNow('2026-11-16 12:00:00');
        $venta = $this->crearVentaConLineas([['Curso A', 1, '3000'], ['Curso B', 1, '1000']]);
        $this->crearPago($venta, '80000', 'CLP', 'aprobado', '2026-11-02 10:00:00');

        $html = html_entity_decode($this->actingAs($this->administrador())->get('/ventas')->assertOk()->getContent(), ENT_QUOTES);

        $this->assertMatchesRegularExpression('#data-tip-label="Curso A"\s+data-tip-valor="60\.000 CLP · 75,0 %"#u', $html);
        $this->assertMatchesRegularExpression('#data-tip-label="Curso B"\s+data-tip-valor="20\.000 CLP · 25,0 %"#u', $html);
        $this->assertMatchesRegularExpression('#data-porcion="\d+">.*?Curso A</span>.*?60\.000 CLP</span>.*?75,0 %#s', $html);
    }

    // ---------------------------------------------------------------------
    // Solo lectura
    // ---------------------------------------------------------------------

    public function test_la_pantalla_es_de_solo_lectura(): void
    {
        $admin = $this->administrador();

        $this->actingAs($admin)->post('/ventas')->assertStatus(405);
        $html = $this->actingAs($admin)->get('/ventas')->getContent();
        $this->assertStringNotContainsString('method="POST" action="' . route('ventas.index'), $html);
    }
}
