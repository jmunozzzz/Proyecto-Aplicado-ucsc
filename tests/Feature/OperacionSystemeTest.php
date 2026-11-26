<?php

namespace Tests\Feature;

use App\Models\OperacionSysteme;
use App\Models\Persona;
use App\Services\Systeme\OperacionesSysteme;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Cola saliente `operacion_systeme`: idempotencia, 429 + Retry-After, errores definitivos,
 * 404 idempotente y vinculación de contacto / etiqueta corporativa. Systeme.io siempre simulado.
 */
class OperacionSystemeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.systeme.api_key' => 'clave-ficticia']);

        Schema::create('persona', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('nombres'); $t->string('apellidos'); $t->string('email');
            $t->string('origen_lead')->default('manual'); $t->string('estado')->default('lead');
            $t->string('id_systeme_contacto')->nullable()->unique();
            $t->dateTime('anonimizada_en')->nullable(); $t->dateTime('bloqueada_en')->nullable();
        });
        Schema::create('usuario', fn (Blueprint $t) => $t->bigInteger('id', true));
        Schema::create('empresa', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('rut'); $t->string('id_systeme_subcuenta')->nullable();
        });
        (require database_path('migrations/2026_11_25_000100_create_operacion_systeme_table.php'))->up();
        (require database_path('migrations/2026_11_25_000300_add_systeme_tag_to_empresa_table.php'))->up();
    }

    private function servicio(): OperacionesSysteme
    {
        return app(OperacionesSysteme::class);
    }

    public function test_matricula_se_ejecuta_una_sola_vez_aunque_se_encole_dos_veces(): void
    {
        Http::fake(['api.systeme.io/api/school/courses/500/enrollments' => Http::response(['id' => 77001], 201)]);

        $a = $this->servicio()->encolar('matricular', ['course_id' => '500', 'contact_id' => '900001'], '900001:500');
        $b = $this->servicio()->encolar('matricular', ['course_id' => '500', 'contact_id' => '900001'], '900001:500');

        $this->assertSame($a->id, $b->id);
        $op = $a->refresh();
        $this->assertSame('completada', $op->estado);
        $this->assertSame(['enrollment_id' => '77001'], $op->respuesta);
        $this->assertSame(1, $op->intentos);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r['contactId'] === 900001 && $r['accessType'] === 'full_access'
            && $r->hasHeader('X-API-Key', 'clave-ficticia'));
    }

    public function test_429_reprograma_con_retry_after_y_luego_completa(): void
    {
        Http::fakeSequence('api.systeme.io/*')
            ->push(['type' => 'rate_limit'], 429, ['Retry-After' => '30'])
            ->push(null, 204);

        $op = $this->servicio()->encolar('dar_de_baja_matricula', ['enrollment_id' => '77001'], 'baja:77001')->refresh();

        $this->assertSame('pendiente', $op->estado);
        $this->assertSame(429, $op->codigo_http);
        $this->assertSame(1, $op->intentos);
        $this->assertEqualsWithDelta(now()->addSeconds(30)->timestamp, $op->disponible_en->timestamp, 3);

        // Antes de tiempo no se ejecuta; después sí
        $this->assertNull($this->servicio()->ejecutar($op->id));
        $this->travel(31)->seconds();
        $op = $this->servicio()->ejecutar($op->id);

        $this->assertSame('completada', $op->estado);
        $this->assertSame(2, $op->intentos);
        Http::assertSentCount(2);
    }

    public function test_error_4xx_falla_sin_reintentar_y_404_en_baja_cuenta_como_hecha(): void
    {
        Http::fake([
            'api.systeme.io/api/school/courses/*' => Http::sequence()
                ->push(['detail' => 'Course not found'], 422)
                ->push(['id' => 1], 201),
            'api.systeme.io/api/school/enrollments/*' => Http::response(['detail' => 'Not found'], 404),
        ]);

        $matricula = $this->servicio()->encolar('matricular', ['course_id' => '1', 'contact_id' => '2'], 'x')->refresh();
        $this->assertSame('fallida', $matricula->estado);
        $this->assertSame(422, $matricula->codigo_http);
        $this->assertStringContainsString('Course not found', $matricula->ultimo_error);
        $this->assertStringNotContainsString('clave-ficticia', $matricula->ultimo_error);

        $baja = $this->servicio()->encolar('dar_de_baja_matricula', ['enrollment_id' => '5'], 'y')->refresh();
        $this->assertSame('completada', $baja->estado);
        $this->assertSame(['ya_no_existia' => true], $baja->respuesta);

        // Reintento manual de la fallida (Systeme.io ya acepta la matrícula)
        $this->servicio()->reintentar($matricula);
        $this->assertSame('completada', $matricula->refresh()->estado);
    }

    public function test_error_5xx_reintenta_con_espera_creciente_hasta_el_maximo(): void
    {
        Http::fake(['api.systeme.io/*' => Http::response(['detail' => 'boom'], 503)]);

        $op = $this->servicio()->encolar('eliminar_contacto', ['contact_id' => '900001'], 'z', ['max_intentos' => 2])->refresh();
        $this->assertSame('pendiente', $op->estado);
        $this->assertEqualsWithDelta(now()->addSeconds(60)->timestamp, $op->disponible_en->timestamp, 3);

        $this->travel(61)->seconds();
        $op = $this->servicio()->ejecutar($op->id);
        $this->assertSame('fallida', $op->estado);
        $this->assertSame(2, $op->intentos);
    }

    public function test_buscar_o_crear_contacto_vincula_la_persona(): void
    {
        $persona = Persona::query()->create(['nombres' => 'Ana', 'apellidos' => 'Prueba', 'email' => 'ana@ejemplo.test', 'origen_lead' => 'manual']);

        Http::fake([
            'api.systeme.io/api/contacts?*' => Http::response(['items' => [], 'hasMore' => false]),
            'api.systeme.io/api/contacts'   => Http::response(['id' => 900123, 'email' => 'ana@ejemplo.test'], 201),
        ]);

        $op = $this->servicio()->encolar('buscar_o_crear_contacto', ['email' => 'ana@ejemplo.test', 'campos' => ['first_name' => 'Ana', 'surname' => 'Prueba']], 'ana@ejemplo.test', ['persona_id' => $persona->id])->refresh();

        $this->assertSame('completada', $op->estado);
        $this->assertSame(['contact_id' => '900123', 'creado' => true], $op->respuesta);
        $this->assertSame('900123', $persona->refresh()->id_systeme_contacto);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['fields'][0] === ['slug' => 'first_name', 'value' => 'Ana']);
    }

    public function test_crear_etiqueta_reutiliza_la_existente_y_vincula_la_empresa(): void
    {
        $empresaId = DB::table('empresa')->insertGetId(['rut' => '76086428-5']);
        Http::fake(['api.systeme.io/api/tags?*' => Http::response(['items' => [['id' => 4321, 'name' => 'empresa-76086428-5']], 'hasMore' => false])]);

        $op = $this->servicio()->encolar('crear_etiqueta', ['nombre' => 'empresa-76086428-5', 'vincular_empresa' => true], 'empresa:' . $empresaId, ['empresa_id' => $empresaId])->refresh();

        $this->assertSame(['tag_id' => '4321', 'creada' => false], $op->respuesta);
        $empresa = DB::table('empresa')->find($empresaId);
        $this->assertSame('4321', $empresa->systeme_tag_id);
        $this->assertSame('empresa-76086428-5', $empresa->systeme_tag_nombre);
        Http::assertSentCount(1); // no creó una etiqueta duplicada
    }

    public function test_comando_despacha_vencidas_y_rescata_interrumpidas(): void
    {
        Http::fake(['api.systeme.io/*' => Http::response(null, 204)]);

        $op = OperacionSysteme::query()->create([
            'tipo' => 'quitar_etiqueta', 'estado' => 'en_proceso', 'clave_idempotencia' => 'quitar_etiqueta:k',
            'payload' => ['contact_id' => '1', 'tag_id' => '2'], 'intentos' => 1, 'disponible_en' => now(),
        ]);
        DB::table('operacion_systeme')->where('id', $op->id)->update(['actualizada_en' => now()->subMinutes(15)]);

        $this->artisan('systeme:procesar-operaciones')->assertSuccessful();

        $this->assertSame('completada', $op->refresh()->estado);
    }
}
