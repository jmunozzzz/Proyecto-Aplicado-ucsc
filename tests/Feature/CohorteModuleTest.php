<?php

namespace Tests\Feature;

use App\Models\Cohorte;
use App\Models\Empresa;
use App\Models\Persona;
use App\Models\Rubro;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Módulo Cohortes: acceso, listado con filtros, alta/edición, bloqueos de empresa y programa por
 * inscripciones o cupos de contrato, límite de cupos, alertas SENCE, estados, eliminación,
 * auditoría y vínculo cupo de contrato → inscripciones. Datos ficticios en SQLite en memoria.
 */
class CohorteModuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquema();
    }

    private function crearEsquema(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->timestamp('email_verified_at')->nullable();
            $t->string('password'); $t->boolean('is_active')->default(false); $t->rememberToken(); $t->timestamps();
        });
        Schema::create('persona', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('nombres'); $t->string('apellidos'); $t->string('email');
            $t->string('tipo_documento')->nullable(); $t->string('numero_documento')->nullable(); $t->string('pais_documento')->nullable();
            $t->string('origen_lead')->default('manual'); $t->string('estado')->default('lead'); $t->dateTime('anonimizada_en')->nullable(); $t->dateTime('bloqueada_en')->nullable();
            $t->dateTime('creado_en')->nullable(); $t->string('telefono')->nullable(); $t->string('id_systeme_contacto')->nullable()->unique();
        });
        Schema::create('usuario', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id')->nullable()->unique();
            $t->string('proveedor_auth'); $t->string('sujeto_auth'); $t->boolean('activo')->default(true);
        });
        Schema::create('usuario_rol', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('usuario_id'); $t->string('rol');
            $t->bigInteger('empresa_id')->nullable(); $t->bigInteger('empresa_scope')->default(0);
        });
        Schema::create('rubro', function (Blueprint $t) { $t->bigInteger('id', true); $t->string('nombre')->unique(); });
        Schema::create('empresa', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('rut')->unique(); $t->string('razon_social'); $t->string('nombre_fantasia')->nullable();
            $t->bigInteger('rubro_id'); $t->string('tamano'); $t->string('region'); $t->string('ciudad');
            $t->string('estado')->default('prospecto'); $t->string('origen')->nullable(); $t->boolean('usa_franquicia_sence')->default(false);
            $t->text('objetivos_y_dolores')->nullable(); $t->longText('etiquetas')->nullable();
            $t->dateTime('fecha_alta', 6)->useCurrent(); $t->string('id_systeme_subcuenta')->nullable()->unique();
        });
        Schema::create('programa', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('nombre'); $t->boolean('activo')->default(true); $t->string('codigo_sence')->nullable();
            $t->string('id_systeme_curso')->nullable();
        });
        Schema::create('modulo', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('programa_id'); $t->string('titulo'); $t->integer('orden');
            $t->string('id_systeme_modulo')->nullable(); $t->boolean('systeme_presente')->nullable();
        });
        // Columnas reales de `cohorte` (esquema base, antes de la migración del módulo)
        Schema::create('cohorte', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('programa_id'); $t->bigInteger('empresa_id')->nullable();
            $t->string('nombre'); $t->date('fecha_inicio'); $t->date('fecha_fin'); $t->string('modalidad')->default('online');
            $t->string('sede_o_enlace', 2048)->nullable(); $t->integer('cupos')->nullable(); $t->string('estado')->default('planificada');
            $t->boolean('contenidos_a_medida')->default(false); $t->string('codigo_sence')->nullable(); $t->string('folio_accion_sence')->nullable();
            $t->decimal('asistencia_minima_pct', 5, 2)->nullable(); $t->string('criterio_asistencia')->nullable();
        });
        Schema::create('inscripcion', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->bigInteger('cohorte_id'); $t->bigInteger('empresa_id')->nullable();
            $t->bigInteger('historial_laboral_id')->nullable(); $t->dateTime('fecha', 6)->useCurrent(); $t->string('via'); $t->string('financiamiento');
            $t->string('estado')->default('inscrito'); $t->decimal('avance_pct', 5, 2)->nullable(); $t->decimal('nota_final', 3, 2)->nullable();
            $t->dateTime('ultimo_ingreso', 6)->nullable(); $t->dateTime('ultimo_avance_en', 6)->nullable();
            $t->string('id_systeme_inscripcion')->nullable()->unique(); $t->bigInteger('consentimiento_id');
            $t->unique(['persona_id', 'cohorte_id']);
        });
        Schema::create('consentimiento', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->string('finalidad'); $t->string('version_texto'); $t->text('texto_aceptado');
            $t->dateTime('otorgado_en', 6); $t->dateTime('revocado_en', 6)->nullable(); $t->string('medio'); $t->string('evidencia_referencia');
        });
        Schema::create('auditoria_acceso', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('origen')->default('usuario'); $t->bigInteger('usuario_id')->nullable(); $t->bigInteger('empresa_id')->nullable();
            $t->string('accion'); $t->string('recurso'); $t->string('registro_id')->nullable(); $t->dateTime('ocurrido_en', 6)->useCurrent();
        });
        foreach (['2026_11_25_000100_create_operacion_systeme_table', '2026_11_25_000200_create_modulo_completado_table', '2026_11_25_000300_add_systeme_tag_to_empresa_table',
                  '2026_11_26_000300_add_base_legal_to_consentimiento_table', '2026_11_27_000100_create_cupo_contrato_table', '2026_11_27_000200_create_licencia_table',
                  '2026_11_27_000300_create_licencia_movimiento_table', '2026_12_01_000100_ajustar_estados_y_codigo_de_cohorte'] as $m) {
            (require database_path("migrations/{$m}.php"))->up();
        }
        Schema::create('contrato', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('empresa_id'); $t->bigInteger('programa_id'); $t->integer('participantes');
            $t->decimal('valor', 14, 2); $t->char('moneda', 3)->default('CLP'); $t->string('etapa'); $t->string('motivo_perdida')->nullable();
            $t->bigInteger('vendedor_id')->nullable(); $t->date('fecha_propuesta'); $t->date('fecha_cierre')->nullable();
        });
        Schema::create('historial_laboral', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->bigInteger('empresa_id');
            $t->string('cargo'); $t->string('area'); $t->string('nivel_jerarquico'); $t->integer('personas_a_cargo');
            $t->bigInteger('jefe_directo_id')->nullable(); $t->string('centro_costo')->nullable();
            $t->date('fecha_inicio'); $t->date('fecha_fin')->nullable();
        });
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

    private function empresa(array $datos = []): Empresa
    {
        return Empresa::query()->create($datos + [
            'rut' => '76086428-5', 'razon_social' => 'Andina Ficticia SpA', 'rubro_id' => Rubro::query()->firstOrCreate(['nombre' => 'Retail'])->id,
            'tamano' => '50-199', 'region' => 'Valparaíso', 'ciudad' => 'Viña del Mar', 'estado' => 'cliente_activo',
        ])->refresh();
    }

    private function programa(string $nombre = 'Evolución Consciente'): int
    {
        return DB::table('programa')->insertGetId(['nombre' => $nombre, 'activo' => true, 'id_systeme_curso' => '500']);
    }

    private function cohorte(int $programa, array $datos = []): Cohorte
    {
        return Cohorte::query()->create($datos + [
            'programa_id' => $programa, 'nombre' => 'Edición Marzo 2027', 'fecha_inicio' => '2027-03-01', 'fecha_fin' => '2027-05-30',
            'modalidad' => 'online', 'cupos' => 10, 'estado' => 'planificada',
        ])->refresh();
    }

    private function formulario(int $programa, array $cambios = []): array
    {
        return $cambios + [
            'programa_id' => $programa, 'empresa_id' => '', 'nombre' => 'Edición Marzo 2027', 'codigo' => 'ec-2027-01',
            'fecha_inicio' => '2027-03-01', 'fecha_fin' => '2027-05-30', 'modalidad' => 'online', 'sede_o_enlace' => '',
            'cupos' => '20', 'contenidos_a_medida' => '0', 'codigo_sence' => '', 'folio_accion_sence' => '',
            'asistencia_minima_pct' => '75', 'criterio_asistencia' => '',
        ];
    }

    private function persona(string $nombre, ?int $empresaConVinculo = null): Persona
    {
        $persona = Persona::query()->create(['nombres' => $nombre, 'apellidos' => 'Ficticia', 'email' => mb_strtolower($nombre) . '@ficticia.test']);
        if ($empresaConVinculo !== null) {
            DB::table('historial_laboral')->insert(['persona_id' => $persona->id, 'empresa_id' => $empresaConVinculo, 'cargo' => 'Analista', 'area' => 'Ventas',
                'nivel_jerarquico' => 'operativo', 'personas_a_cargo' => 0, 'fecha_inicio' => '2024-01-01']);
        }

        return $persona;
    }

    private function inscribir(Cohorte $cohorte, Persona $persona, string $estado = 'inscrito', ?float $avance = null): int
    {
        $consentimiento = DB::table('consentimiento')->insertGetId(['persona_id' => $persona->id, 'finalidad' => 'formacion', 'version_texto' => '1',
            'texto_aceptado' => 'Acepto.', 'otorgado_en' => now(), 'medio' => 'web', 'evidencia_referencia' => 'prueba']);

        return DB::table('inscripcion')->insertGetId(['persona_id' => $persona->id, 'cohorte_id' => $cohorte->id, 'empresa_id' => $cohorte->empresa_id,
            'via' => 'pago_individual', 'financiamiento' => 'particular', 'estado' => $estado, 'avance_pct' => $avance, 'consentimiento_id' => $consentimiento]);
    }

    /** Oportunidad ganada con su cupo de licencias (sin pasar por Systeme.io). */
    private function cupo(Empresa $empresa, int $programa, int $total, ?Cohorte $cohorte = null): int
    {
        $contrato = DB::table('contrato')->insertGetId(['empresa_id' => $empresa->id, 'programa_id' => $programa, 'participantes' => $total,
            'valor' => 1000000, 'etapa' => 'ganada', 'fecha_propuesta' => '2026-11-01', 'fecha_cierre' => '2026-11-20']);

        return DB::table('cupo_contrato')->insertGetId(['contrato_id' => $contrato, 'empresa_id' => $empresa->id, 'programa_id' => $programa,
            'cohorte_id' => $cohorte?->id, 'total' => $total, 'vigencia_desde' => '2026-11-20', 'estado' => 'vigente']);
    }

    private function licencia(int $cupo, Persona $persona, string $estado = 'activa'): int
    {
        return DB::table('licencia')->insertGetId(['cupo_contrato_id' => $cupo, 'persona_id' => $persona->id, 'estado' => $estado,
            'habilitada_en' => now(), 'suspendida_en' => $estado === 'suspendida' ? now() : null, 'motivo' => $estado === 'activa' ? null : 'Prueba']);
    }

    private function auditorias(string $accion, string $recurso): int
    {
        return DB::table('auditoria_acceso')->where('accion', $accion)->where('recurso', $recurso)->count();
    }

    // ── Acceso ──

    public function test_solo_administradores_activos_acceden_al_modulo(): void
    {
        $programa = $this->programa();
        $cohorte = $this->cohorte($programa);

        $this->get(route('cohortes.index'))->assertRedirect(route('login'));

        $facilitador = $this->cuentaConRol(UsuarioRol::ROL_FACILITADOR);
        $this->actingAs($facilitador)->get(route('cohortes.index'))->assertForbidden();
        $this->actingAs($facilitador)->get(route('cohortes.show', $cohorte))->assertForbidden();
        $this->actingAs($facilitador)->post(route('cohortes.store'), $this->formulario($programa))->assertForbidden();
        $this->actingAs($facilitador)->patch(route('cohortes.estado', $cohorte), ['estado' => 'activa'])->assertForbidden();
        $this->actingAs($facilitador)->delete(route('cohortes.destroy', $cohorte))->assertForbidden();
        $this->assertSame(1, Cohorte::count());

        $this->actingAs($this->admin())->get(route('cohortes.index'))
            ->assertOk()->assertSee('Edición Marzo 2027')->assertSee(route('cohortes.create'), false);
    }

    // ── Alta y validaciones ──

    public function test_alta_crea_la_cohorte_planificada_normaliza_el_codigo_y_audita(): void
    {
        $programa = $this->programa();

        $respuesta = $this->actingAs($this->admin())->post(route('cohortes.store'), $this->formulario($programa, ['estado' => 'activa']));

        $cohorte = Cohorte::query()->sole();
        $respuesta->assertRedirect(route('cohortes.show', $cohorte))->assertSessionHas('status')->assertSessionMissing('aviso');
        $this->assertSame(['planificada', 'EC-2027-01', 20, null], [$cohorte->estado, $cohorte->codigo, $cohorte->cupos, $cohorte->empresa_id]);
        $this->assertSame('75.00', $cohorte->asistencia_minima_pct);
        $this->assertSame(1, $this->auditorias('creacion', 'cohorte'));
    }

    public function test_alta_rechaza_fechas_invertidas_cupos_invalidos_y_codigo_duplicado(): void
    {
        $programa = $this->programa();
        $this->cohorte($programa, ['codigo' => 'EC-2027-01']);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('cohortes.store'), $this->formulario($programa, ['codigo' => 'EC-2027-02', 'fecha_fin' => '2027-02-01']))
            ->assertSessionHasErrors(['fecha_fin' => 'El término no puede ser anterior al inicio.']);
        $this->actingAs($admin)->post(route('cohortes.store'), $this->formulario($programa, ['codigo' => 'EC-2027-02', 'cupos' => '0']))
            ->assertSessionHasErrors(['cupos' => 'La cohorte debe tener al menos 1 cupo.']);
        $this->actingAs($admin)->post(route('cohortes.store'), $this->formulario($programa, ['codigo' => ' ec-2027-01 ']))
            ->assertSessionHasErrors(['codigo' => 'Ya existe otra cohorte con este código.']);
        $this->actingAs($admin)->post(route('cohortes.store'), $this->formulario($programa, ['codigo' => '', 'modalidad' => 'satelital', 'programa_id' => '999']))
            ->assertSessionHasErrors(['modalidad', 'programa_id']);

        $this->assertSame(1, Cohorte::count());
    }

    // ── SENCE ──

    public function test_sin_datos_sence_se_crea_en_borrador_con_alerta_y_filtro(): void
    {
        $programa = $this->programa();
        $conSence = $this->empresa(['usa_franquicia_sence' => true]);
        $sinSence = $this->empresa(['rut' => '5126663-3', 'razon_social' => 'Bahía Ficticia Ltda.']);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('cohortes.store'), $this->formulario($programa, ['empresa_id' => $conSence->id, 'codigo_sence' => '1238012345']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('aviso', fn ($m) => str_contains($m, 'falta folio de acción'));
        $pendiente = Cohorte::query()->sole();
        $this->assertSame('planificada', $pendiente->estado);

        $this->actingAs($admin)->get(route('cohortes.show', $pendiente))->assertOk()
            ->assertSee('Pendiente para la franquicia SENCE')
            ->assertSee('Andina Ficticia SpA usa la franquicia SENCE y esta cohorte no tiene folio de acción.')
            ->assertSee('data-sence="alerta"', false);

        // Completa / sin franquicia: no hay alerta
        $completa = $this->cohorte($programa, ['nombre' => 'Edición Completa', 'empresa_id' => $conSence->id, 'codigo_sence' => '1238012345', 'folio_accion_sence' => 'F-99']);
        $this->cohorte($programa, ['nombre' => 'Edición Sin Franquicia', 'empresa_id' => $sinSence->id]);
        $this->actingAs($admin)->get(route('cohortes.show', $completa))->assertDontSee('Pendiente para la franquicia SENCE')->assertSee('Datos completos');

        $this->actingAs($admin)->get(route('cohortes.index', ['sence' => 'alerta']))->assertOk()
            ->assertSee('Edición Marzo 2027')->assertDontSee('Edición Completa')->assertDontSee('Edición Sin Franquicia');
        $this->actingAs($admin)->get(route('cohortes.index'))->assertSeeInOrder(['data-kpi="alerta_sence"', '1'], false);

        // Una cohorte cerrada ya no alerta
        $pendiente->forceFill(['estado' => 'cancelada'])->save();
        $this->actingAs($admin)->get(route('cohortes.index', ['sence' => 'alerta']))->assertSee('Sin cohortes para los filtros seleccionados');
    }

    public function test_iniciar_sin_datos_sence_exige_confirmacion_y_los_cambios_de_estado_se_auditan(): void
    {
        $programa = $this->programa();
        $empresa = $this->empresa(['usa_franquicia_sence' => true]);
        $cohorte = $this->cohorte($programa, ['empresa_id' => $empresa->id]);
        $admin = $this->admin();

        // Transición no permitida
        $this->actingAs($admin)->patch(route('cohortes.estado', $cohorte), ['estado' => 'finalizada'])
            ->assertSessionHasErrors(['estado' => 'Una cohorte planificada no puede pasar a «Finalizada».']);

        $this->actingAs($admin)->get(route('cohortes.show', $cohorte))->assertSee('Iniciar igualmente sin código SENCE ni folio de acción.');
        $this->actingAs($admin)->patch(route('cohortes.estado', $cohorte), ['estado' => 'activa'])
            ->assertSessionHasErrors('confirmar_sin_sence');
        $this->assertSame('planificada', $cohorte->fresh()->estado);

        $this->actingAs($admin)->patch(route('cohortes.estado', $cohorte), ['estado' => 'activa', 'confirmar_sin_sence' => '1'])
            ->assertRedirect(route('cohortes.show', $cohorte))->assertSessionHas('status', 'La cohorte quedó activa.');
        $this->actingAs($admin)->patch(route('cohortes.estado', $cohorte), ['estado' => 'finalizada'])->assertSessionHasNoErrors();
        $this->assertSame('finalizada', $cohorte->fresh()->estado);
        $this->assertSame(2, $this->auditorias('modificacion', 'cohorte.estado'));

        // Con los datos completos no pide confirmación
        $otra = $this->cohorte($programa, ['nombre' => 'Otra', 'empresa_id' => $empresa->id, 'codigo_sence' => '123', 'folio_accion_sence' => 'F-1']);
        $this->actingAs($admin)->patch(route('cohortes.estado', $otra), ['estado' => 'activa'])->assertSessionHasNoErrors();
        $this->assertSame('activa', $otra->fresh()->estado);
    }

    // ── Bloqueos por inscripciones y cupos de contrato ──

    public function test_con_inscripciones_no_se_cambia_la_empresa_ni_el_programa(): void
    {
        $programa = $this->programa();
        $otroPrograma = $this->programa('Liderazgo Consciente');
        $empresa = $this->empresa();
        $otra = $this->empresa(['rut' => '5126663-3', 'razon_social' => 'Bahía Ficticia Ltda.']);
        $cohorte = $this->cohorte($programa, ['empresa_id' => $empresa->id]);
        $this->inscribir($cohorte, $this->persona('Ana'));
        $admin = $this->admin();
        $base = $this->formulario($programa, ['empresa_id' => $empresa->id, 'codigo' => '']);

        $this->actingAs($admin)->get(route('cohortes.edit', $cohorte))->assertOk()
            ->assertSee('id="aviso-bloqueo"', false)
            ->assertSee('La cohorte tiene 1 inscripción: la empresa y el programa ya no se pueden cambiar.');

        $this->actingAs($admin)->patch(route('cohortes.update', $cohorte), ['empresa_id' => $otra->id] + $base)
            ->assertSessionHasErrors(['empresa_id' => 'La cohorte tiene 1 inscripción: no se puede cambiar la empresa.']);
        $this->actingAs($admin)->patch(route('cohortes.update', $cohorte), ['empresa_id' => ''] + $base)
            ->assertSessionHasErrors('empresa_id');
        $this->actingAs($admin)->patch(route('cohortes.update', $cohorte), ['programa_id' => $otroPrograma] + $base)
            ->assertSessionHasErrors(['programa_id' => 'La cohorte tiene 1 inscripción: no se puede cambiar el programa.']);
        $this->assertSame([$programa, $empresa->id], [(int) $cohorte->fresh()->programa_id, (int) $cohorte->fresh()->empresa_id]);
        $this->assertSame(0, $this->auditorias('modificacion', 'cohorte'));

        // El formulario no envía los campos bloqueados (deshabilitados): se conservan y el resto se guarda
        $sinBloqueados = $base;
        unset($sinBloqueados['programa_id'], $sinBloqueados['empresa_id']);
        $this->actingAs($admin)->patch(route('cohortes.update', $cohorte), ['nombre' => 'Edición Marzo 2027 (reprogramada)', 'cupos' => '12'] + $sinBloqueados)
            ->assertSessionHasNoErrors()->assertRedirect(route('cohortes.show', $cohorte));
        $cohorte->refresh();
        $this->assertSame(['Edición Marzo 2027 (reprogramada)', 12, $programa, $empresa->id], [$cohorte->nombre, $cohorte->cupos, (int) $cohorte->programa_id, (int) $cohorte->empresa_id]);
        $this->assertSame(1, $this->auditorias('modificacion', 'cohorte'));
    }

    public function test_con_cupo_de_contrato_no_se_cambia_el_programa_ni_se_elimina(): void
    {
        $programa = $this->programa();
        $otroPrograma = $this->programa('Liderazgo Consciente');
        $empresa = $this->empresa();
        $cohorte = $this->cohorte($programa, ['empresa_id' => $empresa->id]);
        $this->cupo($empresa, $programa, 5, $cohorte);
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('cohortes.update', $cohorte), $this->formulario($otroPrograma, ['empresa_id' => $empresa->id, 'codigo' => '']))
            ->assertSessionHasErrors(['programa_id' => 'La cohorte tiene 1 cupo de contrato: no se puede cambiar el programa.']);

        $this->actingAs($admin)->get(route('cohortes.show', $cohorte))->assertOk()
            ->assertSee('Cupos de contrato asociados')->assertSee('Oportunidad #')
            ->assertSee('No se puede eliminar: tiene 1 cupo de contrato');
        $this->actingAs($admin)->delete(route('cohortes.destroy', $cohorte))
            ->assertRedirect(route('cohortes.show', $cohorte))
            ->assertSessionHasErrors(['eliminar' => 'No se puede eliminar: la cohorte tiene 1 cupo de contrato.']);
        $this->assertNotNull($cohorte->fresh());
        $this->assertSame(0, $this->auditorias('eliminacion', 'cohorte'));
    }

    public function test_sin_vinculos_se_puede_cambiar_todo_y_eliminar(): void
    {
        $programa = $this->programa();
        $otroPrograma = $this->programa('Liderazgo Consciente');
        $empresa = $this->empresa();
        $cohorte = $this->cohorte($programa);
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('cohortes.update', $cohorte), $this->formulario($otroPrograma, ['empresa_id' => $empresa->id, 'codigo' => '']))
            ->assertSessionHasNoErrors();
        $this->assertSame([$otroPrograma, $empresa->id], [(int) $cohorte->fresh()->programa_id, (int) $cohorte->fresh()->empresa_id]);

        $this->actingAs($admin)->delete(route('cohortes.destroy', $cohorte))
            ->assertRedirect(route('cohortes.index'))->assertSessionHas('status', 'Se eliminó la cohorte «Edición Marzo 2027».');
        $this->assertSame(0, Cohorte::count());
        $this->assertSame(1, $this->auditorias('eliminacion', 'cohorte'));
    }

    public function test_con_inscripciones_no_se_elimina(): void
    {
        $cohorte = $this->cohorte($this->programa());
        $this->inscribir($cohorte, $this->persona('Ana'));
        $this->inscribir($cohorte, $this->persona('Luis'), 'retirado');

        $this->actingAs($this->admin())->delete(route('cohortes.destroy', $cohorte))
            ->assertSessionHasErrors(['eliminar' => 'No se puede eliminar: la cohorte tiene 2 inscripciones.']);
        $this->assertNotNull($cohorte->fresh());
    }

    // ── Cupos ──

    public function test_los_cupos_no_bajan_de_las_inscripciones_vigentes_y_licencias_activas(): void
    {
        $programa = $this->programa();
        $empresa = $this->empresa();
        $cohorte = $this->cohorte($programa, ['empresa_id' => $empresa->id]);
        $this->inscribir($cohorte, $this->persona('Ana'), 'activo', 40);
        $this->inscribir($cohorte, $this->persona('Luis'), 'aprobado', 100);
        $this->inscribir($cohorte, $this->persona('Eva'), 'retirado'); // libera su cupo
        // Licencia activa de un cupo vinculado, aún sin inscripción: también ocupa
        $cupo = $this->cupo($empresa, $programa, 3, $cohorte);
        $this->licencia($cupo, $this->persona('Sara', $empresa->id));
        $this->licencia($cupo, $this->persona('Tomás', $empresa->id), 'suspendida'); // no ocupa
        $admin = $this->admin();
        $base = $this->formulario($programa, ['empresa_id' => $empresa->id, 'codigo' => '']);

        $this->actingAs($admin)->patch(route('cohortes.update', $cohorte), ['cupos' => '2'] + $base)
            ->assertSessionHasErrors(['cupos' => 'Hay 3 cupos ocupados (inscripciones vigentes y licencias activas): los cupos no pueden ser menos.']);
        $this->assertSame(10, $cohorte->fresh()->cupos);

        $this->actingAs($admin)->patch(route('cohortes.update', $cohorte), ['cupos' => '3'] + $base)->assertSessionHasNoErrors();
        $this->assertSame(3, $cohorte->fresh()->cupos);

        $this->actingAs($admin)->get(route('cohortes.show', $cohorte))->assertOk()
            ->assertSeeInOrder(['data-metrica="cupos"', '3', 'data-metrica="ocupados"', '3'], false)
            ->assertSee('Incluye 1 licencia activa aún sin inscripción.')
            ->assertSeeInOrder(['data-metrica="disponibles"', '0'], false)
            ->assertSee('70 %') // avance promedio de las vigentes: (40 + 100) / 2
            ->assertSee('Ana Ficticia')->assertSee('Luis Ficticia');

        $this->actingAs($admin)->get(route('cohortes.index'))->assertSee('data-ocupacion="3/3"', false);
    }

    // ── Vinculación con cupos de contrato ──

    public function test_asignar_la_cohorte_al_cupo_inscribe_a_los_colaboradores_con_licencia_activa(): void
    {
        $programa = $this->programa();
        $empresa = $this->empresa();
        $cohorte = $this->cohorte($programa, ['empresa_id' => $empresa->id, 'cupos' => 5]);
        $cupo = $this->cupo($empresa, $programa, 3);
        $ana = $this->persona('Ana', $empresa->id);
        $luis = $this->persona('Luis', $empresa->id);
        $eva = $this->persona('Eva', $empresa->id);
        $licAna = $this->licencia($cupo, $ana);
        $licLuis = $this->licencia($cupo, $luis);
        DB::table('licencia')->where('id', $licLuis)->update(['id_systeme_inscripcion' => '7002']); // ya matriculado en Systeme.io
        $licEva = $this->licencia($cupo, $eva, 'suspendida');
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('empresas.cupos.configurar', [$empresa, $cupo]), ['cohorte_id' => $cohorte->id, 'vigencia_hasta' => '', 'estado' => 'vigente', 'motivo_estado' => ''])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Cupo actualizado. 2 colaboradores con licencia activa quedaron inscritos en la cohorte.');

        $this->assertSame($cohorte->id, (int) DB::table('cupo_contrato')->where('id', $cupo)->value('cohorte_id'));
        $inscripciones = DB::table('inscripcion')->where('cohorte_id', $cohorte->id)->get()->keyBy('persona_id');
        $this->assertEqualsCanonicalizing([$ana->id, $luis->id], $inscripciones->keys()->all());
        $this->assertSame(['nomina_empresa', 'empresa', 'inscrito', $empresa->id], [$inscripciones[$ana->id]->via, $inscripciones[$ana->id]->financiamiento,
            $inscripciones[$ana->id]->estado, (int) $inscripciones[$ana->id]->empresa_id]);
        $this->assertNotNull($inscripciones[$ana->id]->historial_laboral_id);
        $this->assertSame('7002', $inscripciones[$luis->id]->id_systeme_inscripcion);
        $this->assertSame((int) $inscripciones[$ana->id]->id, (int) DB::table('licencia')->where('id', $licAna)->value('inscripcion_id'));
        $this->assertNull(DB::table('licencia')->where('id', $licEva)->value('inscripcion_id'), 'la suspendida se inscribe al reactivarla');

        // La cohorte queda bloqueada y muestra a los inscritos y el cupo
        $this->assertTrue($cohorte->fresh()->tieneVinculos());
        $this->actingAs($admin)->get(route('cohortes.show', $cohorte))->assertOk()
            ->assertSee('Ana Ficticia')->assertSee('Luis Ficticia')->assertDontSee('Eva Ficticia')
            ->assertSee('Andina Ficticia SpA')->assertSeeInOrder(['data-metrica="ocupados"', '2'], false);
    }

    public function test_no_se_asigna_una_cohorte_sin_cupos_suficientes_ni_una_cerrada(): void
    {
        $programa = $this->programa();
        $empresa = $this->empresa();
        $chica = $this->cohorte($programa, ['empresa_id' => $empresa->id, 'nombre' => 'Edición Chica', 'cupos' => 2]);
        $this->inscribir($chica, $this->persona('Otra'));
        $cupo = $this->cupo($empresa, $programa, 3);
        $this->licencia($cupo, $this->persona('Ana', $empresa->id));
        $this->licencia($cupo, $this->persona('Luis', $empresa->id));
        $admin = $this->admin();
        $datos = ['vigencia_hasta' => '', 'estado' => 'vigente', 'motivo_estado' => ''];

        $this->actingAs($admin)->patch(route('empresas.cupos.configurar', [$empresa, $cupo]), ['cohorte_id' => $chica->id] + $datos)
            ->assertSessionHasErrorsIn('licencias', ['licencias' => 'La cohorte «Edición Chica» tiene 1 de 2 cupos disponibles y se necesitan 2: amplía sus cupos o elige otra cohorte.']);
        $this->assertNull(DB::table('cupo_contrato')->where('id', $cupo)->value('cohorte_id'));
        $this->assertSame(1, DB::table('inscripcion')->count());

        $cerrada = $this->cohorte($programa, ['empresa_id' => $empresa->id, 'nombre' => 'Edición Cancelada', 'estado' => 'cancelada']);
        $this->actingAs($admin)->patch(route('empresas.cupos.configurar', [$empresa, $cupo]), ['cohorte_id' => $cerrada->id] + $datos)
            ->assertSessionHasErrorsIn('licencias', ['licencias' => 'La cohorte «Edición Cancelada» está cancelada: asigna otra cohorte al cupo.']);
        $this->assertNull(DB::table('cupo_contrato')->where('id', $cupo)->value('cohorte_id'));
    }

    // ── Listado ──

    public function test_listado_filtra_por_programa_empresa_y_estado(): void
    {
        $evolucion = $this->programa();
        $liderazgo = $this->programa('Liderazgo Consciente');
        $empresa = $this->empresa();
        $this->cohorte($evolucion, ['nombre' => 'Abierta Marzo']);
        $this->cohorte($evolucion, ['nombre' => 'Andina Abril', 'empresa_id' => $empresa->id, 'estado' => 'activa']);
        $this->cohorte($liderazgo, ['nombre' => 'Liderazgo Mayo', 'codigo' => 'LC-05', 'estado' => 'finalizada']);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('cohortes.index', ['programa' => $liderazgo]))
            ->assertSee('Liderazgo Mayo')->assertDontSee('Abierta Marzo')->assertDontSee('Andina Abril');
        $this->actingAs($admin)->get(route('cohortes.index', ['empresa' => 'abierta']))
            ->assertSee('Abierta Marzo')->assertDontSee('Andina Abril');
        $this->actingAs($admin)->get(route('cohortes.index', ['empresa' => $empresa->id]))
            ->assertSee('Andina Abril')->assertDontSee('Abierta Marzo');
        $this->actingAs($admin)->get(route('cohortes.index', ['estado' => 'activa']))
            ->assertSee('Andina Abril')->assertDontSee('Liderazgo Mayo');
        $this->actingAs($admin)->get(route('cohortes.index', ['q' => 'lc-05']))
            ->assertSee('Liderazgo Mayo')->assertDontSee('Andina Abril');
        $this->actingAs($admin)->get(route('cohortes.index', ['sort' => 'estado', 'dir' => 'asc']))
            ->assertSeeInOrder(['Abierta Marzo', 'Andina Abril', 'Liderazgo Mayo']);
    }
}
