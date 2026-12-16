<?php

namespace Tests\Feature;

use App\Mail\ReporteProgramadoMail;
use App\Models\ContactoEmpresa;
use App\Models\Licencia;
use App\Models\Persona;
use App\Models\ReglaAutomatica;
use App\Models\ReporteProgramado;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\Automatizacion\EnvioReportes;
use App\Services\Systeme\FirmaWebhookSysteme;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Fase 6 — Webhook firmado de Systeme.io (firma e idempotencia), ventas, reglas automáticas
 * (motor e interfaz) y envío de reportes programados. SQLite en memoria, datos ficticios,
 * Systeme.io y correo simulados.
 */
class AutomatizacionTest extends TestCase
{
    private const SECRETO = 'secreto-ficticio-de-pruebas';

    private int $empresa;
    private int $programa;
    private int $cupo;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.systeme.eventos_secret' => self::SECRETO, 'services.systeme.api_key' => 'clave-ficticia']);
        Carbon::setTestNow('2026-11-30 12:00:00');
        $this->crearEsquema();
        $this->sembrar();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function crearEsquema(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->timestamp('email_verified_at')->nullable();
            $t->string('password'); $t->boolean('is_active')->default(false); $t->rememberToken(); $t->timestamps();
        });
        Schema::create('persona', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('nombres'); $t->string('apellidos'); $t->string('email');
            foreach (['tipo_documento', 'numero_documento', 'pais_documento', 'telefono'] as $c) { $t->string($c)->nullable(); }
            $t->string('origen_lead')->default('manual'); $t->string('estado')->default('lead'); $t->string('id_systeme_contacto')->nullable()->unique();
            $t->dateTime('creado_en')->nullable(); $t->dateTime('anonimizada_en')->nullable(); $t->dateTime('bloqueada_en')->nullable();
        });
        Schema::create('usuario', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id')->nullable()->unique(); $t->string('proveedor_auth'); $t->string('sujeto_auth'); $t->boolean('activo')->default(true);
        });
        Schema::create('usuario_rol', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('usuario_id'); $t->string('rol'); $t->bigInteger('empresa_id')->nullable(); $t->bigInteger('empresa_scope')->default(0);
        });
        Schema::create('empresa', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('rut'); $t->string('razon_social'); $t->string('nombre_fantasia')->nullable();
            $t->string('id_systeme_subcuenta')->nullable(); $t->string('systeme_tag_id')->nullable(); $t->string('systeme_tag_nombre')->nullable();
        });
        Schema::create('evento_integracion', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('proveedor')->default('systeme'); $t->string('clave_idempotencia'); $t->string('tipo'); $t->longText('payload');
            $t->dateTime('recibido_en', 6)->useCurrent(); $t->dateTime('procesado_en', 6)->nullable(); $t->integer('intentos')->default(0);
            $t->text('error')->nullable(); $t->string('estado')->default('pendiente'); $t->unique(['proveedor', 'clave_idempotencia']);
        });
        Schema::create('auditoria_acceso', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('usuario_id'); $t->bigInteger('empresa_id')->nullable(); $t->string('accion');
            $t->string('recurso'); $t->string('registro_id')->nullable(); $t->dateTime('ocurrido_en', 6)->useCurrent();
        });
        Schema::create('regla_automatica', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('empresa_id')->nullable(); $t->string('nombre'); $t->longText('condicion'); $t->longText('accion');
            $t->boolean('activa')->default(false); $t->integer('version')->default(1);
        });
        Schema::create('programa', function (Blueprint $t) { $t->bigInteger('id', true); $t->string('nombre'); $t->string('codigo')->nullable(); $t->string('id_systeme_curso')->nullable(); });
        Schema::create('cohorte', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('programa_id'); $t->bigInteger('empresa_id')->nullable(); $t->string('nombre');
            $t->date('fecha_inicio')->nullable(); $t->date('fecha_fin')->nullable(); $t->string('estado')->default('en_curso');
        });
        Schema::create('contrato', function (Blueprint $t) { $t->bigInteger('id', true); $t->bigInteger('empresa_id'); });
        Schema::create('historial_laboral', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->bigInteger('empresa_id'); $t->string('cargo'); $t->string('area');
            $t->string('nivel_jerarquico')->default('operativo'); $t->date('fecha_inicio'); $t->date('fecha_fin')->nullable();
        });
        Schema::create('inscripcion', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->bigInteger('cohorte_id'); $t->bigInteger('empresa_id')->nullable();
            $t->bigInteger('historial_laboral_id')->nullable(); $t->string('estado')->default('activo'); $t->decimal('avance_pct', 5, 2)->nullable();
            $t->decimal('nota_final', 3, 2)->nullable(); $t->date('plazo')->nullable(); $t->dateTime('ultimo_ingreso')->nullable(); $t->dateTime('ultimo_avance_en')->nullable();
            $t->string('id_systeme_inscripcion')->nullable();
        });
        Schema::create('modulo', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('programa_id'); $t->string('titulo'); $t->integer('orden'); $t->string('id_systeme_modulo')->nullable(); $t->boolean('systeme_presente')->nullable();
        });
        Schema::create('venta', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_pagadora_id')->nullable(); $t->bigInteger('empresa_pagadora_id')->nullable(); $t->bigInteger('contrato_id')->nullable();
            $t->bigInteger('vendedor_id')->nullable(); $t->dateTime('fecha', 6)->useCurrent(); $t->char('moneda', 3)->default('CLP'); $t->string('canal');
            $t->string('campana')->nullable(); $t->string('cupon')->nullable(); $t->string('id_systeme_pedido')->nullable()->unique();
        });
        Schema::create('venta_detalle', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('venta_id'); $t->bigInteger('programa_id'); $t->bigInteger('inscripcion_id')->nullable(); $t->text('descripcion');
            $t->integer('cantidad'); $t->decimal('precio_unitario', 14, 2); $t->decimal('descuento', 14, 2)->default(0);
        });
        Schema::create('pago', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('venta_id'); $t->decimal('monto', 14, 2); $t->char('moneda', 3); $t->string('medio'); $t->string('proveedor');
            $t->string('id_transaccion'); $t->string('estado'); $t->dateTime('fecha', 6)->useCurrent(); $t->decimal('comision', 14, 2)->default(0);
            $t->unique(['proveedor', 'id_transaccion']);
        });
        Schema::create('interaccion_marketing', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->string('fuente'); $t->string('campana')->nullable(); $t->string('evento'); $t->dateTime('fecha', 6)->useCurrent();
        });
        Schema::create('contacto_empresa', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('empresa_id'); $t->string('nombre'); $t->string('cargo'); $t->string('email'); $t->string('telefono'); $t->boolean('activo')->default(true);
        });
        Schema::create('reporte_programado', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('empresa_id'); $t->string('nombre'); $t->string('tipo'); $t->string('frecuencia');
            $t->string('zona_horaria')->default('America/Santiago'); $t->dateTime('proxima_ejecucion', 6)->nullable(); $t->boolean('activo')->default(false);
        });
        Schema::create('reporte_destinatario', function (Blueprint $t) {
            $t->bigInteger('reporte_id'); $t->bigInteger('contacto_id'); $t->bigInteger('empresa_id'); $t->primary(['reporte_id', 'contacto_id']);
        });
        Schema::create('kpi_empresa', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('empresa_id'); $t->string('indicador'); $t->string('unidad'); $t->decimal('valor_antes', 18, 4); $t->date('fecha_antes');
            $t->decimal('valor_despues', 18, 4)->nullable(); $t->decimal('beneficio_monetario', 18, 2)->nullable(); $t->decimal('costo_intervencion', 18, 2)->nullable();
        });
        Schema::create('consentimiento', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->string('finalidad'); $t->string('version_texto'); $t->text('texto_aceptado');
            $t->dateTime('otorgado_en', 6); $t->dateTime('revocado_en', 6)->nullable(); $t->string('medio'); $t->string('evidencia_referencia');
        });
        foreach (['2026_11_25_000100_create_operacion_systeme_table', '2026_11_25_000200_create_modulo_completado_table', '2026_11_26_000300_add_base_legal_to_consentimiento_table',
                  '2026_11_27_000100_create_cupo_contrato_table', '2026_11_27_000200_create_licencia_table', '2026_11_27_000300_create_licencia_movimiento_table',
                  '2026_11_30_000100_add_origen_to_auditoria_acceso_table', '2026_11_30_000200_ajustar_regla_automatica_y_crear_regla_ejecucion',
                  '2026_11_30_000300_create_reporte_envio_table', '2026_12_01_000200_create_cuestionario_tables',
                  '2026_12_01_000300_create_cuestionario_intento_tables', '2026_12_01_000400_add_recordatorio_to_cuestionario_intento'] as $m) {
            (require database_path("migrations/{$m}.php"))->up();
        }
        DB::statement('CREATE VIEW v_historial_formacion AS SELECT i.id AS inscripcion_id, i.empresa_id, e.razon_social, p.id AS persona_id, p.nombres, p.apellidos,
            p.numero_documento, p.email, h.area, h.cargo, h.nivel_jerarquico, pr.codigo, pr.nombre AS programa, c.id AS cohorte_id, c.fecha_inicio, c.fecha_fin,
            i.estado, i.avance_pct, NULL AS asistencia_pct, i.nota_final, i.plazo, i.ultimo_ingreso, i.ultimo_avance_en
            FROM inscripcion i JOIN persona p ON p.id = i.persona_id JOIN cohorte c ON c.id = i.cohorte_id JOIN programa pr ON pr.id = c.programa_id
            LEFT JOIN empresa e ON e.id = i.empresa_id LEFT JOIN historial_laboral h ON h.id = i.historial_laboral_id');
    }

    private function sembrar(): void
    {
        $this->empresa = DB::table('empresa')->insertGetId(['rut' => '76086428-5', 'razon_social' => 'Andina Ficticia SpA']);
        $this->programa = DB::table('programa')->insertGetId(['nombre' => 'Liderazgo Consciente', 'id_systeme_curso' => '500']);
        $contrato = DB::table('contrato')->insertGetId(['empresa_id' => $this->empresa]);
        $this->cupo = DB::table('cupo_contrato')->insertGetId(['contrato_id' => $contrato, 'empresa_id' => $this->empresa, 'programa_id' => $this->programa,
            'total' => 5, 'vigencia_desde' => '2026-11-01', 'estado' => 'vigente']);
    }

    // ── Ayudantes ──

    private function persona(string $nombre, ?string $contacto, bool $vinculo = true, array $extra = []): Persona
    {
        $p = Persona::query()->create($extra + ['nombres' => $nombre, 'apellidos' => 'Ficticia', 'email' => mb_strtolower($nombre) . '@ficticia.test',
            'id_systeme_contacto' => $contacto, 'numero_documento' => '11111111-1', 'telefono' => '+56 9 0000 0000']);
        if ($vinculo) {
            DB::table('historial_laboral')->insert(['persona_id' => $p->id, 'empresa_id' => $this->empresa, 'cargo' => 'Analista', 'area' => 'Ventas', 'fecha_inicio' => '2024-01-01']);
        }

        return $p;
    }

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $usuario = Usuario::create(['proveedor_auth' => 'local', 'sujeto_auth' => (string) $user->id, 'activo' => true]);
        UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => UsuarioRol::ROL_ADMINISTRADOR]);

        return $user;
    }

    private function regla(array $datos): ReglaAutomatica
    {
        return ReglaAutomatica::query()->create($datos + ['nombre' => 'Regla ficticia', 'evento' => 'CONTACT_TAG_ADDED', 'activa' => true]);
    }

    /** Envía un webhook firmado como lo hace Systeme.io (HMAC-SHA256 sobre el JSON normalizado). */
    private function webhook(string $evento, array $payload, string $mensajeId, ?string $firma = null, ?string $cuerpo = null)
    {
        $cuerpo ??= json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT); // cuerpo «bonito», sin escapar
        $firma ??= FirmaWebhookSysteme::firmar($cuerpo, self::SECRETO);

        return $this->call('POST', '/webhooks/systeme/eventos', [], [], [], [
            'CONTENT_TYPE'               => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE'   => $firma,
            'HTTP_X_WEBHOOK_MESSAGE_ID'  => $mensajeId,
            'HTTP_X_WEBHOOK_EVENT'       => $evento,
        ], $cuerpo);
    }

    private function etiqueta(string $contacto, string $email, int $tagId, string $tagNombre = 'pago-liderazgo', bool $anidado = false): array
    {
        $c = ['id' => (int) $contacto, 'email' => $email, 'sourceURL' => 'https://landing.ficticia.test/página', 'tags' => [['id' => $tagId, 'name' => $tagNombre]]];

        return ['contact' => $anidado ? ['contact' => $c] : $c, 'tag' => ['id' => $tagId, 'name' => $tagNombre]];
    }

    private function venta(string $pedido, int $monto, string $moneda = 'clp', array $extra = []): array
    {
        return array_replace_recursive([
            'customer'   => ['id' => 1, 'contactId' => 777001, 'email' => 'Compradora@Ficticia.test', 'paymentProcessor' => 'stripe', 'fields' => ['first_name' => 'Carla', 'surname' => 'Compradora']],
            'order'      => ['id' => (int) $pedido, 'createdAt' => '2026-11-29T15:30:00+00:00'],
            'orderItem'  => ['id' => 1, 'resources' => [['course' => ['id' => 500]]]],
            'pricePlan'  => ['id' => 9, 'name' => 'Liderazgo Consciente · pago único', 'type' => 'one_shot', 'amount' => $monto, 'currency' => $moneda],
            'coupon'     => ['code' => 'BLACK20'],
            'funnelStep' => ['funnel' => ['name' => 'Embudo Liderazgo']],
        ], $extra);
    }

    // ── Webhook firmado ──

    public function test_valida_la_firma_y_no_procesa_dos_veces_el_mismo_mensaje(): void
    {
        $payload = $this->etiqueta('900001', 'nadie@ficticia.test', 55);

        config(['services.systeme.eventos_secret' => '']);
        $this->webhook('CONTACT_TAG_ADDED', $payload, 'msg-1')->assertStatus(503);
        config(['services.systeme.eventos_secret' => self::SECRETO]);

        $this->webhook('CONTACT_TAG_ADDED', $payload, 'msg-1', str_repeat('a', 64))->assertStatus(401);
        $this->webhook('CONTACT_TAG_ADDED', $payload, 'msg-1', 'no-hex')->assertStatus(401);
        $this->assertSame(0, DB::table('evento_integracion')->count());

        // Firma sobre el JSON normalizado (con «\/» y «á»), aunque el cuerpo llegue sin escapar
        $this->webhook('CONTACT_TAG_ADDED', $payload, 'msg-1')->assertOk()->assertJson(['resultado' => 'procesado']);
        $this->webhook('CONTACT_TAG_ADDED', $payload, 'msg-1')->assertOk()->assertJson(['resultado' => 'duplicado']);
        // También se acepta la firma sobre el cuerpo tal como llegó
        $crudo = json_encode($payload);
        $this->webhook('CONTACT_TAG_ADDED', $payload, 'msg-2', hash_hmac('sha256', $crudo, self::SECRETO), $crudo)->assertOk();
        // Un evento sin procesador queda pendiente (2xx para que Systeme.io no reintente)
        $this->webhook('CONTACT_OPT_IN', $payload, 'msg-3')->assertOk()->assertJson(['resultado' => 'pendiente']);

        $eventos = DB::table('evento_integracion')->where('proveedor', 'systeme_api')->orderBy('id')->get();
        $this->assertSame(['msg-1', 'msg-2', 'msg-3'], $eventos->pluck('clave_idempotencia')->all());
        $this->assertSame(['procesado', 'procesado', 'pendiente'], $eventos->pluck('estado')->all());
        $this->assertStringNotContainsString('nadie@ficticia.test', $eventos->implode('payload'), 'el diagnóstico no guarda correos');
    }

    // ── Ventas ──

    public function test_venta_nueva_registra_venta_detalle_y_pago_de_forma_idempotente(): void
    {
        $this->webhook('SALE_NEW', $this->venta('5001', 45000), 'venta-1')->assertOk()->assertJson(['resultado' => 'procesado']);
        $this->webhook('SALE_NEW', $this->venta('5001', 45000), 'venta-1-reintento')->assertOk(); // otro mensaje, mismo pedido

        $venta = DB::table('venta')->sole();
        $this->assertSame(['5001', 'CLP', 'systeme.io', 'Embudo Liderazgo', 'BLACK20'], [$venta->id_systeme_pedido, $venta->moneda, $venta->canal, $venta->campana, $venta->cupon]);
        $pago = DB::table('pago')->sole();
        $this->assertSame(['45000.00', 'CLP', 'stripe', 'systeme.io', 'order:5001', 'aprobado'], [number_format((float) $pago->monto, 2, '.', ''), $pago->moneda, $pago->medio, $pago->proveedor, $pago->id_transaccion, $pago->estado]);
        $detalle = DB::table('venta_detalle')->sole();
        $this->assertSame([$this->programa, 45000.0], [(int) $detalle->programa_id, (float) $detalle->precio_unitario]);

        // La compradora no existía: queda registrada como lead con su contacto de Systeme.io
        $persona = Persona::query()->findOrFail($venta->persona_pagadora_id);
        $this->assertSame(['Carla', 'compradora@ficticia.test', 'lead', '777001'], [$persona->nombres, $persona->email, $persona->estado, $persona->id_systeme_contacto]);
        $this->assertSame('sistema', DB::table('auditoria_acceso')->where('recurso', 'venta.systeme')->value('origen'));

        // EUR: el monto viene en centavos
        $this->webhook('SALE_NEW', $this->venta('5002', 1234, 'eur', ['customer' => ['paymentProcessor' => 'paypal']]), 'venta-2')->assertOk();
        $this->assertSame([12.34, 'EUR', 'otro'], [(float) DB::table('pago')->where('id_transaccion', 'order:5002')->value('monto'),
            DB::table('pago')->where('id_transaccion', 'order:5002')->value('moneda'), DB::table('pago')->where('id_transaccion', 'order:5002')->value('medio')]);

        // Sin correo ni contacto conocido: 422 y el evento queda con error
        $sinCorreo = $this->venta('5003', 100, 'clp', ['customer' => ['contactId' => 1, 'email' => '']]);
        $this->webhook('SALE_NEW', $sinCorreo, 'venta-3')->assertStatus(422);
        $this->assertSame('error', DB::table('evento_integracion')->where('clave_idempotencia', 'venta-3')->value('estado'));
    }

    public function test_venta_anulada_anula_el_pago_aunque_llegue_antes_que_la_venta(): void
    {
        $this->webhook('SALE_NEW', $this->venta('6001', 30000), 'v-1')->assertOk();
        $this->webhook('SALE_CANCELED', $this->venta('6001', 30000), 'v-2')->assertOk()->assertJson(['resultado' => 'procesado']);
        $this->assertSame('anulado', DB::table('pago')->where('id_transaccion', 'order:6001')->value('estado'));

        $this->webhook('SALE_CANCELED', $this->venta('6002', 30000), 'v-3')->assertOk();
        $this->assertSame(1, DB::table('venta')->where('id_systeme_pedido', '6002')->count());
        $this->assertSame('anulado', DB::table('pago')->where('id_transaccion', 'order:6002')->value('estado'));
        // La venta que llega después no la reactiva ni la duplica
        $this->webhook('SALE_NEW', $this->venta('6002', 30000), 'v-4')->assertOk();
        $this->assertSame(['anulado'], DB::table('pago')->where('id_transaccion', 'order:6002')->pluck('estado')->all());
    }

    // ── Motor de reglas ──

    public function test_etiqueta_agregada_habilita_licencia_con_traza_y_proteccion_contra_bucles(): void
    {
        Http::fake(['api.systeme.io/*' => Http::response(['id' => 8001], 201)]);
        $ana = $this->persona('Ana', '900001');
        $regla = $this->regla(['condicion' => ['tag_id' => '55'], 'accion' => ['tipo' => 'habilitar_licencia', 'cupo_contrato_id' => $this->cupo], 'empresa_id' => $this->empresa]);
        $this->regla(['nombre' => 'Otra etiqueta', 'condicion' => ['tag_id' => '99'], 'accion' => ['tipo' => 'registrar_interaccion', 'evento' => 'x']]);

        // El contacto puede venir anidado («contact.contact»), como en un ejemplo de la documentación
        $this->webhook('CONTACT_TAG_ADDED', $this->etiqueta('900001', 'ana@ficticia.test', 55, anidado: true), 'e-1')->assertOk();

        $licencia = Licencia::query()->where('persona_id', $ana->id)->sole();
        $this->assertSame(['activa', $this->cupo], [$licencia->estado, (int) $licencia->cupo_contrato_id]);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/school/courses/500/enrollments'));
        $ejecucion = $regla->ejecuciones()->sole();
        $this->assertSame(['ejecutada', 1, $licencia->id], [$ejecucion->resultado, $ejecucion->regla_version, $ejecucion->detalle['licencia_id']]);
        $this->assertSame(0, DB::table('regla_ejecucion')->where('regla_id', '!=', $regla->id)->count(), 'la regla de otra etiqueta no corre');
        $this->assertSame(['sistema', null], array_values((array) DB::table('auditoria_acceso')->where('recurso', 'regla_automatica.ejecucion')->select('origen', 'usuario_id')->first()));
        $this->assertSame('sistema', DB::table('auditoria_acceso')->where('recurso', 'licencia')->value('origen'));

        // Otro mensaje con la misma etiqueta antes de 10 minutos: protección contra bucles
        $this->webhook('CONTACT_TAG_ADDED', $this->etiqueta('900001', 'ana@ficticia.test', 55), 'e-2')->assertOk();
        $this->assertSame('omitida', $regla->ejecuciones()->first()->resultado);
        $this->assertStringContainsString('Protección contra bucles', $regla->ejecuciones()->first()->detalle['motivo']);

        // Fuera de la empresa de la regla, o con tratamiento bloqueado: se omite
        $this->persona('Bruno', '900002', vinculo: false);
        $this->webhook('CONTACT_TAG_ADDED', $this->etiqueta('900002', 'bruno@ficticia.test', 55), 'e-3')->assertOk();
        $this->persona('Eva', '900003', extra: ['bloqueada_en' => now()]);
        $this->webhook('CONTACT_TAG_ADDED', $this->etiqueta('900003', 'eva@ficticia.test', 55), 'e-4')->assertOk();
        $motivos = $regla->ejecuciones()->take(2)->get()->map(fn ($e) => $e->detalle['motivo'])->all();
        $this->assertSame(['La persona tiene el tratamiento de datos bloqueado (Ley 21.719).', 'La persona no tiene vínculo vigente con la empresa de la regla.'], $motivos);
        $this->assertSame(1, Licencia::count());
    }

    public function test_etiqueta_quitada_suspende_y_otras_acciones_encolan_o_registran(): void
    {
        Http::fake(['api.systeme.io/*' => Http::response(null, 204)]);
        $ana = $this->persona('Ana', '900001');
        DB::table('licencia')->insert(['cupo_contrato_id' => $this->cupo, 'persona_id' => $ana->id, 'estado' => 'activa', 'id_systeme_inscripcion' => '7001', 'habilitada_en' => now()]);
        $this->regla(['nombre' => 'Baja', 'evento' => 'CONTACT_TAG_REMOVED', 'condicion' => ['tag_nombre' => 'Alumno Activo'],
            'accion' => ['tipo' => 'suspender_licencia', 'cupo_contrato_id' => $this->cupo, 'motivo' => 'Se quitó la etiqueta de alumno activo']]);
        $this->regla(['nombre' => 'Etiqueta', 'condicion' => ['tag_id' => '60'], 'accion' => ['tipo' => 'asignar_etiqueta', 'tag_id' => '61']]);
        $this->regla(['nombre' => 'Marketing', 'condicion' => ['tag_id' => '60'], 'accion' => ['tipo' => 'registrar_interaccion', 'evento' => 'webinar_asistio', 'campana' => 'Noviembre']]);

        // El nombre de la etiqueta se compara sin distinguir mayúsculas
        $this->webhook('CONTACT_TAG_REMOVED', $this->etiqueta('900001', 'ana@ficticia.test', 70, 'alumno activo'), 'q-1')->assertOk();
        $licencia = Licencia::query()->sole();
        $this->assertSame(['suspendida', 'Se quitó la etiqueta de alumno activo'], [$licencia->estado, $licencia->motivo]);
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/api/school/enrollments/7001'));

        $this->webhook('CONTACT_TAG_ADDED', $this->etiqueta('900001', 'ana@ficticia.test', 60, 'webinar'), 'q-2')->assertOk();
        $op = DB::table('operacion_systeme')->where('tipo', 'asignar_etiqueta')->sole();
        $this->assertSame(['contact_id' => '900001', 'tag_id' => '61'], json_decode($op->payload, true));
        $this->assertSame(['webinar_asistio', 'Noviembre', 'systeme.io'], array_values((array) DB::table('interaccion_marketing')->select('evento', 'campana', 'fuente')->first()));

        // Una regla desactivada no corre
        ReglaAutomatica::query()->where('nombre', 'Marketing')->update(['activa' => false]);
        $this->travel(11)->minutes();
        $this->webhook('CONTACT_TAG_ADDED', $this->etiqueta('900001', 'ana@ficticia.test', 60, 'webinar'), 'q-3')->assertOk();
        $this->assertSame(1, DB::table('interaccion_marketing')->count());
    }

    // ── Interfaz de reglas ──

    public function test_administracion_de_reglas_con_version_activacion_y_prueba(): void
    {
        $admin = $this->admin();
        $ana = $this->persona('Ana', '900001');
        $base = ['nombre' => 'Pago confirmado', 'evento' => 'CONTACT_TAG_ADDED', 'condicion_tipo' => 'tag_id', 'condicion_valor' => '55',
                 'empresa_id' => $this->empresa, 'accion_tipo' => 'habilitar_licencia', 'cupo_contrato_id' => $this->cupo, 'activa' => '0'];

        $this->actingAs($admin)->get(route('reglas.index'))->assertOk()->assertSee('Aún no hay reglas');
        $this->actingAs($admin)->post(route('reglas.store'), ['condicion_valor' => 'abc', 'cupo_contrato_id' => ''] + $base)->assertSessionHasErrors(['condicion_valor', 'cupo_contrato_id']);

        $this->actingAs($admin)->post(route('reglas.store'), $base)->assertSessionHasNoErrors();
        $regla = ReglaAutomatica::query()->sole();
        $this->assertSame([['tag_id' => '55'], ['tipo' => 'habilitar_licencia', 'cupo_contrato_id' => $this->cupo], false, 1],
            [$regla->condicion, $regla->accion, $regla->activa, $regla->version]);

        // Cambiar lo que hace sube la versión; cambiar solo el nombre, no
        $this->actingAs($admin)->patch(route('reglas.update', $regla), ['nombre' => 'Pago confirmado (Andina)'] + $base)->assertSessionHasNoErrors();
        $this->assertSame(1, $regla->fresh()->version);
        $this->actingAs($admin)->patch(route('reglas.update', $regla), ['accion_tipo' => 'matricular', 'course_id' => '674252'] + $base)->assertSessionHasNoErrors();
        $this->assertSame([2, ['tipo' => 'matricular', 'course_id' => '674252']], [$regla->fresh()->version, $regla->fresh()->accion]);

        $this->actingAs($admin)->patch(route('reglas.alternar', $regla))->assertSessionHas('status');
        $this->assertTrue($regla->fresh()->activa);

        // Probar: simulación sin efectos
        $this->actingAs($admin)->post(route('reglas.probar', $regla), ['email' => 'ana@ficticia.test'])
            ->assertSessionHas('prueba', ['ok' => true, 'texto' => 'Se ejecutaría: Matricularla en el curso 674252 de Systeme.io.']);
        $this->actingAs($admin)->post(route('reglas.probar', $regla), ['email' => 'nadie@ficticia.test'])->assertSessionHasErrorsIn('prueba', 'email');
        $this->assertSame('simulada', $regla->ejecuciones()->sole()->resultado);
        $this->assertSame(0, DB::table('operacion_systeme')->count(), 'probar no ejecuta nada');

        $this->actingAs($admin)->get(route('reglas.edit', $regla))->assertOk()->assertSee('Prueba (simulada)')->assertSee('Ana Ficticia');
        $this->assertSame(['creacion', 'modificacion'], DB::table('auditoria_acceso')->where('recurso', 'regla_automatica')->orderBy('id')->pluck('accion')->unique()->values()->all());

        // Solo administradores
        $facilitador = User::factory()->create(['is_active' => true]);
        $u = Usuario::create(['proveedor_auth' => 'local', 'sujeto_auth' => (string) $facilitador->id, 'activo' => true]);
        UsuarioRol::create(['usuario_id' => $u->id, 'rol' => UsuarioRol::ROL_FACILITADOR]);
        $this->actingAs($facilitador)->get(route('reglas.index'))->assertForbidden();
    }

    // ── Reportes programados ──

    public function test_envia_reportes_vencidos_a_destinatarios_activos_y_agenda_el_siguiente_turno(): void
    {
        Mail::fake();
        $ana = $this->persona('Ana', '900001');
        DB::table('licencia')->insert(['cupo_contrato_id' => $this->cupo, 'persona_id' => $ana->id, 'estado' => 'activa', 'id_systeme_inscripcion' => '7001', 'habilitada_en' => now()]);
        $activo = ContactoEmpresa::query()->create(['empresa_id' => $this->empresa, 'nombre' => 'Paula RRHH', 'cargo' => 'Jefa', 'email' => 'paula@andina.test', 'telefono' => '+56911111111', 'activo' => true]);
        $inactivo = ContactoEmpresa::query()->create(['empresa_id' => $this->empresa, 'nombre' => 'Ex RRHH', 'cargo' => 'Ex', 'email' => 'ex@andina.test', 'telefono' => '+56922222222', 'activo' => false]);

        // Vencido hace 3 meses (el programador estuvo detenido): se envía una vez y salta al próximo turno futuro
        $reporte = ReporteProgramado::query()->create(['empresa_id' => $this->empresa, 'nombre' => 'Avance mensual', 'tipo' => 'avance_formacion',
            'frecuencia' => 'mensual', 'zona_horaria' => 'America/Santiago', 'proxima_ejecucion' => '2026-08-31 12:00:00', 'activo' => true]);
        $reporte->destinatarios()->sync([$activo->id => ['empresa_id' => $this->empresa], $inactivo->id => ['empresa_id' => $this->empresa]]);
        $pausado = ReporteProgramado::query()->create(['empresa_id' => $this->empresa, 'nombre' => 'Pausado', 'tipo' => 'resumen_general',
            'frecuencia' => 'semanal', 'proxima_ejecucion' => '2026-11-01 12:00:00', 'activo' => false]);
        $sinDestinatarios = ReporteProgramado::query()->create(['empresa_id' => $this->empresa, 'nombre' => 'Sin nadie', 'tipo' => 'resumen_general',
            'frecuencia' => 'semanal', 'proxima_ejecucion' => '2026-11-30 11:00:00', 'activo' => true]);

        $this->artisan('reportes:enviar')->expectsOutputToContain('Reportes procesados: 2')->assertSuccessful();

        Mail::assertSent(ReporteProgramadoMail::class, 1);
        Mail::assertSent(ReporteProgramadoMail::class, function (ReporteProgramadoMail $m) {
            $html = $m->render();

            return $m->hasTo('paula@andina.test') && str_contains($html, 'Ana Ficticia') && str_contains($html, 'Liderazgo Consciente')
                && ! str_contains($html, '11111111-1') && ! str_contains($html, '+56 9 0000 0000');
        });

        $envio = DB::table('reporte_envio')->where('reporte_id', $reporte->id)->sole();
        $this->assertSame(['enviado', 1], [$envio->estado, (int) $envio->destinatarios]);
        $this->assertSame(1, json_decode($envio->resumen, true)['colaboradores']);
        $this->assertStringNotContainsString('ana@', (string) $envio->resumen);
        // 31/08 08:00 en Chile (invierno, UTC−4) + meses sin desborde → el primero posterior a hoy es el 30/12 a las 08:00 de Chile
        // (verano, UTC−3 = 11:00 UTC): se conserva la hora local aunque cambie el horario
        $this->assertSame('2026-12-30 11:00', $reporte->fresh()->proxima_ejecucion->format('Y-m-d H:i'));
        $this->assertSame('sin_destinatarios', DB::table('reporte_envio')->where('reporte_id', $sinDestinatarios->id)->value('estado'));
        $this->assertSame(0, DB::table('reporte_envio')->where('reporte_id', $pausado->id)->count());
        $this->assertSame(2, DB::table('auditoria_acceso')->where('recurso', 'reporte_programado.envio')->where('origen', 'sistema')->count());

        // Una segunda pasada (o una ejecución en paralelo) no vuelve a enviar el mismo turno
        $this->artisan('reportes:enviar')->expectsOutputToContain('No hay reportes por enviar.');
        $this->assertNull(app(EnvioReportes::class)->procesar($reporte->id));
        Mail::assertSent(ReporteProgramadoMail::class, 1);
    }

    public function test_el_reporte_de_asistencia_informa_el_resultado_y_no_la_nota(): void
    {
        $ana = $this->persona('Ana', '900001');
        DB::table('licencia')->insert(['cupo_contrato_id' => $this->cupo, 'persona_id' => $ana->id, 'estado' => 'activa', 'id_systeme_inscripcion' => '7001', 'habilitada_en' => now()]);
        $reporte = ReporteProgramado::query()->create(['empresa_id' => $this->empresa, 'nombre' => 'Asistencia', 'tipo' => 'asistencia',
            'frecuencia' => 'mensual', 'zona_horaria' => 'America/Santiago', 'proxima_ejecucion' => now(), 'activo' => true]);

        $contenido = app(EnvioReportes::class)->contenido($reporte);

        $this->assertSame(['colaborador', 'programa', 'asistencia', 'resultado'], $contenido['columnas']);
        $this->assertSame('Pendiente', $contenido['filas'][0]['resultado']);
        $this->assertArrayNotHasKey('nota', $contenido['filas'][0]);
    }

    public function test_registrar_webhook_revisa_pide_confirmacion_y_no_duplica(): void
    {
        $url = 'https://tunel-ficticio.test/webhooks/systeme/eventos';
        $creados = [];
        Http::fake(function ($r) use (&$creados, $url) {
            if ($r->method() === 'GET' && str_contains($r->url(), '/api/webhooks')) {
                return Http::response(['items' => $creados, 'hasMore' => false]);
            }
            if ($r->method() === 'POST' && str_ends_with($r->url(), '/api/webhooks')) {
                // Como la API real (respuesta del 2026-11-25): las ventas exigen la versión 2
                foreach ($r['subscriptions'] as $i => $s) {
                    if (str_starts_with($s['event'], 'SALE_') && $s['schemaVersion'] !== 2) {
                        return Http::response(['detail' => "subscriptions[{$i}].schemaVersion: Cannot create new subscription for event {$s['event']} with schema version {$s['schemaVersion']}. Use the latest supported version 2."], 422);
                    }
                }
                $creados[] = ['id' => '42', 'url' => $r['url'], 'active' => true, 'subscriptions' => array_map(fn ($s) => $s + ['disabledAt' => null], $r['subscriptions'])];

                return Http::response(end($creados), 201);
            }

            return Http::response(['detail' => 'no simulado'], 500);
        });

        $this->artisan('systeme:registrar-webhook', ['url' => $url, '--revisar' => true])
            ->expectsOutputToContain('[revisar] Se crearía el webhook')->assertSuccessful();
        $this->artisan('systeme:registrar-webhook', ['url' => $url])
            ->expectsConfirmation("Se creará en Systeme.io un webhook firmado hacia {$url} con los eventos CONTACT_TAG_ADDED, CONTACT_TAG_REMOVED, SALE_NEW, SALE_CANCELED. ¿Continuar?", 'no')
            ->assertFailed();
        $this->assertSame([], $creados);

        // Versiones configuradas: etiquetas v1, ventas v2 → se crea al primer intento
        $this->artisan('systeme:registrar-webhook', ['url' => $url])
            ->expectsConfirmation("Se creará en Systeme.io un webhook firmado hacia {$url} con los eventos CONTACT_TAG_ADDED, CONTACT_TAG_REMOVED, SALE_NEW, SALE_CANCELED. ¿Continuar?", 'yes')
            ->expectsOutputToContain('Webhook registrado (#42): CONTACT_TAG_ADDED v1, CONTACT_TAG_REMOVED v1, SALE_NEW v2, SALE_CANCELED v2.')->assertSuccessful();
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['secret'] === self::SECRETO && $r['subscriptions'] === [
            ['event' => 'CONTACT_TAG_ADDED', 'schemaVersion' => 1], ['event' => 'CONTACT_TAG_REMOVED', 'schemaVersion' => 1],
            ['event' => 'SALE_NEW', 'schemaVersion' => 2], ['event' => 'SALE_CANCELED', 'schemaVersion' => 2],
        ]);

        // Ya existe hacia la misma URL: no crea otro
        $this->artisan('systeme:registrar-webhook', ['url' => $url])->expectsOutputToContain('Ya existe un webhook activo hacia esta URL')->assertSuccessful();
        $this->assertCount(1, $creados);
        // URL no pública
        $this->artisan('systeme:registrar-webhook', ['url' => 'http://127.0.0.1:8000/webhooks/systeme/eventos'])->assertFailed();
    }

    public function test_registrar_webhook_ajusta_la_version_que_exige_systeme_y_reintenta(): void
    {
        // Configuración desactualizada (ventas en v1, como antes del 422 real)
        config(['services.systeme.webhook_versiones' => ['CONTACT_TAG_ADDED' => 1, 'CONTACT_TAG_REMOVED' => 1, 'SALE_NEW' => 1, 'SALE_CANCELED' => 1]]);
        $url = 'https://tunel-ficticio.test/webhooks/systeme/eventos';
        $intentos = [];
        Http::fake(function ($r) use (&$intentos) {
            if ($r->method() === 'GET') {
                return Http::response(['items' => [], 'hasMore' => false]);
            }
            $intentos[] = $r['subscriptions'];
            foreach ($r['subscriptions'] as $i => $s) {
                if (str_starts_with($s['event'], 'SALE_') && $s['schemaVersion'] !== 2) {
                    // Systeme.io informa una suscripción por respuesta
                    return Http::response(['detail' => "subscriptions[{$i}].schemaVersion: Cannot create new subscription for event {$s['event']} with schema version 1. Use the latest supported version 2."], 422);
                }
            }

            return Http::response(['id' => '43'], 201);
        });

        $this->artisan('systeme:registrar-webhook', ['url' => $url])
            ->expectsConfirmation("Se creará en Systeme.io un webhook firmado hacia {$url} con los eventos CONTACT_TAG_ADDED, CONTACT_TAG_REMOVED, SALE_NEW, SALE_CANCELED. ¿Continuar?", 'yes')
            ->expectsOutputToContain('Systeme.io exige la versión 2 para SALE_NEW')
            ->expectsOutputToContain('Systeme.io exige la versión 2 para SALE_CANCELED')
            ->expectsOutputToContain('SALE_NEW v2, SALE_CANCELED v2.')
            ->assertSuccessful();
        $this->assertCount(3, $intentos);
    }

    public function test_registrar_webhook_no_reintenta_un_rechazo_que_no_es_de_version(): void
    {
        $url = 'https://tunel-ficticio.test/webhooks/systeme/eventos';
        Http::fake(fn ($r) => $r->method() === 'GET'
            ? Http::response(['items' => [], 'hasMore' => false])
            : Http::response(['detail' => 'url: This value is not a valid URL.'], 422));
        $this->artisan('systeme:registrar-webhook', ['url' => $url])
            ->expectsConfirmation("Se creará en Systeme.io un webhook firmado hacia {$url} con los eventos CONTACT_TAG_ADDED, CONTACT_TAG_REMOVED, SALE_NEW, SALE_CANCELED. ¿Continuar?", 'yes')
            ->expectsOutputToContain('Systeme.io rechazó el webhook')->assertFailed();
    }

    public function test_venta_tolera_variantes_de_formato_de_la_version_2(): void
    {
        // Variante plausible de la v2 (no documentada): lista orderItems, contacto anidado, campos como lista y moneda en order
        $payload = [
            'customer'   => ['contact' => ['id' => 777002, 'email' => 'Diego@Ficticia.test', 'fields' => [['slug' => 'first_name', 'value' => 'Diego'], ['slug' => 'surname', 'value' => 'Variante']]],
                             'paymentProcessor' => 'mercadopago'],
            'order'      => ['id' => 7001, 'createdAt' => '2026-11-29T10:00:00+00:00', 'currency' => 'clp'],
            'orderItems' => [['id' => 1, 'pricePlan' => ['name' => 'Plan v2', 'amount' => 59990], 'resources' => [['course' => 500]]]],
        ];

        $this->call('POST', '/webhooks/systeme/eventos', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_WEBHOOK_SIGNATURE' => FirmaWebhookSysteme::firmar(json_encode($payload), self::SECRETO),
            'HTTP_X_WEBHOOK_MESSAGE_ID' => 'v2-1', 'HTTP_X_WEBHOOK_EVENT' => 'SALE_NEW', 'HTTP_X_WEBHOOK_SCHEMA_VERSION' => '2',
        ], json_encode($payload))->assertOk()->assertJson(['resultado' => 'procesado']);

        $pago = DB::table('pago')->sole();
        $this->assertSame([59990.0, 'CLP', 'mercado_pago', 'aprobado'], [(float) $pago->monto, $pago->moneda, $pago->medio, $pago->estado]);
        $this->assertSame([$this->programa, 'Plan v2'], [(int) DB::table('venta_detalle')->value('programa_id'), DB::table('venta_detalle')->value('descripcion')]);
        $persona = Persona::query()->where('email', 'diego@ficticia.test')->sole();
        $this->assertSame(['Diego', 'Variante', '777002'], [$persona->nombres, $persona->apellidos, $persona->id_systeme_contacto]);

        // El diagnóstico guarda la versión y la estructura (sin valores) para ajustar con el primer evento real
        $diagnostico = json_decode(DB::table('evento_integracion')->where('clave_idempotencia', 'v2-1')->value('payload'), true);
        $this->assertSame('2', $diagnostico['schema_version']);
        $this->assertContains('orderItems.0.pricePlan.amount', $diagnostico['estructura']);
        $this->assertStringNotContainsString('diego', mb_strtolower(json_encode($diagnostico)));
    }

    public function test_el_siguiente_turno_respeta_frecuencia_y_zona_horaria(): void
    {
        $envio = app(EnvioReportes::class);
        // 09:00 en Chile = 12:00 UTC (verano); semanal y trimestral
        $this->assertSame('2026-12-07 12:00', $envio->siguiente(Carbon::parse('2026-11-30 12:00:00'), 'semanal', 'America/Santiago')->format('Y-m-d H:i'));
        $this->assertSame('2027-02-28 12:00', $envio->siguiente(Carbon::parse('2026-11-30 12:00:00'), 'trimestral', 'America/Santiago')->format('Y-m-d H:i'));
        $this->assertSame('2026-12-01 12:00', $envio->siguiente(Carbon::parse('2026-11-30 12:00:00'), 'diaria', 'America/Santiago')->format('Y-m-d H:i'));
    }
}
