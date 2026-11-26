<?php

namespace Tests\Feature;

use App\Http\Controllers\SolicitudReunionController;
use App\Models\Persona;
use App\Models\Reunion;
use App\Models\SolicitudReunion;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\Calendly\FirmaWebhook;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Agendamiento de reuniones con Calendly: formulario de la landing, webhooks firmados y panel.
 * Datos ficticios en SQLite en memoria; las peticiones HTTP externas están bloqueadas (TestCase).
 */
class AgendamientoReunionesTest extends TestCase
{
    private const CLAVE_FIRMA = 'clave-de-firma-de-prueba';
    private const EVENTO_URL = 'https://calendly.com/jorge-de-prueba/reunion-estrategica';

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquema();
        (require base_path('database/migrations/2026_11_19_000100_create_solicitud_reunion_y_reunion_tables.php'))->up();

        config([
            'services.calendly.event_url'           => self::EVENTO_URL,
            'services.calendly.webhook_signing_key' => self::CLAVE_FIRMA,
            'services.calendly.token'               => null,
            'services.calendly.timezone'            => 'America/Santiago',
        ]);
        Carbon::setTestNow('2026-11-19 12:00:00');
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
            $t->bigInteger('id', true); $t->string('nombres'); $t->string('apellidos');
            $t->string('tipo_documento')->nullable(); $t->string('numero_documento')->nullable(); $t->string('pais_documento')->nullable();
            $t->string('email'); $t->string('telefono')->nullable(); $t->string('pais')->nullable(); $t->string('region')->nullable();
            $t->string('ciudad')->nullable(); $t->date('fecha_nacimiento')->nullable(); $t->string('genero')->nullable();
            $t->string('nivel_educacional')->nullable(); $t->string('linkedin')->nullable();
            $t->string('origen_lead'); $t->string('estado')->default('lead'); $t->string('id_systeme_contacto')->nullable()->unique();
            $t->dateTime('creado_en')->useCurrent();
        });
        // Tablas que carga la ficha de Persona
        Schema::create('programa', function (Blueprint $t) { $t->bigInteger('id', true); $t->string('nombre'); });
        Schema::create('empresa', function (Blueprint $t) { $t->bigInteger('id', true); $t->string('razon_social'); });
        Schema::create('historial_laboral', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->bigInteger('empresa_id')->nullable();
            $t->string('cargo')->nullable(); $t->string('area')->nullable(); $t->string('nivel_jerarquico')->nullable();
            $t->date('fecha_inicio')->nullable(); $t->date('fecha_fin')->nullable();
        });
        Schema::create('cohorte', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('programa_id'); $t->string('nombre'); $t->date('fecha_inicio'); $t->date('fecha_fin');
        });
        Schema::create('inscripcion', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->bigInteger('cohorte_id'); $t->string('estado')->default('inscrito');
        });
        Schema::create('v_asistencia_inscripcion', function (Blueprint $t) {
            $t->bigInteger('inscripcion_id')->primary(); $t->decimal('asistencia_pct', 5, 2)->nullable();
        });
        Schema::create('usuario', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id')->nullable()->unique();
            $t->string('proveedor_auth'); $t->string('sujeto_auth'); $t->boolean('activo')->default(true);
        });
        Schema::create('usuario_rol', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('usuario_id'); $t->string('rol');
            $t->bigInteger('empresa_id')->nullable(); $t->bigInteger('empresa_scope')->default(0);
        });
        Schema::create('evento_integracion', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('proveedor')->default('systeme'); $t->string('clave_idempotencia');
            $t->string('tipo'); $t->longText('payload'); $t->dateTime('recibido_en', 6)->useCurrent();
            $t->dateTime('procesado_en', 6)->nullable(); $t->integer('intentos')->default(0); $t->text('error')->nullable();
            $t->string('estado')->default('pendiente');
            $t->unique(['proveedor', 'clave_idempotencia']);
        });
    }

    // ---------------------------------------------------------------------
    // Ayudantes
    // ---------------------------------------------------------------------

    private function cuenta(?string $rol = null): User
    {
        $user = User::factory()->create(['is_active' => true]);
        if ($rol !== null) {
            $usuario = Usuario::create(['proveedor_auth' => Usuario::PROVEEDOR_LOCAL, 'sujeto_auth' => (string) $user->id, 'activo' => true]);
            UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => $rol]);
        }

        return $user;
    }

    private function admin(): User
    {
        return $this->cuenta(UsuarioRol::ROL_ADMINISTRADOR);
    }

    /** Datos válidos del formulario, con la marca de tiempo cifrada de hace 20 segundos. */
    private function formulario(array $cambios = [], int $segundos = 20): array
    {
        return array_merge([
            'nombre'  => 'María José González',
            'email'   => 'Maria.Gonzalez@Empresa-Ficticia.test',
            'empresa' => 'Industrias Ficticias S.A.',
            'cargo'   => 'Gerente General',
            'tamano'  => '51-200',
            'mensaje' => 'Necesitamos ordenar la coordinación entre gerencias y destrabar decisiones.',
            SolicitudReunionController::CAMPO_TRAMPA => '',
            SolicitudReunionController::CAMPO_TIEMPO => Crypt::encryptString((string) (time() - $segundos)),
        ], $cambios);
    }

    private function crearSolicitud(string $email = 'cliente@ficticia.test', array $cambios = []): SolicitudReunion
    {
        return SolicitudReunion::query()->create(array_merge([
            'origen' => 'landing', 'estado' => SolicitudReunion::ESTADO_RECIBIDA,
            'nombre_completo' => 'Cliente Ficticio', 'email' => $email, 'empresa' => 'Empresa Ficticia', 'cargo' => 'Gerente',
            'tamano_organizacion' => '11-50', 'desafio' => 'Un desafío de prueba con más de veinte caracteres.',
            'vinculacion_persona' => SolicitudReunion::SIN_COINCIDENCIA, 'solicitado_en' => now(), 'actualizado_en' => now(),
        ], $cambios));
    }

    /** Payload de invitado de Calendly (estructura de la documentación oficial). */
    private function invitado(string $id, array $cambios = []): array
    {
        return array_replace_recursive([
            'uri'   => "https://api.calendly.com/scheduled_events/EV-{$id}/invitees/INV-{$id}",
            'email' => 'cliente@ficticia.test',
            'name'  => 'Cliente Ficticio',
            'status' => 'active',
            'timezone' => 'America/Santiago',
            'event' => "https://api.calendly.com/scheduled_events/EV-{$id}",
            'created_at' => '2026-11-19T12:00:00.000000Z',
            'rescheduled' => false,
            'old_invitee' => null,
            'new_invitee' => null,
            'cancel_url' => "https://calendly.com/cancellations/INV-{$id}",
            'reschedule_url' => "https://calendly.com/reschedulings/INV-{$id}",
            'tracking' => ['utm_source' => null, 'utm_medium' => null, 'utm_content' => null],
            'questions_and_answers' => [['question' => 'Comentarios', 'answer' => 'Dato personal que no debe quedar en diagnóstico']],
            'scheduled_event' => [
                'uri'        => "https://api.calendly.com/scheduled_events/EV-{$id}",
                'name'       => 'Reunión estratégica',
                'status'     => 'active',
                'start_time' => '2026-11-25T13:00:00.000000Z',
                'end_time'   => '2026-11-25T13:45:00.000000Z',
                'location'   => ['type' => 'google_conference', 'join_url' => "https://meet.google.com/abc-{$id}"],
                'event_memberships' => [[
                    'user' => 'https://api.calendly.com/users/JORGE', 'user_email' => 'jorge@ficticio.test', 'user_name' => 'Jorge Vargas',
                ]],
            ],
        ], $cambios);
    }

    private function evento(string $tipo, array $payload, string $creadoEn = '2026-11-19T12:00:00.000000Z'): array
    {
        return ['event' => $tipo, 'created_at' => $creadoEn, 'created_by' => 'https://api.calendly.com/users/JORGE', 'payload' => $payload];
    }

    private function webhook(array $evento, ?string $clave = self::CLAVE_FIRMA, ?int $marca = null)
    {
        $cuerpo = json_encode($evento);
        $servidor = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($clave !== null) {
            $servidor['HTTP_CALENDLY_WEBHOOK_SIGNATURE'] = FirmaWebhook::firmar($cuerpo, $clave, $marca);
        }

        return $this->call('POST', '/webhooks/calendly', [], [], [], $servidor, $cuerpo);
    }

    // ---------------------------------------------------------------------
    // Formulario de la landing
    // ---------------------------------------------------------------------

    public function test_formulario_valido_guarda_la_solicitud_y_muestra_el_paso_de_agenda_con_precarga(): void
    {
        $persona = Persona::query()->create(['nombres' => 'María José', 'apellidos' => 'González', 'email' => 'maria.gonzalez@empresa-ficticia.test', 'origen_lead' => 'systeme.io']);

        $respuesta = $this->post('/contacto', $this->formulario());

        $respuesta->assertRedirect(route('home') . '#agendar');
        $solicitud = SolicitudReunion::query()->sole();
        $this->assertSame('landing', $solicitud->origen);
        $this->assertSame(SolicitudReunion::ESTADO_RECIBIDA, $solicitud->estado);
        $this->assertTrue(Str::isUuid($solicitud->public_id));
        $this->assertSame('maria.gonzalez@empresa-ficticia.test', $solicitud->email);
        $this->assertSame('María José González', $solicitud->nombre_completo);
        $this->assertSame('51-200', $solicitud->tamano_organizacion);
        $this->assertNotNull($solicitud->solicitado_en);
        // Coincidencia única por correo: vinculada, sin cambiar los datos de la persona
        $this->assertSame($persona->id, $solicitud->persona_id);
        $this->assertSame(SolicitudReunion::VINCULADA, $solicitud->vinculacion_persona);
        $this->assertSame('María José', $persona->fresh()->nombres);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('Solicitud recibida', $html);
        $this->assertStringContainsString('Elegir fecha y hora', $html);
        // Precarga y correlación para el calendario embebido
        $this->assertStringContainsString('data-nombre="María José González"', $html);
        $this->assertStringContainsString('data-email="maria.gonzalez@empresa-ficticia.test"', $html);
        $this->assertStringContainsString('data-correlacion="' . $solicitud->public_id . '"', $html);
        $this->assertStringContainsString('data-calendly-url="' . self::EVENTO_URL . '"', $html);
        // Enlace alternativo: con el identificador opaco y sin datos personales en la URL
        $this->assertMatchesRegularExpression('#href="' . preg_quote(self::EVENTO_URL, '#') . '\?utm_source=landing&amp;utm_medium=web&amp;utm_content=' . $solicitud->public_id . '"#', $html);
        $this->assertStringNotContainsString('email=maria', $html);
    }

    public function test_errores_de_validacion_no_guardan_la_solicitud(): void
    {
        $this->post('/contacto', $this->formulario([
            'nombre' => '', 'email' => 'no-es-correo', 'empresa' => '', 'cargo' => '', 'tamano' => 'gigante', 'mensaje' => 'corto',
        ]))->assertSessionHasErrors(['nombre', 'email', 'empresa', 'cargo', 'tamano', 'mensaje']);

        $this->assertSame(0, SolicitudReunion::query()->count());
        $this->assertNull(session(SolicitudReunionController::SESION));

        // El formulario incluye el token CSRF y el campo trampa
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<form id="contact-form"[^>]*method="POST".*?name="_token"#s', $html);
        $this->assertStringContainsString('name="' . SolicitudReunionController::CAMPO_TRAMPA . '"', $html);
        $this->assertStringContainsString('Tamaño de tu organización', $html);
    }

    public function test_proteccion_contra_envios_automatizados(): void
    {
        // Campo trampa completado
        $this->post('/contacto', $this->formulario([SolicitudReunionController::CAMPO_TRAMPA => 'https://spam.test']))
            ->assertSessionHasErrors('formulario');
        // Enviado demasiado rápido (menos de 3 s desde que se mostró)
        $this->post('/contacto', $this->formulario([], segundos: 1))->assertSessionHasErrors('formulario');
        // Sin marca de tiempo o manipulada
        $this->post('/contacto', $this->formulario([SolicitudReunionController::CAMPO_TIEMPO => 'manipulada']))->assertSessionHasErrors('formulario');

        $this->assertSame(0, SolicitudReunion::query()->count());
        $this->assertStringContainsString('No pudimos procesar el envío', session('errors')->first('formulario'));
    }

    public function test_limita_los_envios_seguidos_desde_la_misma_conexion(): void
    {
        RateLimiter::clear('solicitud-min:127.0.0.1');
        for ($i = 0; $i < 3; $i++) {
            $this->post('/contacto', $this->formulario(['email' => "cliente{$i}@ficticia.test"]))->assertRedirect();
        }
        $this->post('/contacto', $this->formulario(['email' => 'cliente9@ficticia.test']))->assertSessionHasErrors('formulario');

        $this->assertSame(3, SolicitudReunion::query()->count());
        $this->assertStringContainsString('varios envíos seguidos', session('errors')->first('formulario'));
    }

    public function test_calendario_sin_configurar_muestra_un_mensaje_claro(): void
    {
        config(['services.calendly.event_url' => null]);
        $this->post('/contacto', $this->formulario())->assertRedirect();

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('El calendario de reservas todavía no está disponible.', $html);
        $this->assertStringContainsString('Tu solicitud quedó guardada', $html);
        $this->assertStringNotContainsString('id="agenda-abrir"', $html);
    }

    public function test_vinculacion_con_persona_en_conflicto_o_sin_coincidencia_nunca_crea_personas(): void
    {
        foreach ([1, 2] as $n) {
            Persona::query()->create(['nombres' => "Duplicada {$n}", 'apellidos' => 'Ficticia', 'email' => 'repetido@ficticia.test', 'origen_lead' => 'manual']);
        }

        $this->post('/contacto', $this->formulario(['email' => 'repetido@ficticia.test']));
        $this->post('/contacto', $this->formulario(['email' => 'nuevo@ficticia.test']));

        $this->assertSame(SolicitudReunion::CONFLICTO, SolicitudReunion::query()->where('email', 'repetido@ficticia.test')->value('vinculacion_persona'));
        $this->assertSame(SolicitudReunion::SIN_COINCIDENCIA, SolicitudReunion::query()->where('email', 'nuevo@ficticia.test')->value('vinculacion_persona'));
        $this->assertSame(2, Persona::query()->count());
    }

    // ---------------------------------------------------------------------
    // Webhooks de Calendly
    // ---------------------------------------------------------------------

    public function test_rechaza_firmas_invalidas_vencidas_o_ausentes(): void
    {
        $evento = $this->evento('invitee.created', $this->invitado('A'));

        $this->webhook($evento, 'otra-clave')->assertStatus(401);
        $this->webhook($evento, self::CLAVE_FIRMA, time() - 600)->assertStatus(401);   // fuera de la tolerancia
        $this->webhook($evento, null)->assertStatus(401);                              // sin cabecera

        // Cuerpo alterado después de firmar
        $firma = FirmaWebhook::firmar(json_encode($evento), self::CLAVE_FIRMA);
        $alterado = $evento;
        $alterado['payload']['scheduled_event']['start_time'] = '2026-12-01T13:00:00.000000Z';
        $this->call('POST', '/webhooks/calendly', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_CALENDLY_WEBHOOK_SIGNATURE' => $firma], json_encode($alterado))
            ->assertStatus(401);

        $this->assertSame(0, Reunion::query()->count());
        $this->assertSame(0, DB::table('evento_integracion')->count());

        // Sin clave configurada el endpoint no acepta eventos
        config(['services.calendly.webhook_signing_key' => null]);
        $this->webhook($evento)->assertStatus(503);
    }

    public function test_reserva_confirmada_se_vincula_por_utm_content_y_guarda_datos_en_utc(): void
    {
        $solicitud = $this->crearSolicitud();

        $respuesta = $this->webhook($this->evento('invitee.created', $this->invitado('A', ['tracking' => ['utm_content' => $solicitud->public_id]])));

        $respuesta->assertOk()->assertJson(['resultado' => 'procesado']);
        $this->assertNull($respuesta->headers->get('Set-Cookie'), 'el webhook no abre sesión');
        $reunion = Reunion::query()->sole();
        $this->assertSame(Reunion::ESTADO_CONFIRMADA, $reunion->estado);
        $this->assertSame($solicitud->id, $reunion->solicitud_reunion_id);
        $this->assertSame('utm_content', $reunion->correlacion);
        $this->assertSame('https://api.calendly.com/scheduled_events/EV-A/invitees/INV-A', $reunion->id_externo_invitado);
        $this->assertSame('https://api.calendly.com/scheduled_events/EV-A', $reunion->id_externo_evento);
        $this->assertSame('2026-11-25 13:00:00', $reunion->inicio->format('Y-m-d H:i:s'));   // UTC
        $this->assertSame('2026-11-25 10:00', $reunion->enZona('inicio')->format('Y-m-d H:i')); // America/Santiago (UTC−3)
        $this->assertSame('America/Santiago', $reunion->invitado_zona_horaria);
        $this->assertSame('Jorge Vargas', $reunion->responsable_nombre);
        $this->assertSame('https://meet.google.com/abc-A', $reunion->enlace_videollamada);
        $this->assertSame(SolicitudReunion::ESTADO_CONFIRMADA, $solicitud->fresh()->estado);

        // Diagnóstico mínimo: sin nombre, correo ni respuestas del invitado
        $diagnostico = DB::table('evento_integracion')->where('proveedor', 'calendly')->sole();
        $this->assertSame('procesado', $diagnostico->estado);
        $this->assertStringNotContainsString('cliente@ficticia.test', $diagnostico->payload);
        $this->assertStringNotContainsString('Cliente Ficticio', $diagnostico->payload);
        $this->assertStringNotContainsString('Dato personal', $diagnostico->payload);
        $this->assertTrue(json_decode($diagnostico->payload, true)['utm_content_present']);
    }

    public function test_reintentos_del_mismo_evento_no_duplican_la_reserva(): void
    {
        $solicitud = $this->crearSolicitud();
        $evento = $this->evento('invitee.created', $this->invitado('A', ['tracking' => ['utm_content' => $solicitud->public_id]]));

        $this->webhook($evento)->assertOk()->assertJson(['resultado' => 'procesado']);
        $this->webhook($evento)->assertOk()->assertJson(['resultado' => 'duplicado']);
        $this->webhook($evento)->assertOk()->assertJson(['resultado' => 'duplicado']);

        $this->assertSame(1, Reunion::query()->count());
        $this->assertSame(1, DB::table('evento_integracion')->count());
    }

    public function test_cancelacion_y_cancelacion_recibida_antes_que_la_reserva(): void
    {
        $solicitud = $this->crearSolicitud();
        $invitado = $this->invitado('A', ['tracking' => ['utm_content' => $solicitud->public_id]]);
        $cancelado = array_replace_recursive($invitado, [
            'status' => 'canceled',
            'cancellation' => ['canceled_by' => 'Cliente Ficticio', 'reason' => 'Cambio de agenda', 'canceler_type' => 'invitee', 'created_at' => '2026-11-20T10:00:00.000000Z'],
        ]);

        // Fuera de orden: la cancelación llega primero (el payload trae el evento completo)
        $this->webhook($this->evento('invitee.canceled', $cancelado, '2026-11-20T10:00:00.000000Z'))->assertOk();
        $this->webhook($this->evento('invitee.created', $invitado, '2026-11-19T12:00:00.000000Z'))->assertOk();

        $reunion = Reunion::query()->sole();
        $this->assertSame(Reunion::ESTADO_CANCELADA, $reunion->estado, 'una creación tardía no revierte la cancelación');
        $this->assertSame('Cambio de agenda', $reunion->motivo_cancelacion);
        $this->assertSame('invitee', $reunion->cancelada_por_tipo);
        $this->assertSame(SolicitudReunion::ESTADO_CANCELADA, $solicitud->fresh()->estado);
    }

    public function test_reprogramacion_en_orden_enlaza_la_reserva_anterior_y_la_nueva(): void
    {
        $solicitud = $this->crearSolicitud();
        $a = $this->invitado('A', ['tracking' => ['utm_content' => $solicitud->public_id]]);
        $uriA = $a['uri'];
        $b = $this->invitado('B', ['old_invitee' => $uriA, 'scheduled_event' => ['start_time' => '2026-11-27T14:00:00.000000Z', 'end_time' => '2026-11-27T14:45:00.000000Z']]);

        $this->webhook($this->evento('invitee.created', $a))->assertOk();
        $this->webhook($this->evento('invitee.canceled', array_replace_recursive($a, ['status' => 'canceled', 'rescheduled' => true, 'new_invitee' => $b['uri']]), '2026-11-21T09:00:00.000000Z'))->assertOk();
        $this->webhook($this->evento('invitee.created', $b, '2026-11-21T09:00:01.000000Z'))->assertOk();

        $this->assertReprogramacion($solicitud, $uriA, $b['uri']);
    }

    public function test_reprogramacion_fuera_de_orden_llega_al_mismo_resultado(): void
    {
        $solicitud = $this->crearSolicitud();
        $a = $this->invitado('A', ['tracking' => ['utm_content' => $solicitud->public_id]]);
        $uriA = $a['uri'];
        $b = $this->invitado('B', ['old_invitee' => $uriA, 'scheduled_event' => ['start_time' => '2026-11-27T14:00:00.000000Z', 'end_time' => '2026-11-27T14:45:00.000000Z']]);

        // La nueva reserva llega antes que la cancelación por reprogramación de la anterior
        $this->webhook($this->evento('invitee.created', $a))->assertOk();
        $this->webhook($this->evento('invitee.created', $b, '2026-11-21T09:00:01.000000Z'))->assertOk();
        $this->webhook($this->evento('invitee.canceled', array_replace_recursive($a, ['status' => 'canceled', 'rescheduled' => true, 'new_invitee' => $b['uri']]), '2026-11-21T09:00:00.000000Z'))->assertOk();

        $this->assertReprogramacion($solicitud, $uriA, $b['uri']);
    }

    private function assertReprogramacion(SolicitudReunion $solicitud, string $uriA, string $uriB): void
    {
        $anterior = Reunion::query()->where('id_externo_invitado', $uriA)->sole();
        $nueva = Reunion::query()->where('id_externo_invitado', $uriB)->sole();

        $this->assertSame(Reunion::ESTADO_REPROGRAMADA, $anterior->estado);
        $this->assertSame($uriB, $anterior->reprogramada_a_invitado);
        $this->assertSame(Reunion::ESTADO_CONFIRMADA, $nueva->estado);
        $this->assertSame($anterior->id, $nueva->reprogramada_desde_id);
        // La nueva no trae utm_content: hereda la solicitud de la reprogramada
        $this->assertSame($solicitud->id, $nueva->solicitud_reunion_id);
        $this->assertSame('reprogramacion', $nueva->correlacion);
        $this->assertSame('2026-11-27 11:00', $nueva->enZona('inicio')->format('Y-m-d H:i'));
        $this->assertSame(SolicitudReunion::ESTADO_REPROGRAMADA, $solicitud->fresh()->estado);
        $this->assertSame(2, Reunion::query()->count());
    }

    public function test_conciliacion_por_correo_unica_o_ambigua_para_revision(): void
    {
        // Sin utm_content (p. ej. reservó desde el enlace alternativo) y una sola solicitud del correo
        $unica = $this->crearSolicitud('unica@ficticia.test');
        $this->webhook($this->evento('invitee.created', $this->invitado('U', ['email' => 'Unica@Ficticia.test'])))->assertOk();
        $reunion = Reunion::query()->where('invitado_email', 'unica@ficticia.test')->sole();
        $this->assertSame($unica->id, $reunion->solicitud_reunion_id);
        $this->assertSame('conciliacion_email', $reunion->correlacion);

        // Dos solicitudes compatibles: queda sin vincular para revisión
        $s1 = $this->crearSolicitud('doble@ficticia.test');
        $this->crearSolicitud('doble@ficticia.test');
        $this->webhook($this->evento('invitee.created', $this->invitado('D', ['email' => 'doble@ficticia.test'])))->assertOk();
        $ambigua = Reunion::query()->where('invitado_email', 'doble@ficticia.test')->sole();
        $this->assertNull($ambigua->solicitud_reunion_id);
        $this->assertSame('ambigua', $ambigua->correlacion);

        // El panel la muestra para revisión y permite vincularla manualmente
        $admin = $this->admin();
        $this->actingAs($admin)->get('/reuniones')->assertOk()->assertSee('Reservas por revisar (1)');
        $this->actingAs($admin)->post(route('reuniones.reserva.vincular', $s1), ['reunion_id' => $ambigua->id])->assertRedirect(route('reuniones.show', $s1));
        $this->assertSame('manual', $ambigua->fresh()->correlacion);
        $this->assertSame(SolicitudReunion::ESTADO_CONFIRMADA, $s1->fresh()->estado);
    }

    public function test_error_al_procesar_responde_500_para_que_calendly_reintente(): void
    {
        Schema::drop('reunion');

        $this->webhook($this->evento('invitee.created', $this->invitado('A')))->assertStatus(500);

        $registro = DB::table('evento_integracion')->where('proveedor', 'calendly')->sole();
        $this->assertSame('error', $registro->estado);
        $this->assertSame(1, (int) $registro->intentos);
    }

    public function test_estado_de_la_solicitud_solo_para_la_sesion_del_visitante(): void
    {
        $this->post('/contacto', $this->formulario(['email' => 'cliente@ficticia.test']))->assertRedirect();
        $solicitud = SolicitudReunion::query()->sole();

        $this->getJson(route('agendamiento.estado', $solicitud->public_id))->assertOk()
            ->assertJson(['estado' => 'solicitud_recibida', 'reunion' => null]);

        $this->webhook($this->evento('invitee.created', $this->invitado('A', ['tracking' => ['utm_content' => $solicitud->public_id]])))->assertOk();
        $this->getJson(route('agendamiento.estado', $solicitud->public_id))->assertOk()
            ->assertJson(['estado' => 'reunion_confirmada', 'etiqueta' => 'Reunión confirmada'])
            ->assertJsonPath('reunion.zona', 'America/Santiago');

        // La landing muestra la confirmación persistida
        $this->get('/')->assertSee('Reunión confirmada')->assertSee('(hora de Chile)');

        // Otra sesión no puede consultarla
        $this->flushSession();
        $this->getJson(route('agendamiento.estado', $solicitud->public_id))->assertNotFound();
    }

    // ---------------------------------------------------------------------
    // Panel administrativo
    // ---------------------------------------------------------------------

    public function test_reuniones_solo_para_administradores_activos(): void
    {
        $this->get('/reuniones')->assertRedirect('/login');
        $this->actingAs($this->cuenta())->get('/reuniones')->assertForbidden();
        $this->actingAs($this->cuenta(UsuarioRol::ROL_FACILITADOR))->get('/reuniones')->assertForbidden();

        $html = $this->actingAs($this->admin())->get('/reuniones')->assertOk()->getContent();
        $this->assertStringContainsString('href="' . route('reuniones.index') . '"', $html, 'ítem en la barra lateral');
        $this->assertStringContainsString('Aún no hay solicitudes de reunión', $html);
    }

    public function test_listado_filtra_por_estado_y_fecha_y_muestra_las_columnas(): void
    {
        $confirmada = $this->crearSolicitud('confirmada@ficticia.test', ['nombre_completo' => 'Cliente Confirmado', 'empresa' => 'Empresa Uno']);
        $this->webhook($this->evento('invitee.created', $this->invitado('A', ['email' => 'confirmada@ficticia.test', 'tracking' => ['utm_content' => $confirmada->public_id]])))->assertOk();
        $this->crearSolicitud('recibida@ficticia.test', ['nombre_completo' => 'Cliente Pendiente', 'empresa' => 'Empresa Dos']);
        $admin = $this->admin();

        $html = $this->actingAs($admin)->get('/reuniones')->assertOk()->getContent();
        foreach (['Fecha y hora', 'Cliente', 'Empresa', 'Responsable', 'Estado'] as $columna) {
            $this->assertStringContainsString('>' . $columna . '</th>', $html);
        }
        $this->assertStringContainsString('25/11/2026 10:00', $html);   // hora de Chile
        $this->assertStringContainsString('Jorge Vargas', $html);

        $this->actingAs($admin)->get('/reuniones?estado=reunion_confirmada')->assertSee('Cliente Confirmado')->assertDontSee('Cliente Pendiente');
        $this->actingAs($admin)->get('/reuniones?desde=2026-11-25&hasta=2026-11-25')->assertSee('Cliente Confirmado')->assertDontSee('Cliente Pendiente');
        $this->actingAs($admin)->get('/reuniones?desde=2026-11-19&hasta=2026-11-19')->assertSee('Cliente Pendiente')->assertDontSee('Cliente Confirmado');
        $this->actingAs($admin)->get('/reuniones?desde=2026-11-20&hasta=2026-11-19')->assertSessionHasErrors('hasta');
    }

    public function test_detalle_muestra_el_formulario_y_guarda_el_seguimiento_por_separado(): void
    {
        $solicitud = $this->crearSolicitud();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('reuniones.show', $solicitud))->assertOk()
            ->assertSee('Un desafío de prueba con más de veinte caracteres.')
            ->assertSee('11–50 colaboradores')
            ->assertSee('Todavía no hay una reserva confirmada por Calendly');

        $this->actingAs($admin)->patch(route('reuniones.seguimiento', $solicitud), [
            'notas_reunion' => 'Interés en diagnóstico de liderazgo.', 'resultado_comercial' => 'interesado',
            'proxima_accion' => 'Enviar propuesta', 'proxima_accion_fecha' => '2026-11-28',
        ])->assertRedirect(route('reuniones.show', $solicitud));

        $solicitud->refresh();
        $this->assertSame('Interés en diagnóstico de liderazgo.', $solicitud->notas_reunion);
        $this->assertSame('interesado', $solicitud->resultado_comercial);
        $this->assertSame('2026-11-28', $solicitud->proxima_accion_fecha->format('Y-m-d'));
        $this->assertSame($admin->id, $solicitud->seguimiento_actualizado_por);
        $this->assertSame('Un desafío de prueba con más de veinte caracteres.', $solicitud->desafio, 'no toca los datos del formulario');

        $this->actingAs($admin)->patch(route('reuniones.seguimiento', $solicitud), ['resultado_comercial' => 'otro'])->assertSessionHasErrors('resultado_comercial');
    }

    public function test_crear_persona_exige_nombres_y_apellidos_y_la_ficha_muestra_las_reuniones(): void
    {
        $solicitud = $this->crearSolicitud();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('reuniones.persona.crear', $solicitud), ['nombres' => 'Cliente'])->assertSessionHasErrors('apellidos');
        $this->assertSame(0, Persona::query()->count());

        $this->actingAs($admin)->post(route('reuniones.persona.crear', $solicitud), ['nombres' => 'Cliente', 'apellidos' => 'Ficticio'])
            ->assertRedirect(route('reuniones.show', $solicitud));
        $persona = Persona::query()->sole();
        $this->assertSame(['Cliente', 'Ficticio', 'cliente@ficticia.test', 'landing', 'lead'], [$persona->nombres, $persona->apellidos, $persona->email, $persona->origen_lead, $persona->estado]);
        $this->assertSame($persona->id, $solicitud->fresh()->persona_id);
        $this->assertSame('Cliente Ficticio', $solicitud->fresh()->nombre_completo, 'conserva el nombre completo del formulario');

        $this->actingAs($admin)->get(route('personas.show', $persona))->assertOk()
            ->assertSee('Reuniones vinculadas')->assertSee('Empresa Ficticia')->assertSee('Solicitud recibida');
    }

    public function test_cancelar_desde_el_panel_usa_la_api_oficial_y_refleja_su_respuesta(): void
    {
        $solicitud = $this->crearSolicitud();
        $this->webhook($this->evento('invitee.created', $this->invitado('A', ['tracking' => ['utm_content' => $solicitud->public_id]])))->assertOk();
        $reunion = Reunion::query()->sole();
        $admin = $this->admin();

        // Sin token: no se cancela y se indica qué falta
        $this->actingAs($admin)->post(route('reuniones.cancelar', $reunion), ['motivo' => 'Jorge no estará disponible'])
            ->assertSessionHasErrors('motivo');
        $this->assertSame(Reunion::ESTADO_CONFIRMADA, $reunion->fresh()->estado);

        config(['services.calendly.token' => 'token-de-prueba']);

        // Primera llamada: Calendly rechaza; segunda: Calendly confirma la cancelación
        Http::fake(['https://api.calendly.com/scheduled_events/EV-A/cancellation' => Http::sequence()
            ->push(['message' => 'You are not allowed to cancel this event'], 403)
            ->push(['resource' => [
                'canceled_by' => 'Jorge Vargas', 'reason' => 'Jorge no estará disponible', 'canceler_type' => 'host', 'created_at' => '2026-11-19T12:05:00.000000Z',
            ]], 201),
        ]);

        // Calendly rechaza: sigue confirmada y se informa el motivo del proveedor
        $this->actingAs($admin)->post(route('reuniones.cancelar', $reunion), ['motivo' => 'Jorge no estará disponible'])->assertSessionHasErrors('motivo');
        $this->assertStringContainsString('You are not allowed to cancel this event', session('errors')->first('motivo'));
        $this->assertSame(Reunion::ESTADO_CONFIRMADA, $reunion->fresh()->estado);

        // Calendly confirma: se registra la cancelación devuelta por el proveedor
        $this->actingAs($admin)->post(route('reuniones.cancelar', $reunion), ['motivo' => 'Jorge no estará disponible'])
            ->assertRedirect(route('reuniones.show', $solicitud))->assertSessionHas('success');

        Http::assertSent(fn ($r) => $r->url() === 'https://api.calendly.com/scheduled_events/EV-A/cancellation'
            && $r->hasHeader('Authorization', 'Bearer token-de-prueba') && $r['reason'] === 'Jorge no estará disponible');
        $reunion->refresh();
        $this->assertSame(Reunion::ESTADO_CANCELADA, $reunion->estado);
        $this->assertSame('host', $reunion->cancelada_por_tipo);
        $this->assertSame(SolicitudReunion::ESTADO_CANCELADA, $solicitud->fresh()->estado);

        // El webhook posterior de la misma cancelación no cambia nada
        $this->webhook($this->evento('invitee.canceled', array_replace_recursive($this->invitado('A'), [
            'status' => 'canceled', 'cancellation' => ['reason' => 'Jorge no estará disponible', 'canceler_type' => 'host', 'created_at' => '2026-11-19T12:05:00.000000Z'],
        ]), '2026-11-19T12:05:00.000000Z'))->assertOk();
        $this->assertSame(1, Reunion::query()->count());
        $this->assertSame(Reunion::ESTADO_CANCELADA, $reunion->fresh()->estado);
    }
}
