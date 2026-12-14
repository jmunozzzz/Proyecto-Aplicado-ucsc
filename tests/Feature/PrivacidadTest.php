<?php

namespace Tests\Feature;

use App\Models\EcCorreoExcluido;
use App\Models\EcResultadoLiderazgo;
use App\Models\EcResultadoQuiz;
use App\Models\EcSincronizacion;
use App\Models\OperacionSysteme;
use App\Models\Persona;
use App\Models\SolicitudDatos;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\EvaluacionesEc\SincronizacionEc;
use App\Services\Privacidad\TextosLegales;
use App\Services\Systeme\OperacionesSysteme;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Fase 2 — Ley 21.719: bandeja de solicitudes de derechos, plazo legal y prórroga, verificación
 * de identidad, exportación (acceso/portabilidad), rectificación, bloqueo, anonimización con
 * doble confirmación y auditoría. SQLite en memoria, datos ficticios, Systeme.io simulado.
 */
class PrivacidadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.systeme.api_key' => 'clave-ficticia']);
        Carbon::setTestNow('2026-11-26 15:00:00');
        $this->crearEsquema();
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
            foreach (['tipo_documento', 'numero_documento', 'pais_documento', 'telefono', 'pais', 'region', 'ciudad', 'genero', 'nivel_educacional', 'linkedin'] as $c) { $t->string($c)->nullable(); }
            $t->string('email'); $t->date('fecha_nacimiento')->nullable(); $t->string('origen_lead')->default('manual'); $t->string('estado')->default('lead');
            $t->string('id_systeme_contacto')->nullable()->unique(); $t->dateTime('creado_en')->nullable();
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
            $t->bigInteger('id', true); $t->string('rut'); $t->string('razon_social'); $t->string('id_systeme_subcuenta')->nullable();
        });
        Schema::create('consentimiento', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->string('finalidad'); $t->string('version_texto'); $t->text('texto_aceptado');
            $t->dateTime('otorgado_en', 6); $t->dateTime('revocado_en', 6)->nullable(); $t->string('medio'); $t->string('evidencia_referencia');
        });
        Schema::create('solicitud_datos', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->string('tipo'); $t->dateTime('fecha', 6)->useCurrent();
            $t->text('detalle'); $t->string('estado')->default('pendiente'); $t->text('respuesta')->nullable();
            $t->dateTime('respondida_en', 6)->nullable(); $t->bigInteger('responsable_id')->nullable();
        });
        Schema::create('auditoria_acceso', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('usuario_id'); $t->bigInteger('empresa_id')->nullable(); $t->string('accion');
            $t->string('recurso'); $t->string('registro_id')->nullable(); $t->dateTime('ocurrido_en', 6)->useCurrent();
        });
        Schema::create('programa', fn (Blueprint $t) => [$t->bigInteger('id', true), $t->string('nombre')]);
        Schema::create('cohorte', fn (Blueprint $t) => [$t->bigInteger('id', true), $t->bigInteger('programa_id'), $t->string('nombre')]);
        Schema::create('inscripcion', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->bigInteger('cohorte_id'); $t->dateTime('fecha', 6)->useCurrent();
            $t->string('via')->default('pago_individual'); $t->string('financiamiento')->default('particular'); $t->string('estado')->default('activo');
            $t->decimal('avance_pct', 5, 2)->nullable(); $t->decimal('nota_final', 3, 2)->nullable(); $t->date('fecha_termino')->nullable(); $t->dateTime('ultimo_ingreso', 6)->nullable();
        });
        Schema::create('solicitud_reunion', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('nombre_completo'); $t->string('email'); $t->string('empresa'); $t->string('cargo');
            $t->string('tamano_organizacion')->default('1-49'); $t->text('desafio'); $t->string('estado')->default('reunion_confirmada');
            $t->bigInteger('persona_id')->nullable(); $t->text('notas_reunion')->nullable(); $t->string('proxima_accion')->nullable(); $t->dateTime('solicitado_en')->useCurrent();
        });
        Schema::create('reunion', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('solicitud_reunion_id'); $t->string('estado')->default('confirmada');
            $t->string('invitado_nombre')->nullable(); $t->string('invitado_email')->nullable(); $t->string('invitado_zona_horaria')->nullable();
            $t->string('enlace_videollamada')->nullable(); $t->string('enlace_cancelar')->nullable(); $t->string('enlace_reprogramar')->nullable();
            $t->dateTime('inicio'); $t->dateTime('fin'); $t->dateTime('cancelada_en')->nullable();
        });
        Schema::create('inscripcion_systeme', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('id_systeme_contacto'); $t->string('email_contacto'); $t->string('curso_nombre_systeme')->nullable();
            $t->dateTime('fecha_matricula')->nullable(); $t->boolean('systeme_activo')->default(true); $t->bigInteger('persona_id')->nullable();
        });

        // Migraciones reales de las fases 0 a 2
        (require database_path('migrations/2026_11_25_000100_create_operacion_systeme_table.php'))->up();
        (require database_path('migrations/2026_11_26_000100_ampliar_solicitud_datos_table.php'))->up();
        (require database_path('migrations/2026_11_26_000200_add_privacidad_to_persona_table.php'))->up();
        (require database_path('migrations/2026_11_26_000300_add_base_legal_to_consentimiento_table.php'))->up();
        // Tablas referenciadas por las cargas de nómina (mínimas: no intervienen en estas pruebas)
        foreach (['cupo_contrato', 'licencia'] as $tabla) {
            Schema::create($tabla, fn (Blueprint $t) => $t->bigInteger('id', true));
        }
        Schema::create('historial_laboral', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->bigInteger('empresa_id'); $t->string('cargo'); $t->string('area');
            $t->string('nivel_jerarquico'); $t->date('fecha_inicio'); $t->date('fecha_fin')->nullable();
        });
        (require database_path('migrations/2026_11_28_000100_create_carga_nomina_table.php'))->up();
        (require database_path('migrations/2026_11_28_000200_create_carga_nomina_fila_table.php'))->up();

        // Evaluaciones: cuestionarios de App NM y copia de Evolución Consciente
        Schema::create('modulo', fn (Blueprint $t) => [$t->bigInteger('id', true), $t->bigInteger('programa_id'), $t->string('titulo'), $t->integer('orden')]);
        (require database_path('migrations/2026_12_01_000200_create_cuestionario_tables.php'))->up();
        (require database_path('migrations/2026_12_01_000300_create_cuestionario_intento_tables.php'))->up();
        (require database_path('migrations/2026_12_01_000400_add_recordatorio_to_cuestionario_intento.php'))->up();
        (require database_path('migrations/2026_12_10_000100_create_ec_resultados_tables.php'))->up();
        (require database_path('migrations/2026_12_10_000200_create_ec_correo_excluido_table.php'))->up();
        (require database_path('migrations/2026_12_11_000100_create_ec_empresa_planilla_table.php'))->up();
    }

    /** Cuestionario de un módulo con una pregunta; devuelve [cuestionario_id, pregunta_id, alternativa_id]. */
    private function cuestionario(): array
    {
        $programa = DB::table('programa')->insertGetId(['nombre' => 'Liderazgo Ficticio']);
        $modulo = DB::table('modulo')->insertGetId(['programa_id' => $programa, 'titulo' => 'Módulo 1', 'orden' => 1]);
        $cuestionario = DB::table('cuestionario')->insertGetId(['modulo_id' => $modulo, 'titulo' => 'Evaluación módulo 1', 'estado' => 'publicado']);
        $pregunta = DB::table('cuestionario_pregunta')->insertGetId(['cuestionario_id' => $cuestionario, 'orden' => 1, 'tipo' => 'unica', 'enunciado' => '¿?']);
        $alternativa = DB::table('cuestionario_alternativa')->insertGetId(['pregunta_id' => $pregunta, 'orden' => 1, 'texto' => 'Sí', 'es_correcta' => true]);

        return [$cuestionario, $pregunta, $alternativa];
    }

    private function resultadoEc(string $modelo, string $id, string $correo, ?int $personaId): void
    {
        $modelo::create(['id_externo' => $id, 'correo' => $correo, 'persona_id' => $personaId, 'empresa_texto' => 'Ficticia', 'modulo' => 'El Gobernador',
            'puntaje' => 80, 'validacion' => 'aprobado', 'dimensiones' => $modelo === EcResultadoLiderazgo::class ? ['D01' => 75.0] : [], 'sincronizado_en' => now()]);
    }

    // ── Ayudantes ──

    private function cuentaConRol(?string $rol): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $usuario = Usuario::create(['proveedor_auth' => Usuario::PROVEEDOR_LOCAL, 'sujeto_auth' => (string) $user->id, 'activo' => true]);
        if ($rol !== null) {
            UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => $rol]);
        }

        return $user;
    }

    private function admin(): User
    {
        return $this->cuentaConRol(UsuarioRol::ROL_ADMINISTRADOR);
    }

    private function usuarioDe(User $user): int
    {
        return (int) Usuario::query()->where('sujeto_auth', (string) $user->id)->value('id');
    }

    private function titular(array $datos = []): Persona
    {
        return Persona::query()->create($datos + [
            'nombres' => 'Camila', 'apellidos' => 'Ficticia Soto', 'email' => 'camila@ejemplo.test', 'telefono' => '+56 9 5555 5555',
            'tipo_documento' => 'rut', 'numero_documento' => '11111111-1', 'pais_documento' => 'CL', 'pais' => 'CL', 'ciudad' => 'Talca',
            'origen_lead' => 'systeme.io', 'estado' => 'alumno_activo', 'id_systeme_contacto' => '900777',
        ]);
    }

    private function solicitud(Persona $persona, string $tipo, array $datos = []): SolicitudDatos
    {
        $fecha = now()->subDays(2);

        return SolicitudDatos::query()->create($datos + [
            'persona_id' => $persona->id, 'tipo' => $tipo, 'canal' => 'correo', 'fecha' => $fecha,
            'vence_en' => SolicitudDatos::calcularVencimiento($fecha), 'detalle' => 'Solicitud ficticia de prueba.', 'estado' => 'pendiente',
        ]);
    }

    private function verificar(User $admin, SolicitudDatos $s): void
    {
        $this->actingAs($admin)->patch(route('privacidad.solicitudes.identidad', $s), ['identidad_metodo' => 'Correo registrado: respuesta desde la misma dirección'])
            ->assertSessionHasNoErrors();
    }

    private function auditoria(string $recurso): ?object
    {
        return DB::table('auditoria_acceso')->where('recurso', $recurso)->first();
    }

    // ── Acceso y textos ──

    public function test_solo_administradores_activos_acceden_y_ven_el_menu(): void
    {
        $this->get(route('privacidad.solicitudes.index'))->assertRedirect(route('login'));
        $this->actingAs($this->cuentaConRol(UsuarioRol::ROL_FACILITADOR))->get(route('privacidad.solicitudes.index'))->assertForbidden();

        $this->actingAs($this->admin())->get(route('privacidad.solicitudes.index'))
            ->assertOk()
            ->assertSee('No hay solicitudes abiertas')
            ->assertSee('id="aviso-borrador"', false)
            ->assertSee(route('privacidad.solicitudes.index'), false);
    }

    public function test_textos_legales_reemplazan_marcadores_y_se_marcan_como_borrador(): void
    {
        $textos = app(TextosLegales::class);
        $empresaId = DB::table('empresa')->insertGetId(['rut' => '76086428-5', 'razon_social' => 'Comercial Ficticia SpA']);

        $individual = $textos->vigente(TextosLegales::CONSENTIMIENTO_INDIVIDUAL);
        $this->assertTrue($individual['es_borrador']);
        $this->assertSame('consentimiento', $individual['base_legal']);
        $this->assertStringContainsString('dentro de 30 días', $individual['texto']);
        $this->assertStringNotContainsString('{', $individual['texto']);

        $encargo = $textos->vigente(TextosLegales::ENCARGO_EMPRESA, \App\Models\Empresa::find($empresaId));
        $this->assertSame('encargo_empresa', $encargo['base_legal']);
        $this->assertStringContainsString('Comercial Ficticia SpA (RUT 76.086.428-5)', $encargo['texto']);
        $this->assertTrue($textos->hayBorradores());
    }

    // ── Registro, plazo, filtros ──

    public function test_registra_la_solicitud_con_plazo_legal_y_la_audita(): void
    {
        $persona = $this->titular();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('privacidad.solicitudes.create', ['q' => 'camila soto']))->assertOk()->assertSee('camila@ejemplo.test');

        $base = ['persona_id' => $persona->id, 'tipo' => 'portabilidad', 'canal' => 'formulario_web', 'detalle' => 'Quiero mis datos en un archivo.'];
        $this->actingAs($admin)->post(route('privacidad.solicitudes.store'), $base + ['fecha' => '2026-12-01T10:00'])->assertSessionHasErrors('fecha');
        $this->actingAs($admin)->post(route('privacidad.solicitudes.store'), ['tipo' => 'olvido'] + $base + ['fecha' => '2026-11-20T09:30'])->assertSessionHasErrors('tipo');

        $this->actingAs($admin)->post(route('privacidad.solicitudes.store'), $base + ['fecha' => '2026-11-20T09:30'])->assertSessionHasNoErrors();
        $s = SolicitudDatos::query()->sole();
        // 09:30 en Chile (UTC−3) = 12:30 UTC; vence 30 días corridos después
        $this->assertSame('2026-11-20 12:30', $s->fecha->format('Y-m-d H:i'));
        $this->assertSame('2026-12-20 12:30', $s->vence_en->format('Y-m-d H:i'));
        $this->assertSame('pendiente', $s->estado);
        $this->assertSame('creacion', $this->auditoria('solicitud_datos')->accion);

        // Una persona anonimizada no puede registrar nuevas solicitudes
        $anon = $this->titular(['email' => 'x@ejemplo.test', 'id_systeme_contacto' => null, 'anonimizada_en' => now()]);
        $this->actingAs($admin)->post(route('privacidad.solicitudes.store'), ['persona_id' => $anon->id, 'fecha' => '2026-11-20T09:30'] + $base)->assertSessionHasErrors('persona_id');
    }

    public function test_bandeja_filtra_por_plazo_y_ordena_por_vencimiento(): void
    {
        $p = $this->titular();
        $vencida = $this->solicitud($p, 'acceso', ['fecha' => now()->subDays(40), 'vence_en' => now()->subDays(10)]);
        $porVencer = $this->solicitud($p, 'rectificacion', ['fecha' => now()->subDays(27), 'vence_en' => now()->addDays(3)]);
        $alDia = $this->solicitud($p, 'oposicion');
        $cerrada = $this->solicitud($p, 'otra', ['estado' => 'respondida', 'respuesta' => 'Listo', 'respondida_en' => now()]);
        $admin = $this->admin();

        $html = $this->actingAs($admin)->get(route('privacidad.solicitudes.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-kpi="vencidas".*?>\s*1\s*</s', $html);
        $this->assertMatchesRegularExpression('/data-kpi="por_vencer".*?>\s*1\s*</s', $html);
        $this->assertMatchesRegularExpression('/data-solicitud="' . $vencida->id . '".*data-solicitud="' . $porVencer->id . '".*data-solicitud="' . $alDia->id . '"/s', $html);
        $this->assertStringNotContainsString('data-solicitud="' . $cerrada->id . '"', $html);
        $this->assertStringContainsString('Vencida hace 10 días', $html);

        $this->actingAs($admin)->get(route('privacidad.solicitudes.index', ['plazo' => 'por_vencer']))
            ->assertSee('data-solicitud="' . $porVencer->id . '"', false)->assertDontSee('data-solicitud="' . $vencida->id . '"', false);
        $this->actingAs($admin)->get(route('privacidad.solicitudes.index', ['estado' => 'todas']))->assertSee('data-solicitud="' . $cerrada->id . '"', false);
    }

    // ── Gestión: responsable, identidad, prórroga, respuesta ──

    public function test_asigna_responsable_verifica_identidad_y_prorroga_una_sola_vez(): void
    {
        $s = $this->solicitud($this->titular(), 'acceso');
        $admin = $this->admin();
        $facilitador = $this->cuentaConRol(UsuarioRol::ROL_FACILITADOR);

        $this->actingAs($admin)->patch(route('privacidad.solicitudes.asignar', $s), ['responsable_id' => $this->usuarioDe($facilitador)])->assertSessionHasErrors('responsable_id');
        $this->actingAs($admin)->patch(route('privacidad.solicitudes.asignar', $s), ['responsable_id' => $this->usuarioDe($admin)])->assertSessionHasNoErrors();
        $this->assertSame('en_proceso', $s->fresh()->estado);

        $this->actingAs($admin)->patch(route('privacidad.solicitudes.identidad', $s), ['identidad_metodo' => ''])->assertSessionHasErrors('identidad_metodo');
        $this->verificar($admin, $s);
        $s->refresh();
        $this->assertTrue($s->identidadVerificada());
        $this->assertSame($this->usuarioDe($admin), (int) $s->identidad_verificada_por);

        $venceOriginal = $s->vence_en->copy();
        $this->actingAs($admin)->patch(route('privacidad.solicitudes.prorroga', $s), ['motivo_prorroga' => 'corto'])->assertSessionHasErrors('motivo_prorroga');
        $this->actingAs($admin)->patch(route('privacidad.solicitudes.prorroga', $s), ['motivo_prorroga' => 'Hay que reunir datos de varias cohortes.'])->assertSessionHasNoErrors();
        $this->assertTrue($s->fresh()->vence_en->equalTo($venceOriginal->addDays(30)));
        $this->actingAs($admin)->patch(route('privacidad.solicitudes.prorroga', $s), ['motivo_prorroga' => 'Segunda prórroga que no corresponde.'])
            ->assertSessionHasErrors(['motivo_prorroga' => 'El plazo ya se prorrogó una vez: la ley permite una sola prórroga.']);

        // Vencida: ya no se puede prorrogar
        $vencida = $this->solicitud($this->titular(['email' => 'otra@ejemplo.test', 'id_systeme_contacto' => null]), 'acceso', ['vence_en' => now()->subDay()]);
        $this->actingAs($admin)->patch(route('privacidad.solicitudes.prorroga', $vencida), ['motivo_prorroga' => 'Motivo largo y suficiente.'])->assertSessionHasErrors('motivo_prorroga');

        foreach (['solicitud_datos.responsable', 'solicitud_datos.identidad', 'solicitud_datos.prorroga'] as $recurso) {
            $this->assertSame('modificacion', $this->auditoria($recurso)?->accion, $recurso);
        }
    }

    public function test_respuesta_exige_identidad_y_cierra_la_solicitud(): void
    {
        $s = $this->solicitud($this->titular(), 'acceso');
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('privacidad.solicitudes.responder', $s), ['resultado' => 'respondida', 'respuesta' => 'Le enviamos sus datos.'])
            ->assertSessionHasErrors('respuesta');
        // Rechazar no exige identidad (p. ej. no se pudo verificar)
        $this->actingAs($admin)->patch(route('privacidad.solicitudes.responder', $s), ['resultado' => 'rechazada', 'respuesta' => 'No fue posible verificar su identidad.'])
            ->assertSessionHasNoErrors();
        $s->refresh();
        $this->assertSame('rechazada', $s->estado);
        $this->assertNotNull($s->respondida_en);

        $this->actingAs($admin)->patch(route('privacidad.solicitudes.asignar', $s), ['responsable_id' => $this->usuarioDe($admin)])->assertStatus(409);
        $this->actingAs($admin)->get(route('privacidad.solicitudes.show', $s))->assertOk()->assertSee('No admite más acciones');
        $this->assertSame('consulta', $this->auditoria('solicitud_datos')->accion);
    }

    // ── Exportación (acceso / portabilidad) ──

    public function test_exporta_el_paquete_de_datos_en_json_con_identidad_verificada(): void
    {
        $persona = $this->titular();
        $programa = DB::table('programa')->insertGetId(['nombre' => 'Liderazgo Ficticio']);
        $cohorte = DB::table('cohorte')->insertGetId(['programa_id' => $programa, 'nombre' => 'Cohorte 1']);
        DB::table('inscripcion')->insert(['persona_id' => $persona->id, 'cohorte_id' => $cohorte, 'avance_pct' => 50]);
        DB::table('consentimiento')->insert(['persona_id' => $persona->id, 'finalidad' => 'formacion', 'base_legal' => 'consentimiento', 'version_texto' => 'v1',
            'texto_aceptado' => 'Texto aceptado', 'otorgado_en' => now()->subMonth(), 'medio' => 'web', 'evidencia_referencia' => 'form:1']);
        $s = $this->solicitud($persona, 'portabilidad');
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('privacidad.solicitudes.exportar', $s))->assertRedirect(route('privacidad.solicitudes.show', $s))->assertSessionHasErrors('accion');

        $this->verificar($admin, $s);
        $r = $this->actingAs($admin)->get(route('privacidad.solicitudes.exportar', $s))->assertOk();
        $this->assertStringContainsString('attachment; filename="datos-personales-' . $persona->id . '-2026-11-26.json"', $r->headers->get('Content-Disposition'));

        $json = json_decode($r->getContent(), true);
        $this->assertSame('neuromanagement.datos-personales/v1', $json['formato']);
        $this->assertSame('camila@ejemplo.test', $json['titular']['email']);
        $this->assertSame('11111111-1', $json['titular']['documento']['numero']);
        $this->assertSame('Liderazgo Ficticio', $json['inscripciones'][0]['programa']);
        $this->assertSame('consentimiento', $json['bases_legales'][0]['base_legal']);
        $this->assertSame('Systeme.io', $json['comunicacion_a_terceros'][0]['destinatario']);
        $this->assertSame('exportacion', $this->auditoria('persona.paquete_datos')->accion);

        // Una solicitud de rectificación no permite exportar
        $otra = $this->solicitud($persona, 'rectificacion', ['identidad_verificada_en' => now(), 'identidad_verificada_por' => $this->usuarioDe($admin), 'identidad_metodo' => 'Cédula']);
        $this->actingAs($admin)->get(route('privacidad.solicitudes.exportar', $otra))->assertSessionHasErrors('accion');
    }

    // ── Rectificación ──

    public function test_rectifica_datos_y_encola_la_actualizacion_en_systeme(): void
    {
        Http::fake(['api.systeme.io/api/contacts/900777' => Http::response(['id' => 900777])]);
        $persona = $this->titular();
        $this->titular(['email' => 'ocupado@ejemplo.test', 'id_systeme_contacto' => null, 'numero_documento' => '22222222-2']);
        $s = $this->solicitud($persona, 'rectificacion');
        $admin = $this->admin();
        $this->verificar($admin, $s);

        $datos = ['nombres' => 'Camila Andrea', 'apellidos' => 'Ficticia Soto', 'email' => 'Camila.Nueva@Ejemplo.test', 'telefono' => '+56 9 5555 5555',
                  'tipo_documento' => 'rut', 'numero_documento' => '11.111.111-1', 'pais_documento' => 'cl', 'pais' => 'CL', 'region' => '', 'ciudad' => 'Talca',
                  'fecha_nacimiento' => '', 'nivel_educacional' => '', 'linkedin' => ''];

        $this->actingAs($admin)->get(route('privacidad.solicitudes.rectificar.form', $s))->assertOk()->assertSee('value="Camila"', false);
        $this->actingAs($admin)->patch(route('privacidad.solicitudes.rectificar', $s), ['numero_documento' => '11111111-2'] + $datos)->assertSessionHasErrors('numero_documento');
        $this->actingAs($admin)->patch(route('privacidad.solicitudes.rectificar', $s), ['email' => 'ocupado@ejemplo.test'] + $datos)->assertSessionHasErrors('email');

        $this->actingAs($admin)->patch(route('privacidad.solicitudes.rectificar', $s), $datos)->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'nombres, email') && str_contains($m, 'Systeme.io'));

        $persona->refresh();
        $this->assertSame('Camila Andrea', $persona->nombres);
        $this->assertSame('camila.nueva@ejemplo.test', $persona->email);
        $this->assertSame('11111111-1', $persona->numero_documento);

        $op = OperacionSysteme::query()->sole();
        $this->assertSame('actualizar_contacto', $op->tipo);
        $this->assertSame('completada', $op->estado);
        Http::assertSent(fn (PeticionHttp $r) => $r->method() === 'PATCH'
            && $r->hasHeader('Content-Type', 'application/merge-patch+json')
            && $r['email'] === 'camila.nueva@ejemplo.test'
            && $r['fields'] === [['slug' => 'first_name', 'value' => 'Camila Andrea']]);
        $this->assertSame('modificacion', $this->auditoria('persona.rectificacion')->accion);
    }

    // ── Bloqueo ──

    public function test_bloqueo_retiene_las_operaciones_hacia_systeme_hasta_desbloquear(): void
    {
        Http::fake(['api.systeme.io/*' => Http::response(null, 204)]);
        $persona = $this->titular();
        $s = $this->solicitud($persona, 'bloqueo');
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('privacidad.solicitudes.bloquear', $s))->assertSessionHasNoErrors();
        $this->assertTrue($persona->fresh()->estaBloqueada());

        $op = app(OperacionesSysteme::class)->encolar('asignar_etiqueta', ['tag_id' => '55'], 'bloqueo-prueba', ['persona_id' => $persona->id])->refresh();
        $this->assertSame('pendiente', $op->estado);
        $this->assertSame(0, $op->intentos, 'retenida sin consumir intentos');
        $this->assertStringContainsString('bloqueado', $op->ultimo_error);
        Http::assertNothingSent();

        $this->actingAs($admin)->get(route('privacidad.solicitudes.show', $s))->assertSee('id="aviso-bloqueada"', false)->assertSee('Levantar bloqueo');

        $this->actingAs($admin)->delete(route('privacidad.solicitudes.desbloquear', $s))
            ->assertSessionHas('status', 'Bloqueo levantado. Se liberaron 1 operaciones pendientes hacia Systeme.io.');
        $this->assertFalse($persona->fresh()->estaBloqueada());
        $this->assertSame('completada', $op->fresh()->estado);
        Http::assertSent(fn (PeticionHttp $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/contacts/900777/tags'));

        $this->assertNotNull($this->auditoria('persona.bloqueo'));
        $this->assertNotNull($this->auditoria('persona.desbloqueo'));
    }

    // ── Anonimización ──

    public function test_anonimiza_con_doble_confirmacion_conserva_metricas_y_elimina_el_contacto_en_systeme(): void
    {
        Http::fake(['api.systeme.io/api/contacts/900777' => Http::response(null, 204)]);
        $persona = $this->titular();
        $programa = DB::table('programa')->insertGetId(['nombre' => 'Liderazgo Ficticio']);
        $cohorte = DB::table('cohorte')->insertGetId(['programa_id' => $programa, 'nombre' => 'Cohorte 1']);
        DB::table('inscripcion')->insert(['persona_id' => $persona->id, 'cohorte_id' => $cohorte, 'avance_pct' => 75, 'nota_final' => 6.5]);
        DB::table('consentimiento')->insert(['persona_id' => $persona->id, 'finalidad' => 'formacion', 'base_legal' => 'consentimiento', 'version_texto' => 'v1',
            'texto_aceptado' => 'Texto', 'otorgado_en' => now()->subMonth(), 'medio' => 'web', 'evidencia_referencia' => 'form:1']);
        $reunion = DB::table('solicitud_reunion')->insertGetId(['nombre_completo' => 'Camila Ficticia', 'email' => 'camila@ejemplo.test', 'empresa' => 'Empresa X',
            'cargo' => 'Jefa', 'desafio' => 'Quiero mejorar mi equipo', 'persona_id' => $persona->id, 'notas_reunion' => 'Llamar el lunes']);
        DB::table('reunion')->insert(['solicitud_reunion_id' => $reunion, 'invitado_nombre' => 'Camila Ficticia', 'invitado_email' => 'camila@ejemplo.test',
            'enlace_cancelar' => 'https://calendly.test/cancel/abc', 'inicio' => now()->addDay(), 'fin' => now()->addDay()->addHour()]);
        DB::table('inscripcion_systeme')->insert(['id_systeme_contacto' => '900777', 'email_contacto' => 'camila@ejemplo.test', 'persona_id' => $persona->id]);
        // Operación pendiente que enviaría sus datos: debe cancelarse
        $pendiente = OperacionSysteme::query()->create(['tipo' => 'asignar_etiqueta', 'estado' => 'pendiente', 'clave_idempotencia' => 'asignar_etiqueta:x',
            'payload' => ['tag_id' => '1'], 'persona_id' => $persona->id, 'disponible_en' => now()->addHour()]);

        $s = $this->solicitud($persona, 'eliminacion');
        $admin = $this->admin();

        // Sin identidad verificada
        $this->actingAs($admin)->post(route('privacidad.solicitudes.anonimizar', $s), ['confirmo_irreversible' => '1', 'confirmacion' => 'ANONIMIZAR'])->assertSessionHasErrors('accion');
        $this->verificar($admin, $s);
        // Doble confirmación incompleta
        $this->actingAs($admin)->post(route('privacidad.solicitudes.anonimizar', $s), ['confirmacion' => 'ANONIMIZAR'])->assertSessionHasErrorsIn('anonimizar', 'confirmo_irreversible');
        $this->actingAs($admin)->post(route('privacidad.solicitudes.anonimizar', $s), ['confirmo_irreversible' => '1', 'confirmacion' => 'anonimizar'])->assertSessionHasErrorsIn('anonimizar', 'confirmacion');
        $this->assertFalse($persona->fresh()->estaAnonimizada());

        // Acoger la supresión sin anonimizar no se permite
        $this->actingAs($admin)->patch(route('privacidad.solicitudes.responder', $s), ['resultado' => 'respondida', 'respuesta' => 'Sus datos fueron eliminados.'])->assertSessionHasErrors('respuesta');

        $this->actingAs($admin)->post(route('privacidad.solicitudes.anonimizar', $s), ['confirmo_irreversible' => '1', 'confirmacion' => 'ANONIMIZAR'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn ($m) => str_contains($m, 'eliminación del contacto en Systeme.io'));

        $persona->refresh();
        $this->assertTrue($persona->estaAnonimizada());
        $this->assertSame('Anonimizado', $persona->nombres);
        $this->assertSame('anonimizado+' . $persona->id . '@anonimizado.invalid', $persona->email);
        $this->assertNull($persona->telefono);
        $this->assertNull($persona->numero_documento);
        $this->assertNull($persona->ciudad);
        $this->assertNull($persona->id_systeme_contacto);
        $this->assertSame('inactivo', $persona->estado);

        // Métricas conservadas; copias y consentimientos tratados
        $this->assertEquals(['avance_pct' => 75, 'nota_final' => 6.5], array_map('floatval', (array) DB::table('inscripcion')->select('avance_pct', 'nota_final')->first()));
        $this->assertNotNull(DB::table('consentimiento')->value('revocado_en'));
        $copia = DB::table('solicitud_reunion')->find($reunion);
        $this->assertSame(['Anonimizado', $persona->email, null], [$copia->nombre_completo, $copia->email, $copia->notas_reunion]);
        $this->assertSame([null, null, null], array_values((array) DB::table('reunion')->select('invitado_nombre', 'invitado_email', 'enlace_cancelar')->first()));
        $this->assertSame($persona->email, DB::table('inscripcion_systeme')->value('email_contacto'));

        // Systeme.io: la pendiente se canceló y el contacto se eliminó por la cola
        $this->assertSame('cancelada', $pendiente->fresh()->estado);
        $baja = OperacionSysteme::query()->where('tipo', 'eliminar_contacto')->sole();
        $this->assertSame('completada', $baja->estado);
        $this->assertSame(['contact_id' => '900777'], $baja->payload);
        Http::assertSent(fn (PeticionHttp $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/api/contacts/900777'));

        $this->assertSame('eliminacion', $this->auditoria('persona.anonimizacion')->accion);

        // Ahora sí se puede acoger; no se puede anonimizar de nuevo
        $this->actingAs($admin)->post(route('privacidad.solicitudes.anonimizar', $s), ['confirmo_irreversible' => '1', 'confirmacion' => 'ANONIMIZAR'])->assertSessionHasErrors('accion');
        $this->actingAs($admin)->patch(route('privacidad.solicitudes.responder', $s), ['resultado' => 'respondida', 'respuesta' => 'Sus datos fueron anonimizados.'])->assertSessionHasNoErrors();
        $this->assertSame('respondida', $s->fresh()->estado);
        $this->actingAs($admin)->get(route('privacidad.solicitudes.show', $s))->assertOk()->assertSee('id="aviso-anonimizada"', false);
    }

    public function test_no_anonimiza_a_quien_tiene_una_cuenta_de_acceso_activa(): void
    {
        $persona = $this->titular(['id_systeme_contacto' => null]);
        Usuario::create(['persona_id' => $persona->id, 'proveedor_auth' => 'local', 'sujeto_auth' => '999', 'activo' => true]);
        $s = $this->solicitud($persona, 'eliminacion');
        $admin = $this->admin();
        $this->verificar($admin, $s);

        $this->actingAs($admin)->post(route('privacidad.solicitudes.anonimizar', $s), ['confirmo_irreversible' => '1', 'confirmacion' => 'ANONIMIZAR'])
            ->assertSessionHasErrors(['accion' => 'La persona tiene una cuenta de acceso activa al panel. Desactívala antes de anonimizar.']);
        $this->assertFalse($persona->fresh()->estaAnonimizada());
        $this->assertNull($this->auditoria('persona.anonimizacion'));
    }

    public function test_la_anonimizacion_limpia_tambien_las_filas_de_nomina(): void
    {
        $persona = $this->titular(['id_systeme_contacto' => null]);
        $empresa = DB::table('empresa')->insertGetId(['rut' => '76086428-5', 'razon_social' => 'Comercial Ficticia SpA']);
        $carga = DB::table('carga_nomina')->insertGetId(['empresa_id' => $empresa, 'archivo_ruta' => 'nominas/x.csv', 'nombre_original' => 'n.csv',
            'archivo_hash' => str_repeat('a', 64), 'tamano_bytes' => 10, 'separador' => ';', 'declaracion_version' => 'v1', 'declaracion_texto' => 'Texto',
            'declaracion_aceptada_en' => now(), 'estado' => 'completada', 'confirmada_en' => now()]);
        DB::table('carga_nomina_fila')->insert(['carga_nomina_id' => $carga, 'numero_fila' => 2, 'datos_crudos' => json_encode(['email' => 'camila@ejemplo.test']),
            'rut' => '11111111-1', 'nombres' => 'Camila', 'apellidos' => 'Ficticia Soto', 'email' => 'camila@ejemplo.test', 'cargo' => 'Analista',
            'estado_validacion' => 'valida', 'estado_proceso' => 'procesada', 'persona_id' => $persona->id]);
        $s = $this->solicitud($persona, 'eliminacion');
        $admin = $this->admin();
        $this->verificar($admin, $s);

        $this->actingAs($admin)->post(route('privacidad.solicitudes.anonimizar', $s), ['confirmo_irreversible' => '1', 'confirmacion' => 'ANONIMIZAR'])->assertSessionHasNoErrors();

        $fila = DB::table('carga_nomina_fila')->first();
        $this->assertSame([null, null, null, null], [$fila->rut, $fila->nombres, $fila->apellidos, $fila->email]);
        $this->assertSame(['anonimizado' => true], json_decode($fila->datos_crudos, true));
        $this->assertSame('Analista', $fila->cargo, 'se conservan los datos no identificatorios');
    }

    public function test_la_anonimizacion_suprime_sus_evaluaciones_y_la_sincronizacion_no_las_vuelve_a_traer(): void
    {
        $persona = $this->titular(['id_systeme_contacto' => null]);

        // Evolución Consciente: por persona, por correo (sin vincular) y con otro correo ya vinculado
        $this->resultadoEc(EcResultadoQuiz::class, 'EC-0004', 'camila@ejemplo.test', $persona->id);
        $this->resultadoEc(EcResultadoQuiz::class, 'EC-0005', 'camila.personal@correo.test', $persona->id);
        $this->resultadoEc(EcResultadoLiderazgo::class, 'LID-0005', 'camila@ejemplo.test', null);
        $this->resultadoEc(EcResultadoQuiz::class, 'EC-0009', 'otra@ejemplo.test', null);

        // Cuestionarios de App NM: uno respondido y uno con el enlace pendiente
        [$cuestionario, $pregunta, $alternativa] = $this->cuestionario();
        $modulo2 = DB::table('modulo')->insertGetId(['programa_id' => 1, 'titulo' => 'Módulo 2', 'orden' => 2]);
        $otro = DB::table('cuestionario')->insertGetId(['modulo_id' => $modulo2, 'titulo' => 'Evaluación módulo 2']);
        $respondido = DB::table('cuestionario_intento')->insertGetId(['cuestionario_id' => $cuestionario, 'persona_id' => $persona->id, 'token_hash' => hash('sha256', 'token-1'),
            'vence_en' => now()->addDays(10), 'respondido_en' => now()->subDay(), 'puntaje' => 1, 'puntaje_total' => 1, 'nota' => 7.0, 'aprobado' => true]);
        DB::table('cuestionario_respuesta')->insert(['intento_id' => $respondido, 'pregunta_id' => $pregunta, 'alternativa_id' => $alternativa, 'es_correcta' => true]);
        DB::table('cuestionario_intento')->insert(['cuestionario_id' => $otro, 'persona_id' => $persona->id, 'token_hash' => hash('sha256', 'token-2'), 'vence_en' => now()->addDays(10)]);

        $s = $this->solicitud($persona, 'eliminacion');
        $admin = $this->admin();
        $this->verificar($admin, $s);

        $this->actingAs($admin)->post(route('privacidad.solicitudes.anonimizar', $s), ['confirmo_irreversible' => '1', 'confirmacion' => 'ANONIMIZAR'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Se borraron 3 resultados de Evolución Consciente') && str_contains($m, 'planilla de Google'));

        $this->assertSame(['EC-0009'], EcResultadoQuiz::pluck('id_externo')->all());
        $this->assertSame(0, EcResultadoLiderazgo::count());
        $this->assertSame(2, EcCorreoExcluido::count());
        $this->assertStringNotContainsString('camila', EcCorreoExcluido::pluck('correo_hash')->implode(','), 'Solo se guarda un HMAC del correo');

        $intento = DB::table('cuestionario_intento')->sole();
        $this->assertSame($respondido, (int) $intento->id, 'El enlace pendiente se borra');
        $this->assertSame(7.0, (float) $intento->nota, 'Se conserva la nota, ligada a la persona anónima');
        $this->assertNotSame(hash('sha256', 'token-1'), $intento->token_hash, 'El enlace queda inválido');
        $this->assertSame(0, DB::table('cuestionario_respuesta')->count(), 'Sin respuestas una por una');

        // La planilla todavía las trae: la sincronización las omite y avisa sus IDs
        config(['services.evaluaciones_ec.url' => 'https://script.google.com/macros/s/ficticio/exec', 'services.evaluaciones_ec.token' => str_repeat('a', 64)]);
        $fila = fn ($id, $correo) => ['id' => $id, 'correo' => $correo, 'empresa' => 'Ficticia', 'modulo' => 'El Gobernador', 'fecha' => '2026-11-20T10:00:00.000Z',
            'medicion' => 'Inicial', 'puntaje' => 80, 'nivel' => 'x', 'validacion' => 'Aprobado', 'entrega' => '', 'dimensiones' => []];
        Http::fake(['script.google.com/*' => Http::response(['ok' => true, 'version' => 1, 'generado_en' => '2026-11-26T15:00:00.000Z',
            'quizzes' => ['encabezados_dimensiones' => [], 'filas' => [$fila('EC-0004', 'Camila@Ejemplo.test '), $fila('EC-0005', 'camila.personal@correo.test'), $fila('EC-0009', 'otra@ejemplo.test')]],
            'liderazgo' => ['dimensiones' => [], 'filas' => [['id' => 'LID-0005', 'correo' => 'camila@ejemplo.test', 'dimensiones' => ['D01' => 75]]]]])]);

        $registro = app(SincronizacionEc::class)->sincronizar('manual');
        $this->assertSame(EcSincronizacion::ESTADO_OK, $registro->estado);
        $this->assertSame(1, $registro->quizzes);
        $this->assertSame(0, $registro->liderazgo);
        $this->assertSame(3, $registro->excluidos);
        $this->assertSame(['EC-0004', 'EC-0005', 'LID-0005'], $registro->excluidos_ids);
        $this->assertSame(['EC-0009'], EcResultadoQuiz::pluck('id_externo')->all());

        $this->actingAs($admin)->get(route('evaluaciones-ec.index'))->assertOk()
            ->assertSee('3 filas de personas que pidieron la supresión')->assertSee('EC-0004, EC-0005, LID-0005')
            ->assertDontSee('camila');
    }

    public function test_exporta_tambien_sus_evaluaciones(): void
    {
        $persona = $this->titular(['id_systeme_contacto' => null]);
        $this->resultadoEc(EcResultadoQuiz::class, 'EC-0004', 'camila@ejemplo.test', null);
        $this->resultadoEc(EcResultadoLiderazgo::class, 'LID-0005', 'camila@ejemplo.test', $persona->id);
        [$cuestionario] = $this->cuestionario();
        DB::table('cuestionario_intento')->insert(['cuestionario_id' => $cuestionario, 'persona_id' => $persona->id, 'token_hash' => hash('sha256', 't'),
            'vence_en' => now(), 'respondido_en' => now(), 'puntaje' => 1, 'puntaje_total' => 1, 'nota' => 6.5, 'aprobado' => true]);

        $s = $this->solicitud($persona, 'acceso');
        $admin = $this->admin();
        $this->verificar($admin, $s);
        $json = $this->actingAs($admin)->get(route('privacidad.solicitudes.exportar', $s))->assertOk()->json();

        $this->assertSame('Módulo 1', $json['evaluaciones_de_modulo'][0]['modulo']);
        $this->assertEquals(6.5, $json['evaluaciones_de_modulo'][0]['nota']);
        $this->assertSame('EC-0004', $json['evolucion_consciente_quizzes'][0]['id_evaluacion']);
        $this->assertEquals(['D01' => 75], $json['evolucion_consciente_test_de_liderazgo'][0]['dimensiones']);
        $this->assertSame(['Google Workspace de NeuroManagement (Forms, Sheets, Docs y Drive)', 'Google Gemini (IA)'],
            array_column($json['comunicacion_a_terceros'], 'destinatario'));
    }
}
