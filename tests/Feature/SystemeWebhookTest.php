<?php

namespace Tests\Feature;

use App\Mail\EnlaceEvaluacion;
use App\Models\Cuestionario;
use App\Models\CuestionarioIntento;
use App\Models\Inscripcion;
use App\Models\Persona;
use Illuminate\Support\Facades\Mail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * POST /webhooks/systeme: matrícula en curso, módulo completado (formato real capturado desde
 * ngrok, con datos ficticios), eventos desconocidos, idempotencia y avance por módulos.
 * SQLite en memoria; las tablas nuevas se crean con sus migraciones reales.
 */
class SystemeWebhookTest extends TestCase
{
    private const TOKEN = 'token-de-prueba';
    private const CONTACTO = '900001';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.systeme.webhook_token'      => self::TOKEN,
            'services.systeme.webhook_cursos'     => [],
            'services.systeme.webhook_validar_ip' => false,
        ]);
        $this->crearEsquema();
    }

    private function crearEsquema(): void
    {
        Schema::create('persona', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('nombres'); $t->string('apellidos'); $t->string('email');
            $t->string('origen_lead')->default('manual'); $t->string('estado')->default('lead');
            $t->string('id_systeme_contacto')->nullable()->unique(); $t->dateTime('creado_en')->nullable();
        });
        Schema::create('usuario', fn (Blueprint $t) => $t->bigInteger('id', true));
        Schema::create('empresa', fn (Blueprint $t) => $t->bigInteger('id', true));
        Schema::create('programa', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('nombre'); $t->string('id_systeme_curso')->nullable()->unique();
        });
        Schema::create('modulo', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('programa_id'); $t->string('titulo'); $t->integer('orden');
            $t->string('id_systeme_modulo')->nullable()->unique(); $t->boolean('systeme_presente')->nullable();
        });
        Schema::create('cohorte', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('programa_id'); $t->string('nombre');
        });
        Schema::create('inscripcion', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->bigInteger('cohorte_id');
            $t->dateTime('fecha', 6)->useCurrent(); $t->string('via')->default('pago_individual');
            $t->string('financiamiento')->default('particular'); $t->string('estado')->default('inscrito');
            $t->decimal('avance_pct', 5, 2)->nullable(); $t->dateTime('ultimo_ingreso', 6)->nullable();
            $t->dateTime('ultimo_avance_en', 6)->nullable(); $t->string('id_systeme_inscripcion')->nullable();
            $t->bigInteger('consentimiento_id')->default(1);
        });
        Schema::create('evento_integracion', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('proveedor')->default('systeme'); $t->string('clave_idempotencia');
            $t->string('tipo'); $t->longText('payload'); $t->dateTime('recibido_en', 6)->useCurrent();
            $t->dateTime('procesado_en', 6)->nullable(); $t->integer('intentos')->default(0); $t->text('error')->nullable();
            $t->string('estado')->default('pendiente'); $t->unique(['proveedor', 'clave_idempotencia']);
        });

        (require database_path('migrations/2026_11_25_000200_create_modulo_completado_table.php'))->up();

        // Cuestionarios por módulo: module.completed envía la evaluación si el módulo tiene una publicada
        (require database_path('migrations/2026_12_01_000200_create_cuestionario_tables.php'))->up();
        (require database_path('migrations/2026_12_01_000300_create_cuestionario_intento_tables.php'))->up();
        (require database_path('migrations/2026_12_01_000400_add_recordatorio_to_cuestionario_intento.php'))->up();
    }

    // ── Ayudantes ──

    /** Programa «Curso 500» con 4 módulos presentes en Systeme (701..704) y uno retirado (709). */
    private function programa(): int
    {
        $programaId = DB::table('programa')->insertGetId(['nombre' => 'Curso ficticio', 'id_systeme_curso' => '500']);
        foreach ([701, 702, 703, 704] as $i => $id) {
            DB::table('modulo')->insert(['programa_id' => $programaId, 'titulo' => "Módulo {$id}", 'orden' => $i + 1, 'id_systeme_modulo' => (string) $id, 'systeme_presente' => true]);
        }
        DB::table('modulo')->insert(['programa_id' => $programaId, 'titulo' => 'Retirado', 'orden' => 9, 'id_systeme_modulo' => '709', 'systeme_presente' => false]);

        return $programaId;
    }

    private function persona(?string $contacto = self::CONTACTO): Persona
    {
        return Persona::query()->create([
            'nombres' => 'Ana', 'apellidos' => 'Prueba', 'email' => 'ana.prueba@ejemplo.test',
            'origen_lead' => 'manual', 'estado' => 'lead', 'id_systeme_contacto' => $contacto,
        ]);
    }

    private function inscripcion(Persona $persona, int $programaId): Inscripcion
    {
        $cohorteId = DB::table('cohorte')->insertGetId(['programa_id' => $programaId, 'nombre' => 'Cohorte 1']);

        return Inscripcion::query()->create(['persona_id' => $persona->id, 'cohorte_id' => $cohorteId, 'via' => 'pago_individual', 'financiamiento' => 'particular', 'estado' => 'inscrito', 'consentimiento_id' => 1]);
    }

    /** Misma forma que el evento real capturado el 2026-11-25 (valores ficticios). */
    private function moduloCompletado(int|string $moduloId, string $creadoEn = '2026-11-25T19:11:31+00:00', string $contacto = self::CONTACTO): array
    {
        return [
            'type' => 'module.completed',
            'data' => [
                'module'  => ['id' => (int) $moduloId, 'name' => 'MÓDULO FICTICIO'],
                'contact' => [
                    'referred_by_contact_id' => null, 'referred_by_contact_email' => null,
                    'id' => (int) $contacto, 'email' => 'ana.prueba@ejemplo.test',
                    'fields' => ['surname' => 'Prueba', 'country' => 'CL', 'company_name' => 'Empresa Ficticia', 'first_name' => 'Ana', 'phone_number' => '000000000'],
                    'ip' => null,
                ],
            ],
            'account'    => ['email' => 'cuenta@ejemplo.test'],
            'created_at' => $creadoEn,
        ];
    }

    private function matricula(string $curso = '500', string $contacto = self::CONTACTO, string $email = 'ana.prueba@ejemplo.test'): array
    {
        return [
            'type' => 'contact.course.enrolled',
            'data' => [
                'course'  => ['id' => (int) $curso, 'name' => 'Curso ficticio'],
                'contact' => ['id' => (int) $contacto, 'email' => $email, 'fields' => ['first_name' => 'Ana', 'surname' => 'Prueba']],
            ],
            'created_at' => '2026-11-20T10:00:00+00:00',
        ];
    }

    private function enviar(array $evento, ?string $token = self::TOKEN)
    {
        $url = '/webhooks/systeme' . ($token !== null ? '?token=' . urlencode($token) : '');

        return $this->postJson($url, $evento);
    }

    // ── Autenticación ──

    public function test_rechaza_token_ausente_o_incorrecto_e_ip_no_permitida(): void
    {
        $this->enviar($this->moduloCompletado(701), null)->assertForbidden();
        $this->enviar($this->moduloCompletado(701), 'otro')->assertForbidden();

        config(['services.systeme.webhook_validar_ip' => true]);
        $this->enviar($this->moduloCompletado(701))->assertForbidden();

        $this->assertSame(0, DB::table('evento_integracion')->count());
        $this->assertSame(0, DB::table('modulo_completado')->count());
    }

    // ── Módulo completado ──

    public function test_modulo_completado_recalcula_avance_por_modulos_y_ultima_actividad(): void
    {
        $programaId = $this->programa();
        $persona = $this->persona();
        $inscripcion = $this->inscripcion($persona, $programaId);

        $this->enviar($this->moduloCompletado(701))
            ->assertOk()
            ->assertJson(['resultado' => 'procesado', 'persona_id' => $persona->id, 'avance_pct' => '25.00']);

        $inscripcion->refresh();
        $this->assertSame('25.00', (string) $inscripcion->avance_pct);
        $this->assertSame('activo', $inscripcion->estado);
        $this->assertTrue($inscripcion->ultimo_ingreso->equalTo(Carbon::parse('2026-11-25T19:11:31Z')));
        $this->assertTrue($inscripcion->ultimo_avance_en->equalTo(Carbon::parse('2026-11-25T19:11:31Z')));

        $fila = DB::table('modulo_completado')->first();
        $this->assertSame(self::CONTACTO, $fila->id_systeme_contacto);
        $this->assertSame('500', $fila->id_systeme_curso, 'El curso se deduce del módulo local');
        $this->assertSame($inscripcion->id, (int) $fila->inscripcion_id);

        // Segundo módulo, más tarde: 2 de 4 presentes (el módulo retirado no cuenta)
        $this->enviar($this->moduloCompletado(702, '2026-11-26T08:00:00+00:00'))->assertOk()->assertJson(['avance_pct' => '50.00']);
        $this->assertTrue($inscripcion->refresh()->ultimo_ingreso->equalTo(Carbon::parse('2026-11-26T08:00:00Z')));

        // Un evento atrasado no hace retroceder la última actividad
        $this->enviar($this->moduloCompletado(703, '2026-11-24T08:00:00+00:00'))->assertOk()->assertJson(['avance_pct' => '75.00']);
        $this->assertTrue($inscripcion->refresh()->ultimo_ingreso->equalTo(Carbon::parse('2026-11-26T08:00:00Z')));
        $this->assertSame('activo', $inscripcion->estado, 'Nunca se aprueba automáticamente');
    }

    public function test_modulo_completado_envia_la_evaluacion_publicada_una_sola_vez(): void
    {
        Mail::fake();
        $this->programa();
        $persona = $this->persona();
        $modulo701 = (int) DB::table('modulo')->where('id_systeme_modulo', '701')->value('id');
        $modulo702 = (int) DB::table('modulo')->where('id_systeme_modulo', '702')->value('id');
        Cuestionario::create(['modulo_id' => $modulo701, 'titulo' => 'Evaluación 701', 'estado' => 'publicado', 'publicado_en' => now(), 'exigencia_pct' => 60]);
        Cuestionario::create(['modulo_id' => $modulo702, 'titulo' => 'Evaluación 702', 'estado' => 'borrador', 'exigencia_pct' => 60]);

        $this->enviar($this->moduloCompletado(701))->assertOk()->assertJson(['resultado' => 'procesado']);
        Mail::assertSent(EnlaceEvaluacion::class, fn ($m) => $m->hasTo('ana.prueba@ejemplo.test') && $m->intento->persona_id === $persona->id);

        // Reenvío del mismo evento y nuevo «completado» del mismo módulo: no se manda otro correo
        $this->enviar($this->moduloCompletado(701))->assertOk()->assertJson(['resultado' => 'duplicado']);
        $this->enviar($this->moduloCompletado(701, '2026-11-27T10:00:00+00:00'))->assertOk();
        // Cuestionario en borrador: no se envía
        $this->enviar($this->moduloCompletado(702))->assertOk();

        Mail::assertSentCount(1);
        $this->assertSame(1, CuestionarioIntento::count());
    }

    public function test_reenvios_y_modulos_repetidos_no_suman_avance(): void
    {
        $programaId = $this->programa();
        $persona = $this->persona();
        $inscripcion = $this->inscripcion($persona, $programaId);

        $this->enviar($this->moduloCompletado(701))->assertOk()->assertJson(['resultado' => 'procesado']);
        $this->enviar($this->moduloCompletado(701))->assertOk()->assertJson(['resultado' => 'duplicado']);
        // Mismo módulo completado de nuevo en otra fecha: evento distinto, pero el módulo cuenta una vez
        $this->enviar($this->moduloCompletado(701, '2026-11-27T10:00:00+00:00'))->assertOk()->assertJson(['resultado' => 'procesado', 'avance_pct' => '25.00']);

        $this->assertSame(1, DB::table('modulo_completado')->count());
        $this->assertSame(2, DB::table('evento_integracion')->count());
        $this->assertSame('25.00', (string) $inscripcion->refresh()->avance_pct);
    }

    public function test_modulo_de_alumno_desconocido_se_guarda_y_se_aplica_al_vincular_la_matricula(): void
    {
        $programaId = $this->programa();

        $this->enviar($this->moduloCompletado(701))->assertOk()->assertJson(['resultado' => 'procesado']);
        $this->enviar($this->moduloCompletado(702))->assertOk();

        $this->assertSame(2, DB::table('modulo_completado')->whereNull('persona_id')->count());

        // La persona existe sin contacto y se inscribe; luego llega la matrícula de Systeme
        $persona = $this->persona(null);
        $inscripcion = $this->inscripcion($persona, $programaId);

        $this->enviar($this->matricula())->assertOk()->assertJson(['resultado' => 'procesado', 'persona_id' => $persona->id]);

        $this->assertSame(self::CONTACTO, $persona->refresh()->id_systeme_contacto);
        $this->assertSame('alumno_activo', $persona->estado);
        $this->assertSame(0, DB::table('modulo_completado')->whereNull('persona_id')->count());
        $this->assertSame('50.00', (string) $inscripcion->refresh()->avance_pct);
    }

    public function test_respeta_la_lista_de_cursos_configurada(): void
    {
        $this->programa();
        $this->persona();

        config(['services.systeme.webhook_cursos' => ['999']]);
        $this->enviar($this->moduloCompletado(701))->assertOk()->assertJson(['resultado' => 'ignorado']);
        $this->enviar($this->matricula('500'))->assertOk()->assertJson(['resultado' => 'ignorado']);
        // Módulo que no está en Programas: con lista restringida no se puede saber su curso
        $this->enviar($this->moduloCompletado(888))->assertStatus(202)->assertJson(['resultado' => 'pendiente']);

        $this->assertSame(0, DB::table('modulo_completado')->count());
        $this->assertSame(1, DB::table('evento_integracion')->count());

        // Sin lista: se acepta cualquier curso sincronizado en Programas, no otros
        config(['services.systeme.webhook_cursos' => []]);
        $this->enviar($this->matricula('12345'))->assertOk()->assertJson(['resultado' => 'ignorado']);
        $this->enviar($this->moduloCompletado(701))->assertOk()->assertJson(['resultado' => 'procesado']);
    }

    public function test_evento_desconocido_queda_pendiente_sin_datos_personales(): void
    {
        $evento = $this->moduloCompletado(701);
        $evento['type'] = 'lecture.completed';
        $evento['data']['lecture'] = ['id' => 5555, 'name' => 'Lección'];

        $this->enviar($evento)->assertStatus(202)->assertJson(['resultado' => 'pendiente']);
        $this->enviar($evento)->assertStatus(202);

        $registro = DB::table('evento_integracion')->sole();
        $this->assertSame('lecture.completed', $registro->tipo);
        $this->assertSame('pendiente', $registro->estado);

        $guardado = json_decode($registro->payload, true);
        $this->assertSame('5555', $guardado['lecture_id']);
        $this->assertContains('data.contact.email', $guardado['estructura']);
        $this->assertStringNotContainsString('ejemplo.test', $registro->payload);
        $this->assertStringNotContainsString('Ana', $registro->payload);
    }

    public function test_evento_de_modulo_incompleto_responde_422_y_queda_como_error(): void
    {
        $evento = $this->moduloCompletado(701);
        unset($evento['data']['module']);

        $this->enviar($evento)->assertStatus(422);
        $this->assertSame('error', DB::table('evento_integracion')->value('estado'));
    }

    // ── Matrícula (comportamiento anterior conservado) ──

    public function test_matricula_crea_la_persona_y_detecta_conflictos_de_correo(): void
    {
        $this->programa();

        $this->enviar($this->matricula())->assertOk()->assertJson(['resultado' => 'procesado']);
        $persona = Persona::query()->where('id_systeme_contacto', self::CONTACTO)->sole();
        $this->assertSame('alumno_activo', $persona->estado);
        $this->assertSame('systeme.io', $persona->origen_lead);

        $this->enviar($this->matricula())->assertOk()->assertJson(['resultado' => 'duplicado']);

        // Otro contacto de Systeme con el mismo correo: conflicto, sin modificar a la persona
        $this->enviar($this->matricula('500', '900002'))->assertStatus(409);
        $this->assertSame(1, Persona::count());
        $this->assertSame('error', DB::table('evento_integracion')->orderByDesc('id')->value('estado'));
    }
}
