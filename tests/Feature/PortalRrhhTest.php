<?php

namespace Tests\Feature;

use App\Mail\InvitacionPortal;
use App\Models\ContactoEmpresa;
use App\Models\EcEmpresaPlanilla;
use App\Models\EcResultadoLiderazgo;
use App\Models\EcResultadoQuiz;
use App\Models\Persona;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\EvaluacionesEc\PanelEjecutivoEc;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Fase 5 — Portal de RRHH: invitación con enlace firmado de un solo uso y aislamiento estricto
 * por empresa (un RRHH de la empresa A nunca ve datos de B ni entra al panel interno).
 * SQLite en memoria con datos ficticios.
 */
class PortalRrhhTest extends TestCase
{
    private int $empresaA;
    private int $empresaB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquema();
        $this->sembrar();
    }

    private function crearEsquema(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->timestamp('email_verified_at')->nullable();
            $t->string('password'); $t->boolean('is_active')->default(false); $t->timestamp('last_login_at')->nullable(); $t->rememberToken(); $t->timestamps();
        });
        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary(); $t->string('token'); $t->timestamp('created_at')->nullable();
        });
        Schema::create('persona', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('nombres'); $t->string('apellidos'); $t->string('email');
            foreach (['tipo_documento', 'numero_documento', 'pais_documento', 'telefono'] as $c) { $t->string($c)->nullable(); }
            $t->string('origen_lead')->default('manual'); $t->string('estado')->default('lead'); $t->string('id_systeme_contacto')->nullable();
            $t->dateTime('creado_en')->nullable(); $t->dateTime('anonimizada_en')->nullable(); $t->dateTime('bloqueada_en')->nullable();
        });
        Schema::create('usuario', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id')->nullable()->unique();
            $t->string('proveedor_auth'); $t->string('sujeto_auth'); $t->boolean('activo')->default(true);
        });
        Schema::create('usuario_rol', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('usuario_id'); $t->string('rol'); $t->bigInteger('empresa_id')->nullable(); $t->bigInteger('empresa_scope')->default(0);
        });
        Schema::create('empresa', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('rut'); $t->string('razon_social'); $t->string('nombre_fantasia')->nullable(); $t->string('id_systeme_subcuenta')->nullable();
        });
        Schema::create('contacto_empresa', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('empresa_id'); $t->string('nombre'); $t->string('cargo'); $t->string('email'); $t->string('telefono');
            $t->boolean('activo')->default(true);
        });
        Schema::create('contacto_rol', function (Blueprint $t) { $t->bigInteger('contacto_id'); $t->string('rol'); $t->primary(['contacto_id', 'rol']); });
        Schema::create('programa', function (Blueprint $t) { $t->bigInteger('id', true); $t->string('nombre'); $t->string('codigo')->nullable(); $t->string('id_systeme_curso')->nullable(); });
        Schema::create('cohorte', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('programa_id'); $t->bigInteger('empresa_id')->nullable(); $t->string('nombre');
            $t->date('fecha_inicio')->nullable(); $t->date('fecha_fin')->nullable(); $t->string('estado')->default('en_curso');
        });
        Schema::create('historial_laboral', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->bigInteger('empresa_id'); $t->string('cargo'); $t->string('area');
            $t->string('nivel_jerarquico')->default('operativo'); $t->date('fecha_inicio'); $t->date('fecha_fin')->nullable();
        });
        Schema::create('inscripcion', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->bigInteger('cohorte_id'); $t->bigInteger('empresa_id')->nullable();
            $t->bigInteger('historial_laboral_id')->nullable(); $t->string('estado')->default('activo'); $t->decimal('avance_pct', 5, 2)->nullable();
            $t->decimal('nota_final', 3, 2)->nullable(); $t->date('plazo')->nullable(); $t->dateTime('ultimo_ingreso')->nullable(); $t->dateTime('ultimo_avance_en')->nullable();
        });
        Schema::create('asistencia_prueba', function (Blueprint $t) { $t->bigInteger('inscripcion_id'); $t->decimal('asistencia_pct', 5, 2); });
        Schema::create('contrato', function (Blueprint $t) { $t->bigInteger('id', true); $t->bigInteger('empresa_id'); });
        Schema::create('modulo', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('programa_id'); $t->string('titulo'); $t->integer('orden'); $t->string('id_systeme_modulo')->nullable(); $t->boolean('systeme_presente')->nullable();
        });
        Schema::create('certificado', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('inscripcion_id'); $t->string('folio'); $t->date('fecha_emision'); $t->boolean('revocado')->default(false);
        });
        Schema::create('auditoria_acceso', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('usuario_id'); $t->bigInteger('empresa_id')->nullable(); $t->string('accion');
            $t->string('recurso'); $t->string('registro_id')->nullable(); $t->dateTime('ocurrido_en', 6)->useCurrent();
        });
        Schema::create('evento_integracion', fn (Blueprint $t) => $t->bigInteger('id', true));
        foreach (['2026_11_25_000100_create_operacion_systeme_table', '2026_11_25_000200_create_modulo_completado_table', '2026_11_27_000100_create_cupo_contrato_table',
                  '2026_11_27_000200_create_licencia_table', '2026_11_29_000100_add_portal_to_contacto_empresa_table',
                  '2026_12_01_000200_create_cuestionario_tables', '2026_12_01_000300_create_cuestionario_intento_tables',
                  '2026_12_01_000400_add_recordatorio_to_cuestionario_intento', '2026_12_10_000100_create_ec_resultados_tables',
                  '2026_12_10_000200_create_ec_correo_excluido_table', '2026_12_11_000100_create_ec_empresa_planilla_table'] as $m) {
            (require database_path("migrations/{$m}.php"))->up();
        }

        // Versión SQLite de la vista v_historial_formacion (mismas columnas que en MariaDB)
        DB::statement('CREATE VIEW v_historial_formacion AS SELECT i.id AS inscripcion_id, i.empresa_id, e.razon_social, p.id AS persona_id, p.nombres, p.apellidos,
            p.numero_documento, p.email, h.area, h.cargo, h.nivel_jerarquico, pr.codigo, pr.nombre AS programa, c.id AS cohorte_id, c.fecha_inicio, c.fecha_fin,
            i.estado, i.avance_pct, a.asistencia_pct, i.nota_final, i.plazo, i.ultimo_ingreso, i.ultimo_avance_en
            FROM inscripcion i JOIN persona p ON p.id = i.persona_id JOIN cohorte c ON c.id = i.cohorte_id JOIN programa pr ON pr.id = c.programa_id
            LEFT JOIN empresa e ON e.id = i.empresa_id LEFT JOIN historial_laboral h ON h.id = i.historial_laboral_id
            LEFT JOIN asistencia_prueba a ON a.inscripcion_id = i.id');
    }

    /**
     * Empresa A (Andina): Ana (inscripción 50 %), Luis (sin cohorte, 4/4 módulos), Sonia (suspendida),
     * Eva (bloqueada) y Rut (anonimizada). Empresa B (Bahía): Bruno (inscripción 80 %).
     */
    private function sembrar(): void
    {
        $this->empresaA = DB::table('empresa')->insertGetId(['rut' => '76086428-5', 'razon_social' => 'Andina Ficticia SpA']);
        $this->empresaB = DB::table('empresa')->insertGetId(['rut' => '5126663-3', 'razon_social' => 'Bahía Ficticia Ltda.']);
        $programa = DB::table('programa')->insertGetId(['nombre' => 'Liderazgo Consciente', 'id_systeme_curso' => '500']);
        foreach ([1, 2, 3, 4] as $o) {
            DB::table('modulo')->insert(['programa_id' => $programa, 'titulo' => "M{$o}", 'orden' => $o, 'id_systeme_modulo' => (string) (700 + $o), 'systeme_presente' => true]);
        }
        $cohorteA = DB::table('cohorte')->insertGetId(['programa_id' => $programa, 'empresa_id' => $this->empresaA, 'nombre' => 'Cohorte Andina']);
        $cohorteB = DB::table('cohorte')->insertGetId(['programa_id' => $programa, 'empresa_id' => $this->empresaB, 'nombre' => 'Cohorte Bahía']);

        $cupo = function (int $empresa, int $total, int $cohorte) use ($programa) {
            $contrato = DB::table('contrato')->insertGetId(['empresa_id' => $empresa]);

            return DB::table('cupo_contrato')->insertGetId(['contrato_id' => $contrato, 'empresa_id' => $empresa, 'programa_id' => $programa,
                'cohorte_id' => $cohorte, 'total' => $total, 'vigencia_desde' => '2026-11-01', 'estado' => 'vigente']);
        };
        $cupoA = $cupo($this->empresaA, 5, $cohorteA);
        $cupoB = $cupo($this->empresaB, 2, $cohorteB);

        $colaborador = function (string $nombre, int $empresa, int $cupo, string $estado, array $persona = [], ?array $inscripcion = null) use ($cohorteA, $cohorteB) {
            $id = DB::table('persona')->insertGetId($persona + ['nombres' => $nombre, 'apellidos' => 'Ficticia', 'email' => mb_strtolower($nombre) . '@ficticia.test',
                'numero_documento' => '11111111-1', 'telefono' => '+56 9 0000 0000']);
            $vinculo = DB::table('historial_laboral')->insertGetId(['persona_id' => $id, 'empresa_id' => $empresa, 'cargo' => 'Analista', 'area' => 'Ventas', 'fecha_inicio' => '2024-01-01']);
            $insc = null;
            if ($inscripcion !== null) {
                $insc = DB::table('inscripcion')->insertGetId($inscripcion + ['persona_id' => $id, 'cohorte_id' => $empresa === $this->empresaA ? $cohorteA : $cohorteB,
                    'empresa_id' => $empresa, 'historial_laboral_id' => $vinculo]);
            }
            DB::table('licencia')->insert(['cupo_contrato_id' => $cupo, 'persona_id' => $id, 'inscripcion_id' => $insc, 'estado' => $estado,
                'id_systeme_inscripcion' => $estado === 'activa' ? (string) (9000 + $id) : null, 'habilitada_en' => now(),
                'suspendida_en' => $estado === 'suspendida' ? now() : null, 'motivo' => $estado === 'suspendida' ? 'Licencia médica' : null]);

            return [$id, $insc];
        };

        [, $inscAna] = $colaborador('Ana', $this->empresaA, $cupoA, 'activa', [], ['avance_pct' => 50, 'nota_final' => 6.0, 'ultimo_ingreso' => '2026-11-20 14:00:00']);
        DB::table('asistencia_prueba')->insert(['inscripcion_id' => $inscAna, 'asistencia_pct' => 87.5]);
        DB::table('certificado')->insert(['inscripcion_id' => $inscAna, 'folio' => 'NM-0001', 'fecha_emision' => '2026-11-21']);
        [$luis] = $colaborador('Luis', $this->empresaA, $cupoA, 'activa');
        foreach ([1, 2, 3, 4] as $o) {
            DB::table('modulo_completado')->insert(['id_systeme_contacto' => '1', 'id_systeme_modulo' => (string) (700 + $o), 'modulo_id' => $o, 'persona_id' => $luis,
                'completado_en' => "2026-11-1{$o} 10:00:00"]);
        }
        $colaborador('Sonia', $this->empresaA, $cupoA, 'suspendida');
        $colaborador('Eva', $this->empresaA, $cupoA, 'activa', ['bloqueada_en' => now()]);
        $colaborador('Rut', $this->empresaA, $cupoA, 'revocada', ['anonimizada_en' => now()]);
        $colaborador('Bruno', $this->empresaB, $cupoB, 'activa', [], ['avance_pct' => 80, 'nota_final' => 6.5]);
    }

    // ── Ayudantes ──

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $usuario = Usuario::create(['proveedor_auth' => 'local', 'sujeto_auth' => (string) $user->id, 'activo' => true]);
        UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => UsuarioRol::ROL_ADMINISTRADOR]);

        return $user;
    }

    /** Cuenta de RRHH ya activa de una empresa (como si hubiera aceptado la invitación). */
    private function rrhh(int $empresa, string $correo, bool $contactoActivo = true): User
    {
        $user = User::factory()->create(['email' => $correo, 'password' => Hash::make('clave-ficticia-123'), 'is_active' => true]);
        $usuario = Usuario::create(['proveedor_auth' => 'local', 'sujeto_auth' => (string) $user->id, 'activo' => true]);
        UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => UsuarioRol::ROL_RRHH, 'empresa_id' => $empresa]);
        ContactoEmpresa::query()->create(['empresa_id' => $empresa, 'nombre' => 'RRHH ' . $empresa, 'cargo' => 'Jefa de Personas', 'email' => $correo,
            'telefono' => '+56911111111', 'activo' => $contactoActivo, 'usuario_id' => $usuario->id, 'portal_invitado_en' => now(), 'portal_activado_en' => now()]);

        return $user;
    }

    private function contacto(int $empresa, array $roles, string $correo = 'paula@andina.test'): ContactoEmpresa
    {
        $c = ContactoEmpresa::query()->create(['empresa_id' => $empresa, 'nombre' => 'Paula Ficticia', 'cargo' => 'Gerenta de Personas',
            'email' => $correo, 'telefono' => '+56922222222', 'activo' => true]);
        $c->sincronizarRoles($roles);

        return $c;
    }

    // ── Invitación ──

    public function test_invitacion_crea_la_cuenta_rrhh_de_la_empresa_y_se_activa_una_sola_vez(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $contacto = $this->contacto($this->empresaA, ['rrhh']);

        $r = $this->actingAs($admin)->post(route('empresas.contactos.portal.invitar', [$this->empresaA, $contacto]))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'paula@andina.test') && str_contains($m, '72 horas'));
        $enlace = session('enlace_invitacion')['url']; // MAIL_MAILER=log/array: el enlace se muestra al administrador
        Mail::assertSent(InvitacionPortal::class, fn ($m) => $m->hasTo('paula@andina.test') && $m->enlace === $enlace);

        $contacto->refresh();
        $usuario = Usuario::query()->findOrFail($contacto->usuario_id);
        $user = $usuario->cuentaAcceso();
        $this->assertFalse($user->is_active, 'inactiva hasta crear la contraseña');
        $this->assertSame([[UsuarioRol::ROL_RRHH, $this->empresaA]], UsuarioRol::query()->where('usuario_id', $usuario->id)->get()->map(fn ($r) => [$r->rol, (int) $r->empresa_id])->all());
        $this->assertSame('invitado', $contacto->estadoPortal());
        $this->assertSame('creacion', DB::table('auditoria_acceso')->where('recurso', 'portal.invitacion')->value('accion'));

        // Firma: alterar el enlace (otro contacto existente) lo invalida
        $otro = $this->contacto($this->empresaB, ['rrhh'], 'otra@bahia.test');
        $this->get(str_replace('/invitacion/' . $contacto->id . '/', '/invitacion/' . $otro->id . '/', $enlace))->assertForbidden();
        $this->get(str_replace('signature=', 'signature=x', $enlace))->assertForbidden();
        $this->get($enlace)->assertOk()->assertSee('Activa tu acceso')->assertSee('Andina Ficticia SpA');

        $this->post($enlace, ['password' => 'corta', 'password_confirmation' => 'corta'])->assertSessionHasErrors('password');
        $this->post($enlace, ['password' => 'ClaveSegura2026', 'password_confirmation' => 'ClaveSegura2026'])->assertRedirect(route('portal.inicio'));
        $this->assertAuthenticatedAs($user->fresh());
        $this->assertTrue($user->fresh()->is_active);
        $this->assertSame('activo', $contacto->fresh()->estadoPortal());

        // Un solo uso
        auth()->logout();
        $this->post($enlace, ['password' => 'OtraClave2026x', 'password_confirmation' => 'OtraClave2026x'])
            ->assertSessionHasErrors(['password' => 'El enlace de invitación ya se usó, venció o el acceso fue retirado. Pide una nueva invitación.']);
    }

    public function test_invitacion_vence_se_reemplaza_al_reenviar_y_valida_el_contacto(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $contacto = $this->contacto($this->empresaA, ['usuario_portal']);

        $this->actingAs($admin)->post(route('empresas.contactos.portal.invitar', [$this->empresaA, $contacto]));
        $primero = session('enlace_invitacion')['url'];
        $this->actingAs($admin)->post(route('empresas.contactos.portal.invitar', [$this->empresaA, $contacto]));
        $segundo = session('enlace_invitacion')['url'];
        auth()->logout();

        // El primer enlace sigue firmado, pero su token ya no sirve
        $this->post($primero, ['password' => 'ClaveSegura2026', 'password_confirmation' => 'ClaveSegura2026'])->assertSessionHasErrors('password');
        // A las 73 horas la firma vence
        $this->travel(73)->hours();
        $this->get($segundo)->assertForbidden();
        $this->travelBack();

        // Sin rol de portal, inactivo o con un correo que ya tiene cuenta: no se invita
        $sinRol = $this->contacto($this->empresaA, ['pagador'], 'pagos@andina.test');
        $this->actingAs($admin)->post(route('empresas.contactos.portal.invitar', [$this->empresaA, $sinRol]))->assertSessionHasErrorsIn('portal', 'portal');
        $interno = $this->contacto($this->empresaA, ['rrhh'], $admin->email);
        $this->actingAs($admin)->post(route('empresas.contactos.portal.invitar', [$this->empresaA, $interno]))
            ->assertSessionHasErrorsIn('portal', ['portal' => 'Ese correo ya tiene una cuenta de acceso (por ejemplo, del equipo interno). Usa otro correo para el portal.']);
        // Contacto de otra empresa por la URL de esta empresa
        $this->actingAs($admin)->post(route('empresas.contactos.portal.invitar', [$this->empresaB, $contacto]))->assertNotFound();
    }

    // ── Aislamiento por empresa ──

    public function test_rrhh_de_la_empresa_a_solo_ve_su_empresa_en_pantalla_y_exportacion(): void
    {
        $rrhhA = $this->rrhh($this->empresaA, 'rrhh@andina.test');

        $resumen = $this->actingAs($rrhhA)->get(route('portal.inicio'))->assertOk()->assertSee('Andina Ficticia SpA')->assertDontSee('Bahía')->getContent();
        // 2 colaboradores visibles con licencia activa (Eva está bloqueada), 4 de 5 cupos en uso, avance (50 + 100) / 2, Luis completó
        $this->assertMatchesRegularExpression('/data-kpi="colaboradores".*?>\s*2\s*</s', $resumen);
        $this->assertMatchesRegularExpression('/data-kpi="cupos".*?>\s*5\s*<.*?3 en uso · 2 disponibles/s', $resumen);
        $this->assertMatchesRegularExpression('/data-kpi="avance".*?75,0 %/s', $resumen);
        $this->assertMatchesRegularExpression('/data-kpi="completaron".*?>\s*1\s*</s', $resumen);

        foreach ([route('portal.colaboradores'), route('portal.colaboradores', ['empresa_id' => $this->empresaB, 'empresa' => $this->empresaB])] as $url) {
            $this->actingAs($rrhhA)->get($url)->assertOk()
                ->assertSee('ana@ficticia.test')->assertSee('luis@ficticia.test')->assertSee('sonia@ficticia.test')
                ->assertDontSee('bruno@ficticia.test')->assertDontSee('eva@ficticia.test')->assertDontSee('rut@ficticia.test')
                ->assertDontSee('11111111-1')->assertDontSee('+56 9 0000 0000');
        }

        $html = $this->actingAs($rrhhA)->get(route('portal.colaboradores', ['q' => 'ana']))->getContent();
        $this->assertStringContainsString('88 %', $html);          // asistencia 87,5 redondeada
        // Nota final 6,0 de la inscripción: RRHH ve solo «Aprobado», no la nota
        $this->assertMatchesRegularExpression('/data-nota>\s*<span[^>]*>Aprobado</s', $html);
        $this->assertStringNotContainsString('6,0', $html);
        $this->assertStringContainsString('Emitido (NM-0001)', $html);
        $this->assertStringContainsString('20/11/2026', $html);    // última actividad
        $this->actingAs($rrhhA)->get(route('portal.colaboradores', ['tramo' => 'completado']))->assertSee('luis@ficticia.test')->assertDontSee('ana@ficticia.test');
        $this->actingAs($rrhhA)->get(route('portal.colaboradores', ['licencia' => 'suspendida']))->assertSee('sonia@ficticia.test')->assertDontSee('luis@ficticia.test');

        $csv = $this->actingAs($rrhhA)->get(route('portal.colaboradores.exportar', ['empresa_id' => $this->empresaB]))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFNombres;Apellidos;Correo;Cargo;Área;Programa", $csv);
        $this->assertStringContainsString('luis@ficticia.test', $csv);
        $this->assertStringContainsString(';100,0;', $csv, 'Luis: 4 de 4 módulos');
        foreach (['bruno@', 'eva@', 'rut@', '11111111-1', '+56 9 0000'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $csv);
        }

        // Auditoría con la empresa de la sesión
        $usuarioA = $rrhhA->usuarioDominio()->id;
        foreach (['portal.resumen' => 'consulta', 'portal.colaboradores' => 'consulta'] as $recurso => $accion) {
            $this->assertSame([[$accion, $this->empresaA]], DB::table('auditoria_acceso')->where('recurso', $recurso)->where('accion', $accion)
                ->where('usuario_id', $usuarioA)->get()->map(fn ($a) => [$a->accion, (int) $a->empresa_id])->unique()->values()->all());
        }
        $this->assertSame($this->empresaA, (int) DB::table('auditoria_acceso')->where('accion', 'exportacion')->value('empresa_id'));

        // Y la empresa B ve solo lo suyo
        $rrhhB = $this->rrhh($this->empresaB, 'rrhh@bahia.test');
        $this->actingAs($rrhhB)->get(route('portal.colaboradores'))->assertSee('bruno@ficticia.test')->assertDontSee('ana@ficticia.test')->assertDontSee('Andina');
    }

    /** Crea un intento respondido con la nota indicada. */
    private function resultado(int $cuestionario, string $email, float $nota, int $numero = 1): void
    {
        DB::table('cuestionario_intento')->insert([
            'cuestionario_id' => $cuestionario, 'persona_id' => DB::table('persona')->where('email', $email)->value('id'), 'numero' => $numero,
            'token_hash' => hash('sha256', $email . $cuestionario . $numero), 'vence_en' => now()->addDays(10), 'correo_enviado_en' => now(),
            'iniciado_en' => now(), 'respondido_en' => now(), 'puntaje' => 1, 'puntaje_total' => 2, 'nota' => $nota, 'aprobado' => $nota >= 4,
            'creado_en' => now(), 'actualizado_en' => now(),
        ]);
    }

    public function test_portal_muestra_solo_si_aprobo_y_promedios_con_tres_o_mas(): void
    {
        $modulo = fn (int $orden) => (int) DB::table('modulo')->where('orden', $orden)->value('id');
        $cuestionario = fn (int $orden, string $estado) => DB::table('cuestionario')->insertGetId([
            'modulo_id' => $modulo($orden), 'titulo' => "Evaluación M{$orden}", 'exigencia_pct' => 60, 'estado' => $estado,
            'publicado_en' => $estado === 'publicado' ? now() : null, 'creado_en' => now(), 'actualizado_en' => now(),
        ]);
        $c1 = $cuestionario(1, 'publicado');
        $c2 = $cuestionario(2, 'publicado');
        $cuestionario(3, 'borrador'); // en borrador y sin resultados: no cuenta

        $this->resultado($c1, 'ana@ficticia.test', 6.0);
        $this->resultado($c1, 'luis@ficticia.test', 3.0);
        $this->resultado($c1, 'luis@ficticia.test', 5.5, 2); // vale el último intento
        $this->resultado($c2, 'luis@ficticia.test', 3.5);
        $this->resultado($c1, 'bruno@ficticia.test', 7.0);  // otra empresa

        $rrhhA = $this->rrhh($this->empresaA, 'rrhh@andina.test');

        // Resumen: aprobadas 2 de 3 evaluaciones. Solo 2 colaboradores evaluados: los promedios de nota
        // no se muestran (revelarían la nota de cada uno; se exigen 3 o más)
        $resumen = $this->actingAs($rrhhA)->get(route('portal.inicio'))->assertOk()->assertSee('Evaluaciones por módulo')->getContent();
        $this->assertMatchesRegularExpression('/data-kpi="nota".*?—.*?Se muestra con 3 o más colaboradores evaluados/s', $resumen);
        $this->assertMatchesRegularExpression('/data-kpi="aprobacion".*?66,7 %.*?3 evaluaciones rendidas/s', $resumen);
        $this->assertMatchesRegularExpression('/data-modulo="1".*?<td class="tabular-nums">2<\/td>.*?—.*?100,0 %/s', $resumen);
        $this->assertMatchesRegularExpression('/data-modulo="2".*?<td class="tabular-nums">1<\/td>.*?—.*?0,0 %/s', $resumen);
        foreach (['5,3', '5,8', '3,5'] as $promedio) {
            $this->assertStringNotContainsString($promedio, $resumen);
        }

        // Colaboradores: solo el resultado, nunca la nota. Ana en curso (1 de 2), Luis aprobado (promedio 4,5)
        $ana = $this->actingAs($rrhhA)->get(route('portal.colaboradores', ['q' => 'ana']))->getContent();
        $this->assertMatchesRegularExpression('/data-nota>.*?En curso · 1 de 2.*?M1 M1.*?Aprobado.*?M2 M2.*?Pendiente/s', $ana);
        $luis = $this->actingAs($rrhhA)->get(route('portal.colaboradores', ['q' => 'luis']))->getContent();
        $this->assertMatchesRegularExpression('/data-nota>\s*<span[^>]*>Aprobado<.*?M1 M1.*?Aprobado.*?M2 M2.*?No aprobado/s', $luis);
        foreach (['6,0', '5,5', '4,5', '3,5'] as $nota) {
            $this->assertStringNotContainsString($nota, $ana . $luis);
        }

        $csv = $this->actingAs($rrhhA)->get(route('portal.colaboradores.exportar'))->streamedContent();
        $this->assertStringContainsString(';Resultado;"Evaluaciones por módulo";Certificado', $csv);
        $this->assertStringContainsString(';"En curso · 1 de 2";"M1: aprobado | M2: pendiente";', $csv);
        $this->assertStringContainsString(';Aprobado;"M1: aprobado | M2: no aprobado";', $csv);
        $this->assertStringNotContainsString('bruno@', $csv);
        $this->assertStringNotContainsString('5,5', $csv);

        // Al finalizar la cohorte de Ana, la evaluación no rendida cuenta como 1,0: promedio 3,5, no aprobado
        DB::table('cohorte')->where('empresa_id', $this->empresaA)->update(['estado' => 'finalizada']);
        $ana = $this->actingAs($rrhhA)->get(route('portal.colaboradores', ['q' => 'ana']))->getContent();
        $this->assertMatchesRegularExpression('/data-nota>\s*<span[^>]*>No aprobado</s', $ana);
    }

    public function test_rrhh_no_entra_al_panel_interno_y_el_panel_no_entra_al_portal(): void
    {
        $rrhhA = $this->rrhh($this->empresaA, 'rrhh@andina.test');

        foreach (['/dashboard', '/empresas', '/empresas/' . $this->empresaB, '/empresas/' . $this->empresaA . '/nominas', '/privacidad/solicitudes', '/personas', '/ventas', '/reuniones'] as $url) {
            $this->actingAs($rrhhA)->get($url)->assertRedirect(route('portal.inicio'));
        }
        $this->actingAs($rrhhA)->post('/empresas', ['rut' => '1-9'])->assertForbidden();
        $this->actingAs($rrhhA)->post(route('empresas.contactos.portal.invitar', [$this->empresaA, 1]))->assertForbidden();
        $this->actingAs($rrhhA)->getJson('/empresas')->assertForbidden();

        // Un administrador o una cuenta sin rol no usan el portal
        $this->actingAs($this->admin())->get(route('portal.inicio'))->assertForbidden();
        $sinRol = User::factory()->create(['is_active' => true]);
        Usuario::create(['proveedor_auth' => 'local', 'sujeto_auth' => (string) $sinRol->id, 'activo' => true]);
        $this->actingAs($sinRol)->get(route('portal.colaboradores'))->assertForbidden();
        auth()->logout();
        $this->get(route('portal.inicio'))->assertRedirect(route('login'));
    }

    public function test_cuentas_rrhh_sin_acceso_vigente_reciben_403(): void
    {
        // Contacto desactivado
        $inactivo = $this->rrhh($this->empresaA, 'inactivo@andina.test', contactoActivo: false);
        $this->actingAs($inactivo)->get(route('portal.inicio'))->assertForbidden();

        // Rol rrhh en dos empresas: ambiguo, se rechaza
        $doble = $this->rrhh($this->empresaA, 'doble@andina.test');
        UsuarioRol::create(['usuario_id' => $doble->usuarioDominio()->id, 'rol' => UsuarioRol::ROL_RRHH, 'empresa_id' => $this->empresaB]);
        $this->actingAs($doble)->get(route('portal.inicio'))->assertForbidden();

        // Acceso retirado desde la ficha: la cuenta queda inactiva
        $rrhh = $this->rrhh($this->empresaA, 'retirar@andina.test');
        $contacto = ContactoEmpresa::query()->where('email', 'retirar@andina.test')->sole();
        $this->actingAs($this->admin())->delete(route('empresas.contactos.portal.quitar', [$this->empresaA, $contacto]))->assertSessionHas('status');
        $this->assertFalse($rrhh->fresh()->is_active);
        $this->assertSame('desactivado', $contacto->fresh()->estadoPortal());
        auth()->logout();
        $this->post(route('login.attempt'), ['email' => 'retirar@andina.test', 'password' => 'clave-ficticia-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_el_login_lleva_a_cada_cuenta_a_su_lugar_y_audita_el_ingreso_al_portal(): void
    {
        $this->rrhh($this->empresaA, 'rrhh@andina.test');

        // Aunque antes intentara abrir una ruta interna, va a su portal
        $this->get('/empresas')->assertRedirect(route('login'));
        $this->post(route('login.attempt'), ['email' => 'rrhh@andina.test', 'password' => 'clave-ficticia-123'])->assertRedirect(route('portal.inicio'));
        $ingreso = DB::table('auditoria_acceso')->where('recurso', 'portal.ingreso')->sole();
        $this->assertSame(['consulta', $this->empresaA], [$ingreso->accion, (int) $ingreso->empresa_id]);
        auth()->logout();

        $admin = $this->admin();
        $admin->forceFill(['password' => Hash::make('clave-admin-123')])->save();
        $this->post(route('login.attempt'), ['email' => $admin->email, 'password' => 'clave-admin-123'])->assertRedirect(route('dashboard'));
    }

    // ── Evaluaciones de Evolución Consciente ──

    private function quizEc(string $id, string $correo, string $empresa, float $puntaje): void
    {
        EcResultadoQuiz::create(['id_externo' => $id, 'correo' => $correo, 'empresa_texto' => $empresa, 'modulo' => 'El Gobernador', 'medicion' => 'inicial',
            'fecha' => '2026-11-20 10:00:00', 'puntaje' => $puntaje, 'validacion' => 'pendiente', 'sincronizado_en' => now(),
            'persona_id' => DB::table('persona')->where('email', $correo)->value('id'),
            'dimensiones' => [['codigo' => 'D1', 'nombre' => 'Autonomía y delegación', 'puntaje' => $puntaje >= 60 ? 20 : 10, 'lectura' => 'x']]]);
    }

    public function test_evaluaciones_ec_en_el_portal_solo_agregados_de_su_propia_empresa(): void
    {
        $this->quizEc('EC-0001', 'ana@ficticia.test', 'Otra cosa', 60);       // colaboradora de Andina: cuenta aunque escribió otra empresa
        $this->quizEc('EC-0002', 'luis@ficticia.test', 'Andina', 80);
        $this->quizEc('EC-0003', 'sonia@ficticia.test', 'Andina', 100);       // licencia suspendida: sigue siendo de Andina
        $this->quizEc('EC-0004', 'eva@ficticia.test', 'Andina', 0);           // tratamiento bloqueado: nunca se muestra
        $this->quizEc('EC-0005', 'bruno@ficticia.test', 'Andina', 0);         // colaborador de Bahía: no cuenta en Andina
        $this->quizEc('EC-0006', 'nuevo@correo.test', ' ANDINA ', 40);        // sin persona: cuenta por el texto asociado
        $this->quizEc('EC-0007', 'otro@correo.test', 'Bahía', 0);             // texto sin asociar
        EcResultadoLiderazgo::create(['id_externo' => 'LID-0001', 'correo' => 'luis@ficticia.test', 'empresa_texto' => 'Andina',
            'persona_id' => DB::table('persona')->where('email', 'luis@ficticia.test')->value('id'), 'dimensiones' => ['D01' => 90.0], 'sincronizado_en' => now()]);

        // NeuroManagement asocia los textos de la planilla con las empresas
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('evaluaciones-ec.empresas'), ['asociaciones' => ['andina' => $this->empresaA, 'bahia' => '', 'otra cosa' => '']])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([$this->empresaA], EcEmpresaPlanilla::query()->pluck('empresa_id')->map(fn ($id) => (int) $id)->all());
        $this->actingAs($admin)->post(route('evaluaciones-ec.empresas'), ['asociaciones' => ['inventada' => $this->empresaA]])
            ->assertSessionHasErrors('asociaciones');

        [$quizzes] = app(PanelEjecutivoEc::class)->filasDeEmpresa($this->empresaA);
        $this->assertSame(['ana@ficticia.test', 'luis@ficticia.test', 'nuevo@correo.test', 'sonia@ficticia.test'], $quizzes->pluck('correo')->sort()->values()->all());

        // RRHH de Andina: promedios de su gente, sin correos, sin el estado interno de aprobación
        $andina = $this->rrhh($this->empresaA, 'rrhh@andina.test');
        $html = $this->actingAs($andina)->get(route('portal.evaluaciones'))->assertOk()
            ->assertSee('Evaluaciones')->assertSee('70,0')->assertSee('4 personas')
            ->assertSee('Hay 1 persona; el consolidado del equipo necesita al menos 3')
            ->assertDontSee('Por aprobar')->assertDontSee('Jorge')->getContent();
        foreach (['@ficticia.test', '@correo.test', 'Bruno'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $html);
        }
        $this->assertSame(1, DB::table('auditoria_acceso')->where('recurso', 'portal.evaluaciones_ec')->where('empresa_id', $this->empresaA)->count());

        // RRHH de Bahía: solo Bruno (menos de 3): no se calcula nada
        $this->post('/logout');
        $bahia = $this->rrhh($this->empresaB, 'rrhh@bahia.test');
        $this->actingAs($bahia)->get(route('portal.evaluaciones'))->assertOk()
            ->assertSee('Hay 1 persona; se necesitan al menos 3')->assertDontSee('70,0')->assertDontSee('data-promedio', false);

        // Vista previa en el panel interno: lo mismo que ve Andina
        $this->post('/logout');
        $this->actingAs($admin)->get(route('evaluaciones-ec.vista-empresa', $this->empresaA))->assertOk()
            ->assertSee('Vista previa')->assertSee('70,0');
        $this->actingAs($admin)->get(route('evaluaciones-ec.index'))->assertOk()
            ->assertSee('Empresas de la planilla')->assertSee('Ver como la empresa');
        $this->actingAs($andina)->get(route('evaluaciones-ec.vista-empresa', $this->empresaA))->assertRedirect();
    }
}
