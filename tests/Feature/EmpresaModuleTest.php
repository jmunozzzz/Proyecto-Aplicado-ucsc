<?php

namespace Tests\Feature;

use App\Models\ContactoEmpresa;
use App\Models\Contrato;
use App\Models\Empresa;
use App\Models\HistorialLaboral;
use App\Models\KpiEmpresa;
use App\Models\OperacionSysteme;
use App\Models\Persona;
use App\Models\ReporteProgramado;
use App\Models\Rubro;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Módulo Empresas: directorio, ficha, alta/edición, eliminación, contactos, oportunidades,
 * indicadores de impacto y vínculo de personas. Datos ficticios en SQLite en memoria.
 */
class EmpresaModuleTest extends TestCase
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
            $t->string('tipo_documento')->nullable(); $t->string('numero_documento')->nullable(); $t->string('pais_documento')->nullable(); $t->string('origen_lead')->default('manual'); $t->string('estado')->default('lead'); $t->dateTime('anonimizada_en')->nullable(); $t->dateTime('bloqueada_en')->nullable();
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
        Schema::create('contacto_empresa', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('empresa_id'); $t->string('nombre'); $t->string('cargo');
            $t->string('email'); $t->string('telefono'); $t->boolean('activo')->default(true);
            $t->unique(['empresa_id', 'email']);
        });
        Schema::create('programa', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->string('nombre'); $t->boolean('activo')->default(true); $t->string('codigo_sence')->nullable();
            $t->string('id_systeme_curso')->nullable();
        });
        Schema::create('modulo', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('programa_id'); $t->string('titulo'); $t->integer('orden');
            $t->string('id_systeme_modulo')->nullable(); $t->boolean('systeme_presente')->nullable();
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
        Schema::create('cohorte', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('programa_id'); $t->bigInteger('empresa_id')->nullable();
            $t->string('nombre'); $t->date('fecha_inicio')->nullable(); $t->string('estado')->default('planificada');
            $t->string('codigo_sence')->nullable(); $t->string('folio_accion_sence')->nullable();
        });
        Schema::create('contacto_rol', function (Blueprint $t) {
            $t->bigInteger('contacto_id'); $t->string('rol'); $t->primary(['contacto_id', 'rol']);
        });
        Schema::create('reporte_programado', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('empresa_id'); $t->string('nombre'); $t->string('tipo'); $t->string('frecuencia');
            $t->string('zona_horaria')->default('America/Santiago'); $t->dateTime('proxima_ejecucion', 6)->nullable(); $t->boolean('activo')->default(false);
        });
        Schema::create('reporte_destinatario', function (Blueprint $t) {
            $t->bigInteger('reporte_id'); $t->bigInteger('contacto_id'); $t->bigInteger('empresa_id'); $t->primary(['reporte_id', 'contacto_id']);
        });
        Schema::create('auditoria_acceso', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('usuario_id'); $t->bigInteger('empresa_id')->nullable(); $t->string('accion');
            $t->string('recurso'); $t->string('registro_id')->nullable(); $t->dateTime('ocurrido_en', 6)->useCurrent();
        });
        // Tablas y columnas de las fases 0 y 1, con sus migraciones reales
        (require database_path('migrations/2026_11_25_000100_create_operacion_systeme_table.php'))->up();
        (require database_path('migrations/2026_11_25_000300_add_systeme_tag_to_empresa_table.php'))->up();
        foreach (['2026_11_25_000200_create_modulo_completado_table', '2026_11_26_000300_add_base_legal_to_consentimiento_table', '2026_11_27_000100_create_cupo_contrato_table', '2026_11_27_000200_create_licencia_table', '2026_11_27_000300_create_licencia_movimiento_table', '2026_11_28_000100_create_carga_nomina_table', '2026_11_28_000200_create_carga_nomina_fila_table', '2026_11_30_000300_create_reporte_envio_table'] as $m) {
            (require database_path("migrations/{$m}.php"))->up();
        }
        Schema::create('contrato', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('empresa_id'); $t->bigInteger('programa_id'); $t->integer('participantes');
            $t->decimal('valor', 14, 2); $t->char('moneda', 3)->default('CLP'); $t->string('etapa'); $t->string('motivo_perdida')->nullable();
            $t->bigInteger('vendedor_id')->nullable(); $t->date('fecha_propuesta'); $t->date('fecha_cierre')->nullable();
        });
        Schema::create('kpi_empresa', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('empresa_id'); $t->bigInteger('cohorte_id')->nullable();
            $t->string('indicador'); $t->string('unidad'); $t->decimal('valor_antes', 18, 4); $t->date('fecha_antes');
            $t->decimal('valor_despues', 18, 4)->nullable(); $t->date('fecha_despues')->nullable();
            $t->decimal('beneficio_monetario', 18, 2)->nullable(); $t->decimal('costo_intervencion', 18, 2)->nullable();
            $t->char('moneda', 3)->nullable(); $t->text('metodologia')->nullable();
        });
        Schema::create('historial_laboral', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_id'); $t->bigInteger('empresa_id');
            $t->string('cargo'); $t->string('area'); $t->string('nivel_jerarquico'); $t->integer('personas_a_cargo');
            $t->bigInteger('jefe_directo_id')->nullable(); $t->string('centro_costo')->nullable();
            $t->date('fecha_inicio'); $t->date('fecha_fin')->nullable();
        });
    }

    // ── Ayudantes ──

    private function cuentaConRol(?string $rol, bool $activa = true): User
    {
        $user = User::factory()->create(['is_active' => $activa]);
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
        $rubroId = $datos['rubro_id'] ?? Rubro::query()->firstOrCreate(['nombre' => 'Retail'])->id;

        return Empresa::query()->create($datos + [
            'rut' => '76086428-5', 'razon_social' => 'Comercial Ficticia SpA', 'rubro_id' => $rubroId,
            'tamano' => '50-199', 'region' => 'Valparaíso', 'ciudad' => 'Viña del Mar', 'estado' => 'prospecto',
        ])->refresh();
    }

    private function datosFormulario(array $cambios = []): array
    {
        return $cambios + [
            'rut' => '12.345.678-5', 'razon_social' => 'Servicios Ficticios Ltda.', 'nombre_fantasia' => '',
            'rubro_id' => Rubro::query()->firstOrCreate(['nombre' => 'Retail'])->id, 'rubro_nuevo' => '',
            'tamano' => '1-49', 'region' => 'Ñuble', 'ciudad' => 'Chillán', 'estado' => 'cliente_activo',
            'origen' => 'Evento', 'usa_franquicia_sence' => '0', 'objetivos_y_dolores' => '', 'etiquetas' => '',
        ];
    }

    // ── Acceso ──

    public function test_solo_administradores_activos_acceden_al_modulo(): void
    {
        $this->get(route('empresas.index'))->assertRedirect(route('login'));

        $this->actingAs($this->cuentaConRol(UsuarioRol::ROL_FACILITADOR))->get(route('empresas.index'))->assertForbidden();
        $this->actingAs($this->cuentaConRol(null))->get(route('empresas.create'))->assertForbidden();
        $this->actingAs($this->cuentaConRol(UsuarioRol::ROL_FACILITADOR))->post(route('empresas.store'), $this->datosFormulario())->assertForbidden();
        $this->assertSame(0, Empresa::count());

        $this->actingAs($this->admin())->get(route('empresas.index'))
            ->assertOk()
            ->assertSee('Aún no hay empresas registradas')
            ->assertSee(route('empresas.index'), false);
    }

    // ── Listado ──

    public function test_listado_busca_por_rut_con_puntos_filtra_y_ordena_por_tramo(): void
    {
        $andina = $this->empresa(['rut' => '76086428-5', 'razon_social' => 'Andina Ficticia', 'tamano' => '1000+', 'estado' => 'cliente_activo']);
        $this->empresa(['rut' => '5126663-3', 'razon_social' => 'Bahía Ficticia', 'tamano' => '1-49']);
        $this->empresa(['rut' => '11111111-1', 'razon_social' => 'Cumbre Ficticia', 'tamano' => '200-999', 'estado' => 'ex_cliente']);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('empresas.index', ['q' => '76.086.428']))
            ->assertOk()->assertSee('Andina Ficticia')->assertDontSee('Bahía Ficticia');

        $this->actingAs($admin)->get(route('empresas.index', ['estado' => 'ex_cliente']))
            ->assertSee('Cumbre Ficticia')->assertDontSee('Andina Ficticia');

        // Orden por tramo de menor a mayor (no alfabético: 1000+ va al final)
        $this->actingAs($admin)->get(route('empresas.index', ['sort' => 'tamano', 'dir' => 'asc']))
            ->assertSeeInOrder(['Bahía Ficticia', 'Cumbre Ficticia', 'Andina Ficticia']);

        $this->actingAs($admin)->get(route('empresas.index', ['q' => 'zzz']))
            ->assertSee('Sin empresas para los filtros seleccionados');

        $this->actingAs($admin)->get(route('empresas.show', $andina))
            ->assertOk()->assertSee('76.086.428-5')->assertSee('Cliente activo');
    }

    // ── Alta y edición ──

    public function test_alta_normaliza_rut_reutiliza_rubro_y_deduplica_etiquetas(): void
    {
        Rubro::query()->create(['nombre' => 'Tecnología']);

        $respuesta = $this->actingAs($this->admin())->post(route('empresas.store'), $this->datosFormulario([
            'rubro_id' => '', 'rubro_nuevo' => '  tecnología ', 'usa_franquicia_sence' => '1',
            'etiquetas' => 'Liderazgo, liderazgo , 2027,',
        ]));

        $empresa = Empresa::query()->sole();
        $respuesta->assertRedirect(route('empresas.show', $empresa))->assertSessionHas('status');
        $this->assertSame('12345678-5', $empresa->rut);
        $this->assertSame('Tecnología', $empresa->rubro->nombre);
        $this->assertSame(1, Rubro::query()->where('nombre', 'like', 'tecnolog%')->count());
        $this->assertSame(['Liderazgo', '2027'], $empresa->etiquetas);
        $this->assertTrue($empresa->usa_franquicia_sence);
        $this->assertNull($empresa->nombre_fantasia);
    }

    public function test_alta_rechaza_rut_invalido_duplicado_y_campos_faltantes(): void
    {
        $this->empresa(['rut' => '76086428-5']);
        $admin = $this->admin();

        $this->actingAs($admin)->from(route('empresas.create'))
            ->post(route('empresas.store'), $this->datosFormulario(['rut' => '76.086.428-K']))
            ->assertRedirect(route('empresas.create'))
            ->assertSessionHasErrors(['rut' => 'El dígito verificador del RUT no es válido.']);

        $this->actingAs($admin)->post(route('empresas.store'), $this->datosFormulario(['rut' => '76.086.428-5']))
            ->assertSessionHasErrors(['rut' => 'Ya existe una empresa registrada con este RUT.']);

        $this->actingAs($admin)->post(route('empresas.store'), $this->datosFormulario(['rubro_id' => '', 'tamano' => '', 'region' => '', 'ciudad' => '']))
            ->assertSessionHasErrors(['rubro_id', 'tamano', 'region', 'ciudad']);

        $this->actingAs($admin)->post(route('empresas.store'), $this->datosFormulario(['tamano' => '10-20', 'estado' => 'activo']))
            ->assertSessionHasErrors(['tamano', 'estado']);

        $this->assertSame(1, Empresa::count());
    }

    public function test_edicion_actualiza_y_permite_conservar_el_propio_rut(): void
    {
        $empresa = $this->empresa(['etiquetas' => ['uno']]);

        $this->actingAs($this->admin())->patch(route('empresas.update', $empresa), $this->datosFormulario([
            'rut' => '76.086.428-5', 'razon_social' => 'Nombre Nuevo SpA', 'estado' => 'ex_cliente', 'etiquetas' => '',
        ]))->assertRedirect(route('empresas.show', $empresa));

        $empresa->refresh();
        $this->assertSame('Nombre Nuevo SpA', $empresa->razon_social);
        $this->assertSame('ex_cliente', $empresa->estado);
        $this->assertNull($empresa->etiquetas);
    }

    // ── Eliminación ──

    public function test_solo_elimina_empresas_sin_registros_asociados(): void
    {
        $conContacto = $this->empresa(['rut' => '76086428-5']);
        ContactoEmpresa::create(['empresa_id' => $conContacto->id, 'nombre' => 'Ana Ficticia', 'cargo' => 'Gerenta', 'email' => 'ana@ficticia.test', 'telefono' => '+56 9 1111 1111']);
        $libre = $this->empresa(['rut' => '5126663-3', 'razon_social' => 'Sin Vínculos SpA']);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('empresas.show', $conContacto))->assertSee('No se puede eliminar porque tiene')->assertSee('1 contacto.');
        $this->actingAs($admin)->delete(route('empresas.destroy', $conContacto))
            ->assertRedirect(route('empresas.show', $conContacto))
            ->assertSessionHasErrors('eliminar');
        $this->assertNotNull($conContacto->fresh());

        $this->actingAs($admin)->delete(route('empresas.destroy', $libre))
            ->assertRedirect(route('empresas.index'))->assertSessionHas('status');
        $this->assertNull($libre->fresh());
    }

    // ── Contactos ──

    public function test_contactos_alta_correo_unico_por_empresa_y_desactivacion(): void
    {
        $empresa = $this->empresa();
        $otra = $this->empresa(['rut' => '5126663-3']);
        $admin = $this->admin();
        $contacto = ['nombre' => 'Ana Ficticia', 'cargo' => 'Gerenta de Personas', 'email' => ' ANA@Ficticia.test ', 'telefono' => '+56 9 1234 5678'];

        $this->actingAs($admin)->post(route('empresas.contactos.store', $empresa), $contacto)->assertSessionHasNoErrors();
        $guardado = ContactoEmpresa::query()->sole();
        $this->assertSame('ana@ficticia.test', $guardado->email);
        $this->assertTrue($guardado->activo);

        // Mismo correo en la misma empresa: error en la bolsa del formulario rápido
        $this->actingAs($admin)->post(route('empresas.contactos.store', $empresa), $contacto)
            ->assertSessionHasErrorsIn('contacto', ['email' => 'Esta empresa ya tiene un contacto con ese correo.']);
        // En otra empresa sí se permite
        $this->actingAs($admin)->post(route('empresas.contactos.store', $otra), $contacto)->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('empresas.contactos.store', $empresa), ['nombre' => 'X', 'cargo' => 'Y', 'email' => 'no-correo', 'telefono' => 'abc'])
            ->assertSessionHasErrorsIn('contacto', ['email', 'telefono']);

        $this->actingAs($admin)->patch(route('empresas.contactos.update', [$empresa, $guardado]), $contacto + ['activo' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($guardado->fresh()->activo);

        // Un contacto no se edita a través de otra empresa
        $this->actingAs($admin)->get(route('empresas.contactos.edit', [$otra, $guardado]))->assertNotFound();

        $this->actingAs($admin)->get(route('empresas.show', $empresa))->assertSee('Ana Ficticia')->assertSee('Inactivo');
    }

    // ── Oportunidades ──

    public function test_oportunidades_normalizan_valor_asignan_responsable_y_validan_cierre(): void
    {
        $empresa = $this->empresa();
        $programa = DB::table('programa')->insertGetId(['nombre' => 'Liderazgo Consciente', 'activo' => true]);
        $admin = $this->admin();
        $base = ['programa_id' => $programa, 'participantes' => '12', 'valor' => '4.500.000', 'moneda' => 'clp',
                 'etapa' => 'propuesta', 'motivo_perdida' => '', 'fecha_propuesta' => '2026-11-02', 'fecha_cierre' => '2026-11-20'];

        $this->actingAs($admin)->post(route('empresas.oportunidades.store', $empresa), $base)->assertSessionHasNoErrors();
        $oportunidad = Contrato::query()->sole();
        $this->assertSame('4500000.00', $oportunidad->valor);
        $this->assertSame('CLP', $oportunidad->moneda);
        $this->assertNull($oportunidad->fecha_cierre, 'una oportunidad abierta no guarda fecha de cierre');
        $this->assertSame(Usuario::query()->where('sujeto_auth', (string) $admin->id)->value('id'), $oportunidad->vendedor_id);

        // Perdida sin motivo ni fecha de cierre
        $this->actingAs($admin)->patch(route('empresas.oportunidades.update', [$empresa, $oportunidad]), ['etapa' => 'perdida', 'fecha_cierre' => ''] + $base)
            ->assertSessionHasErrors(['motivo_perdida', 'fecha_cierre']);
        // Cierre anterior a la propuesta
        $this->actingAs($admin)->patch(route('empresas.oportunidades.update', [$empresa, $oportunidad]), ['etapa' => 'ganada', 'fecha_cierre' => '2026-10-01'] + $base)
            ->assertSessionHasErrors(['fecha_cierre' => 'La fecha de cierre no puede ser anterior a la propuesta.']);

        // Una oportunidad no se edita desde la ficha de otra empresa
        $otra = $this->empresa(['rut' => '5126663-3', 'razon_social' => 'Otra Ficticia']);
        $this->actingAs($admin)->get(route('empresas.oportunidades.edit', [$otra, $oportunidad]))->assertNotFound();
        $this->actingAs($admin)->patch(route('empresas.oportunidades.update', [$otra, $oportunidad]), ['etapa' => 'ganada'] + $base)->assertNotFound();
        $this->assertSame('propuesta', $oportunidad->fresh()->etapa);

        $this->actingAs($admin)->patch(route('empresas.oportunidades.update', [$empresa, $oportunidad]), ['etapa' => 'ganada'] + $base)->assertSessionHasNoErrors();
        $this->assertSame('ganada', $oportunidad->fresh()->etapa);
        $this->assertSame('2026-11-20', $oportunidad->fresh()->fecha_cierre->format('Y-m-d'));

        // Segunda oportunidad en otra moneda: el resumen no mezcla monedas
        $this->actingAs($admin)->post(route('empresas.oportunidades.store', $empresa), ['valor' => '1.250,50', 'moneda' => 'USD', 'etapa' => 'negociacion'] + $base)
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('empresas.show', $empresa))
            ->assertOk()
            ->assertSee('data-embudo="CLP"', false)->assertSee('data-embudo="USD"', false)
            ->assertSee('4.500.000 CLP')->assertSee('1.250,50 USD')
            ->assertSee('Liderazgo Consciente');
    }

    public function test_un_contrato_con_pagos_muestra_su_saldo_y_no_cambia_de_moneda_ni_etapa(): void
    {
        Schema::create('venta', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('persona_pagadora_id')->nullable(); $t->bigInteger('empresa_pagadora_id')->nullable();
            $t->bigInteger('contrato_id')->nullable(); $t->bigInteger('vendedor_id')->nullable(); $t->dateTime('fecha', 6);
            $t->char('moneda', 3)->default('CLP'); $t->string('canal'); $t->string('id_systeme_pedido')->nullable();
        });
        Schema::create('venta_detalle', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('venta_id'); $t->bigInteger('programa_id'); $t->bigInteger('inscripcion_id')->nullable();
            $t->text('descripcion'); $t->integer('cantidad'); $t->decimal('precio_unitario', 14, 2); $t->decimal('descuento', 14, 2)->default(0);
        });
        Schema::create('pago', function (Blueprint $t) {
            $t->bigInteger('id', true); $t->bigInteger('venta_id'); $t->decimal('monto', 14, 2); $t->char('moneda', 3);
            $t->string('medio'); $t->string('proveedor'); $t->string('id_transaccion'); $t->string('estado');
            $t->dateTime('fecha', 6); $t->decimal('comision', 14, 2)->default(0);
        });
        (require database_path('migrations/2026_12_16_000100_create_pago_manual_table.php'))->up();

        $empresa = $this->empresa();
        $programa = DB::table('programa')->insertGetId(['nombre' => 'Liderazgo Consciente', 'activo' => true]);
        $admin = $this->admin();
        $base = ['programa_id' => $programa, 'participantes' => '12', 'valor' => '4.500.000', 'moneda' => 'CLP',
                 'etapa' => 'ganada', 'motivo_perdida' => '', 'fecha_propuesta' => '2026-11-02', 'fecha_cierre' => '2026-11-20'];
        $this->actingAs($admin)->post(route('empresas.oportunidades.store', $empresa), $base)->assertSessionHasNoErrors();
        $contrato = Contrato::query()->sole();

        $this->actingAs($admin)->get(route('empresas.show', $empresa))->assertSee('Registrar pago')->assertSee('Pagado 0 CLP')->assertSee('saldo 4.500.000 CLP');

        $this->actingAs($admin)->post(route('pagos.store', $contrato->id), ['monto' => '1.500.000', 'fecha' => '2026-12-01', 'medio' => 'transferencia'])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('empresas.show', $empresa))
            ->assertSee('data-cobro="' . $contrato->id . '"', false)->assertSee('Pagado 1.500.000 CLP')->assertSee('saldo 3.000.000 CLP');

        $this->actingAs($admin)->patch(route('empresas.oportunidades.update', [$empresa, $contrato]), ['moneda' => 'USD'] + $base)->assertSessionHasErrors('moneda');
        $this->actingAs($admin)->patch(route('empresas.oportunidades.update', [$empresa, $contrato]), ['etapa' => 'negociacion', 'fecha_cierre' => ''] + $base)->assertSessionHasErrors('etapa');
        $this->assertSame(['CLP', 'ganada'], [$contrato->fresh()->moneda, $contrato->fresh()->etapa]);

        // Cambiar el valor sí se puede (el saldo se recalcula)
        $this->actingAs($admin)->patch(route('empresas.oportunidades.update', [$empresa, $contrato]), ['valor' => '5.000.000'] + $base)->assertSessionHasNoErrors();
    }

    // ── Indicadores ──

    public function test_indicadores_validan_pares_antes_despues_y_calculan_variacion_y_retorno(): void
    {
        $empresa = $this->empresa();
        $admin = $this->admin();
        $base = ['indicador' => 'Rotación de jefaturas', 'unidad' => '%', 'cohorte_id' => '', 'valor_antes' => '20',
                 'fecha_antes' => '2026-01-15', 'valor_despues' => '', 'fecha_despues' => '', 'beneficio_monetario' => '',
                 'costo_intervencion' => '', 'moneda' => '', 'metodologia' => ''];

        // Valor final sin fecha, costo sin moneda y costo cero
        $this->actingAs($admin)->post(route('empresas.indicadores.store', $empresa), ['valor_despues' => '15', 'costo_intervencion' => '0'] + $base)
            ->assertSessionHasErrors(['fecha_despues', 'costo_intervencion', 'moneda']);

        $this->actingAs($admin)->post(route('empresas.indicadores.store', $empresa), [
            'valor_despues' => '15', 'fecha_despues' => '2026-07-15',
            'beneficio_monetario' => '30.000.000', 'costo_intervencion' => '12.000.000', 'moneda' => 'clp',
        ] + $base)->assertSessionHasNoErrors();

        $kpi = KpiEmpresa::query()->sole();
        $this->assertEqualsWithDelta(-25.0, $kpi->variacionPorcentual(), 0.0001);
        $this->assertEqualsWithDelta(150.0, $kpi->roiPorcentual(), 0.0001);
        $this->assertSame('CLP', $kpi->moneda);

        $this->actingAs($admin)->get(route('empresas.show', $empresa))
            ->assertSee('Rotación de jefaturas')->assertSee('-25,0 %')->assertSee('+150,0 %')->assertSee('30.000.000 CLP');

        // Un indicador no se edita ni se elimina desde la ficha de otra empresa
        $otra = $this->empresa(['rut' => '5126663-3', 'razon_social' => 'Otra Ficticia']);
        $this->actingAs($admin)->get(route('empresas.indicadores.edit', [$otra, $kpi]))->assertNotFound();
        $this->actingAs($admin)->patch(route('empresas.indicadores.update', [$otra, $kpi]), ['indicador' => 'Cambiado'] + $base)->assertNotFound();
        $this->actingAs($admin)->delete(route('empresas.indicadores.destroy', [$otra, $kpi]))->assertNotFound();
        $this->assertSame('Rotación de jefaturas', $kpi->fresh()->indicador);

        // Sin montos, la moneda no se guarda
        $this->actingAs($admin)->patch(route('empresas.indicadores.update', [$empresa, $kpi]), ['moneda' => 'USD'] + $base)->assertSessionHasNoErrors();
        $this->assertNull($kpi->fresh()->moneda);
        $this->assertNull($kpi->fresh()->variacionPorcentual());

        $this->actingAs($admin)->delete(route('empresas.indicadores.destroy', [$empresa, $kpi]))->assertSessionHas('status');
        $this->assertSame(0, KpiEmpresa::count());
    }

    // ── Personas vinculadas ──

    public function test_vincula_personas_buscando_por_nombre_completo_y_evita_dos_vinculos_vigentes(): void
    {
        $empresa = $this->empresa();
        $persona = Persona::query()->create(['nombres' => 'Valentina', 'apellidos' => 'Rojas Ficticia', 'email' => 'valentina@ficticia.test']);
        Persona::query()->create(['nombres' => 'Valentina', 'apellidos' => 'Soto Ficticia', 'email' => 'vsoto@ficticia.test']);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('empresas.personas.create', [$empresa, 'q' => 'Valentina Rojas']))
            ->assertOk()->assertSee('Rojas Ficticia')->assertDontSee('Soto Ficticia');

        $this->actingAs($admin)->get(route('empresas.personas.create', [$empresa, 'persona' => $persona->id]))
            ->assertOk()->assertSee('2. Cargo en la empresa');

        $vinculo = ['persona_id' => $persona->id, 'cargo' => 'Jefa de Personas', 'area' => 'RR.HH.', 'nivel_jerarquico' => 'jefatura',
                    'personas_a_cargo' => '6', 'centro_costo' => '', 'fecha_inicio' => '2024-03-01', 'fecha_fin' => ''];
        $this->actingAs($admin)->post(route('empresas.personas.store', $empresa), $vinculo)->assertSessionHasNoErrors();
        $creado = HistorialLaboral::query()->sole();

        // Segundo vínculo vigente para la misma persona
        $this->actingAs($admin)->post(route('empresas.personas.store', $empresa), $vinculo)->assertSessionHasErrors('fecha_fin');
        $this->actingAs($admin)->post(route('empresas.personas.store', $empresa), ['nivel_jerarquico' => 'director', 'personas_a_cargo' => '-1'] + $vinculo)
            ->assertSessionHasErrors(['nivel_jerarquico', 'personas_a_cargo']);

        // Un vínculo laboral no se edita desde la ficha de otra empresa
        $otra = $this->empresa(['rut' => '5126663-3', 'razon_social' => 'Otra Ficticia']);
        $this->actingAs($admin)->get(route('empresas.personas.edit', [$otra, $creado]))->assertNotFound();
        $this->actingAs($admin)->patch(route('empresas.personas.update', [$otra, $creado]), ['fecha_fin' => '2026-06-30'] + $vinculo)->assertNotFound();
        $this->assertNull($creado->fresh()->fecha_fin);

        // Cerrar el vínculo con fecha de término
        $this->actingAs($admin)->patch(route('empresas.personas.update', [$empresa, $creado]), ['fecha_fin' => '2026-06-30'] + $vinculo)->assertSessionHasNoErrors();
        $this->assertSame('2026-06-30', $creado->fresh()->fecha_fin->format('Y-m-d'));

        $this->actingAs($admin)->get(route('empresas.show', $empresa))->assertSee('Valentina Rojas Ficticia')->assertSee('0 vigentes · 1 anterior');
    }

    // ── Fase 1: exportación, embudo global, roles, reportes, Systeme.io y alertas SENCE ──

    public function test_exporta_el_listado_filtrado_en_csv_para_excel_y_lo_audita(): void
    {
        $this->empresa(['rut' => '76086428-5', 'razon_social' => '=Andina Ficticia', 'estado' => 'cliente_activo', 'etiquetas' => ['Liderazgo', 'SENCE']]);
        $this->empresa(['rut' => '5126663-3', 'razon_social' => 'Bahía Ficticia']);

        $this->actingAs($this->cuentaConRol(UsuarioRol::ROL_FACILITADOR))->get(route('empresas.exportar'))->assertForbidden();

        $admin = $this->admin();
        $respuesta = $this->actingAs($admin)->get(route('empresas.exportar', ['estado' => 'cliente_activo']));
        $respuesta->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('attachment; filename=empresas-', $respuesta->headers->get('Content-Disposition'));

        $csv = $respuesta->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv, 'BOM para que Excel reconozca UTF-8');
        $lineas = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));
        $this->assertCount(2, $lineas, 'encabezado + 1 empresa filtrada');
        $this->assertStringStartsWith('RUT;"Razón social";', $lineas[0]);
        $this->assertStringContainsString("76.086.428-5;\"'=Andina Ficticia\";", $lineas[1], 'una celda que empieza con = no se interpreta como fórmula');
        $this->assertStringContainsString('"Liderazgo, SENCE"', $lineas[1]);
        $this->assertStringNotContainsString('Bahía', $csv);

        $auditoria = DB::table('auditoria_acceso')->sole();
        $this->assertSame('exportacion', $auditoria->accion);
        $this->assertSame('empresa.listado', $auditoria->recurso);
        $this->assertSame('filas:1', $auditoria->registro_id);
        $this->assertSame(Usuario::query()->where('sujeto_auth', (string) $admin->id)->value('id'), (int) $auditoria->usuario_id);
    }

    public function test_embudo_global_suma_por_moneda_sin_mezclarlas(): void
    {
        $a = $this->empresa(['rut' => '76086428-5']);
        $b = $this->empresa(['rut' => '5126663-3', 'razon_social' => 'Bahía Ficticia']);
        $programa = DB::table('programa')->insertGetId(['nombre' => 'Liderazgo', 'activo' => true]);
        $base = ['programa_id' => $programa, 'participantes' => 10, 'fecha_propuesta' => '2026-11-01'];
        foreach ([[$a, 1000000, 'CLP', 'propuesta'], [$b, 2500000, 'CLP', 'negociacion'], [$a, 3000000, 'CLP', 'ganada'],
                  [$b, 1500, 'USD', 'ganada'], [$a, 999, 'USD', 'perdida']] as [$e, $valor, $moneda, $etapa]) {
            Contrato::query()->create($base + ['empresa_id' => $e->id, 'valor' => $valor, 'moneda' => $moneda, 'etapa' => $etapa]);
        }

        $html = $this->actingAs($this->admin())->get(route('empresas.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-embudo-global="CLP".*?En curso \(2\).*?3\.500\.000.*?Ganado \(1\).*?3\.000\.000/s', $html);
        $this->assertMatchesRegularExpression('/data-embudo-global="USD".*?En curso \(0\).*?0,00.*?Ganado \(1\).*?1\.500,00/s', $html);
    }

    public function test_roles_de_contacto_se_guardan_sin_repetirse_y_se_muestran(): void
    {
        $empresa = $this->empresa();
        $admin = $this->admin();
        $datos = ['nombre' => 'Ana Ficticia', 'cargo' => 'Gerenta de Personas', 'email' => 'ana@ficticia.test', 'telefono' => '+56 9 1111 1111'];

        $this->actingAs($admin)->post(route('empresas.contactos.store', $empresa), $datos + ['roles' => ['decisor', 'rrhh', 'rrhh']])->assertSessionHasNoErrors();
        $contacto = ContactoEmpresa::query()->sole();
        $this->assertSame(['decisor', 'rrhh'], $contacto->roles());

        $this->actingAs($admin)->patch(route('empresas.contactos.update', [$empresa, $contacto]), $datos + ['activo' => '1', 'roles' => ['pagador', 'usuario_portal']])
            ->assertSessionHasNoErrors();
        $this->assertSame(['pagador', 'usuario_portal'], $contacto->roles());
        $this->assertSame(2, DB::table('contacto_rol')->count());

        $this->actingAs($admin)->patch(route('empresas.contactos.update', [$empresa, $contacto]), $datos + ['activo' => '1', 'roles' => ['gerente']])
            ->assertSessionHasErrors('roles.0');
        $this->assertSame(['pagador', 'usuario_portal'], $contacto->roles());

        $this->actingAs($admin)->get(route('empresas.show', $empresa))->assertSee('data-rol="pagador"', false)->assertSee('Usuario del portal');
        $this->actingAs($admin)->get(route('empresas.contactos.edit', [$empresa, $contacto]))->assertOk()->assertSee('value="pagador"', false);

        // Sin roles marcados: se quitan todos
        $this->actingAs($admin)->patch(route('empresas.contactos.update', [$empresa, $contacto]), $datos + ['activo' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([], $contacto->roles());
    }

    public function test_reportes_programados_validan_destinatarios_de_la_empresa_y_se_eliminan(): void
    {
        $empresa = $this->empresa();
        $otra = $this->empresa(['rut' => '5126663-3', 'razon_social' => 'Otra Ficticia']);
        $ana = $empresa->contactos()->create(['nombre' => 'Ana', 'cargo' => 'RR. HH.', 'email' => 'ana@ficticia.test', 'telefono' => '+56911111111', 'activo' => true]);
        $luis = $empresa->contactos()->create(['nombre' => 'Luis', 'cargo' => 'Gerente', 'email' => 'luis@ficticia.test', 'telefono' => '+56922222222', 'activo' => false]);
        $ajeno = $otra->contactos()->create(['nombre' => 'Eva', 'cargo' => 'Gerenta', 'email' => 'eva@ficticia.test', 'telefono' => '+56933333333', 'activo' => true]);
        $admin = $this->admin();
        $base = ['nombre' => 'Avance mensual', 'tipo' => 'avance_formacion', 'frecuencia' => 'mensual', 'zona_horaria' => 'America/Santiago',
                 'proxima_ejecucion' => '2026-12-01T09:00', 'activo' => '1'];

        $this->actingAs($admin)->get(route('empresas.reportes.create', $empresa))->assertOk()->assertSee('Ana');

        $this->actingAs($admin)->post(route('empresas.reportes.store', $empresa), $base)->assertSessionHasErrors('destinatarios');
        $this->actingAs($admin)->post(route('empresas.reportes.store', $empresa), $base + ['destinatarios' => [$luis->id]])->assertSessionHasErrors('destinatarios');
        $this->actingAs($admin)->post(route('empresas.reportes.store', $empresa), $base + ['destinatarios' => [$ajeno->id]])->assertSessionHasErrors('destinatarios.0');
        $this->actingAs($admin)->post(route('empresas.reportes.store', $empresa), ['proxima_ejecucion' => '', 'destinatarios' => [$ana->id]] + $base)
            ->assertSessionHasErrors('proxima_ejecucion');
        $this->actingAs($admin)->post(route('empresas.reportes.store', $empresa), ['frecuencia' => 'anual', 'zona_horaria' => 'Marte/Base'] + $base)
            ->assertSessionHasErrors(['frecuencia', 'zona_horaria']);
        $this->assertSame(0, DB::table('reporte_programado')->count());

        $this->actingAs($admin)->post(route('empresas.reportes.store', $empresa), $base + ['destinatarios' => [$ana->id]])
            ->assertRedirect(route('empresas.show', $empresa) . '#reportes-empresa');
        $reporte = ReporteProgramado::query()->sole();
        $this->assertTrue($reporte->activo);
        // 09:00 en Santiago (UTC−3 en diciembre) se guarda como 12:00 UTC
        $this->assertSame('2026-12-01 12:00', $reporte->proxima_ejecucion->format('Y-m-d H:i'));
        $this->assertEquals([['reporte_id' => $reporte->id, 'contacto_id' => $ana->id, 'empresa_id' => $empresa->id]],
            DB::table('reporte_destinatario')->get()->map(fn ($f) => array_map('intval', (array) $f))->all());

        $this->actingAs($admin)->get(route('empresas.show', $empresa))->assertSee('Avance mensual')->assertSee('Para: Ana')->assertSee('01/12/2026 09:00');

        // Pausarlo sin destinatarios está permitido
        $this->actingAs($admin)->patch(route('empresas.reportes.update', [$empresa, $reporte]), ['activo' => '0'] + $base)->assertSessionHasNoErrors();
        $this->assertFalse($reporte->fresh()->activo);
        $this->assertSame(0, DB::table('reporte_destinatario')->count());

        $this->actingAs($admin)->get(route('empresas.reportes.edit', [$otra, $reporte]))->assertNotFound();

        $this->actingAs($admin)->delete(route('empresas.reportes.destroy', [$empresa, $reporte]))->assertSessionHas('status');
        $this->assertSame(0, DB::table('reporte_programado')->count());
    }

    public function test_vincula_la_empresa_con_una_etiqueta_de_systeme_por_la_cola(): void
    {
        config(['services.systeme.api_key' => 'clave-ficticia']);
        $empresa = $this->empresa(['rut' => '76086428-5']);
        $admin = $this->admin();

        Http::fake([
            'api.systeme.io/api/tags?*' => Http::response(['items' => [['id' => 10, 'name' => 'empresa-76086428-5-antigua']], 'hasMore' => false]),
            'api.systeme.io/api/tags'   => Http::response(['id' => 4321, 'name' => 'empresa-76086428-5'], 201),
        ]);

        $this->actingAs($admin)->get(route('empresas.show', $empresa))->assertSee('value="empresa-76086428-5"', false)->assertSee('Vincular con Systeme.io');

        $this->actingAs($admin)->post(route('empresas.systeme.vincular', $empresa), ['etiqueta' => '<script>'])->assertSessionHasErrorsIn('systeme', 'etiqueta');

        $this->actingAs($admin)->post(route('empresas.systeme.vincular', $empresa), ['etiqueta' => 'empresa-76086428-5'])
            ->assertRedirect(route('empresas.show', $empresa) . '#systeme-empresa')
            ->assertSessionHas('status', 'Empresa vinculada con la etiqueta «empresa-76086428-5» de Systeme.io.');

        $empresa->refresh();
        $this->assertSame('4321', $empresa->systeme_tag_id);
        $this->assertSame('empresa-76086428-5', $empresa->systeme_tag_nombre);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['name'] === 'empresa-76086428-5');

        $operacion = OperacionSysteme::query()->sole();
        $this->assertSame(Usuario::query()->where('sujeto_auth', (string) $admin->id)->value('id'), (int) $operacion->solicitada_por);
        $this->assertSame('modificacion', DB::table('auditoria_acceso')->value('accion'));

        // Ya vinculada: no vuelve a llamar a Systeme.io
        $this->actingAs($admin)->post(route('empresas.systeme.vincular', $empresa))->assertSessionHas('status', 'La empresa ya está vinculada con Systeme.io.');
        Http::assertSentCount(2);

        $this->actingAs($admin)->get(route('empresas.show', $empresa))->assertSee('data-systeme="vinculada"', false)->assertSee('4321');
        // Con operaciones registradas la empresa no se puede eliminar
        $this->assertContains('1 operación en Systeme.io', $empresa->dependencias());

        // Subcuenta manual, única entre empresas
        $this->empresa(['rut' => '5126663-3', 'id_systeme_subcuenta' => 'SUB-1']);
        $this->actingAs($admin)->patch(route('empresas.systeme.subcuenta', $empresa), ['id_systeme_subcuenta' => 'SUB-1'])->assertSessionHasErrorsIn('systeme', 'id_systeme_subcuenta');
        $this->actingAs($admin)->patch(route('empresas.systeme.subcuenta', $empresa), ['id_systeme_subcuenta' => ' SUB-2 '])->assertSessionHasNoErrors();
        $this->assertSame('SUB-2', $empresa->fresh()->id_systeme_subcuenta);
    }

    public function test_alertas_sence_en_la_ficha_y_al_registrar_oportunidades(): void
    {
        $empresa = $this->empresa(['usa_franquicia_sence' => true]);
        $sinCodigo = DB::table('programa')->insertGetId(['nombre' => 'Liderazgo Consciente', 'activo' => true, 'codigo_sence' => null]);
        $conCodigo = DB::table('programa')->insertGetId(['nombre' => 'Gestión Emocional', 'activo' => true, 'codigo_sence' => '1238012345']);
        DB::table('cohorte')->insert([
            ['programa_id' => $conCodigo, 'empresa_id' => $empresa->id, 'nombre' => 'Cohorte A', 'estado' => 'planificada', 'codigo_sence' => '1238012345', 'folio_accion_sence' => null],
            ['programa_id' => $conCodigo, 'empresa_id' => $empresa->id, 'nombre' => 'Cohorte B', 'estado' => 'finalizada', 'codigo_sence' => null, 'folio_accion_sence' => null],
        ]);
        $admin = $this->admin();
        $base = ['participantes' => '12', 'valor' => '4.500.000', 'moneda' => 'CLP', 'etapa' => 'propuesta', 'motivo_perdida' => '',
                 'fecha_propuesta' => '2026-11-02', 'fecha_cierre' => ''];

        $this->actingAs($admin)->get(route('empresas.oportunidades.create', $empresa))->assertOk()->assertSee('id="aviso-sence"', false)->assertSee('data-sin-sence', false);

        $this->actingAs($admin)->post(route('empresas.oportunidades.store', $empresa), ['programa_id' => $sinCodigo] + $base)
            ->assertSessionHasNoErrors()->assertSessionHas('aviso');
        $this->actingAs($admin)->post(route('empresas.oportunidades.store', $empresa), ['programa_id' => $conCodigo] + $base)
            ->assertSessionHasNoErrors()->assertSessionMissing('aviso');

        $this->actingAs($admin)->get(route('empresas.show', $empresa))
            ->assertSee('Pendientes para la franquicia SENCE')
            ->assertSee('La oportunidad de «Liderazgo Consciente» es de un programa sin código SENCE.')
            ->assertSee('La cohorte «Cohorte A» (Gestión Emocional) no tiene folio de acción.')
            ->assertDontSee('Cohorte B');

        // Sin franquicia: no hay avisos
        $empresa->update(['usa_franquicia_sence' => false]);
        $this->actingAs($admin)->get(route('empresas.show', $empresa))->assertDontSee('Pendientes para la franquicia SENCE');
        $this->actingAs($admin)->post(route('empresas.oportunidades.store', $empresa), ['programa_id' => $sinCodigo] + $base)->assertSessionMissing('aviso');
    }

    // ── Fase 3: cupos y licencias ──

    /** Empresa vinculada a Systeme, programa con curso, oportunidad ganada (cupo) y colaboradores con vínculo vigente. */
    private function escenarioLicencias(int $participantes = 2, bool $conCohorte = true): array
    {
        config(['services.systeme.api_key' => 'clave-ficticia']);
        $empresa = $this->empresa();
        $empresa->forceFill(['systeme_tag_id' => '4321', 'systeme_tag_nombre' => 'empresa-76086428-5'])->save();
        $programa = DB::table('programa')->insertGetId(['nombre' => 'Liderazgo Consciente', 'activo' => true, 'id_systeme_curso' => '500']);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('empresas.oportunidades.store', $empresa), [
            'programa_id' => $programa, 'participantes' => (string) $participantes, 'valor' => '4.500.000', 'moneda' => 'CLP',
            'etapa' => 'ganada', 'motivo_perdida' => '', 'fecha_propuesta' => '2026-11-02', 'fecha_cierre' => '2026-11-20',
        ])->assertSessionHasNoErrors()->assertSessionHas('status', fn ($m) => str_contains($m, "Se habilitó un cupo de {$participantes} " . ($participantes === 1 ? 'licencia.' : 'licencias.')));

        $cupo = \App\Models\CupoContrato::query()->sole();
        if ($conCohorte) {
            $cohorte = DB::table('cohorte')->insertGetId(['programa_id' => $programa, 'empresa_id' => $empresa->id, 'nombre' => 'Cohorte Andina', 'fecha_inicio' => '2026-12-01']);
            $this->actingAs($admin)->patch(route('empresas.cupos.configurar', [$empresa, $cupo]), ['cohorte_id' => $cohorte, 'vigencia_hasta' => '', 'estado' => 'vigente', 'motivo_estado' => ''])
                ->assertSessionHasNoErrors();
        }

        $personas = [];
        foreach (['Ana' => 'ana', 'Luis' => 'luis', 'Eva' => 'eva'] as $nombre => $correo) {
            $p = Persona::query()->create(['nombres' => $nombre, 'apellidos' => 'Ficticia', 'email' => "{$correo}@ficticia.test", 'origen_lead' => 'nomina']);
            DB::table('historial_laboral')->insert(['persona_id' => $p->id, 'empresa_id' => $empresa->id, 'cargo' => 'Analista', 'area' => 'Ventas',
                'nivel_jerarquico' => 'operativo', 'personas_a_cargo' => 0, 'fecha_inicio' => '2024-01-01']);
            $personas[$correo] = $p;
        }

        return [$empresa, $cupo->fresh(), $personas, $admin];
    }

    /** Systeme.io simulado: contacto nuevo por persona, matrícula 7001, 7002…, etiqueta y bajas OK. */
    private function fakeSysteme(int $codigoMatricula = 201): void
    {
        $contacto = 900100;
        $matricula = 7000;
        Http::fake(function (\Illuminate\Http\Client\Request $r) use (&$contacto, &$matricula, $codigoMatricula) {
            $ruta = parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                $r->method() === 'GET' && $ruta === '/api/contacts' => Http::response(['items' => [], 'hasMore' => false]),
                $r->method() === 'POST' && $ruta === '/api/contacts' => Http::response(['id' => ++$contacto], 201),
                $r->method() === 'POST' && str_ends_with($ruta, '/enrollments') => $codigoMatricula === 201
                    ? Http::response(['id' => ++$matricula], 201) : Http::response(['detail' => 'boom'], $codigoMatricula),
                $r->method() === 'POST' && str_ends_with($ruta, '/tags') => Http::response(null, 204),
                $r->method() === 'DELETE' => Http::response(null, 204),
                default => Http::response(['detail' => 'no simulado'], 500),
            };
        });
    }

    public function test_ganar_la_oportunidad_crea_el_cupo_y_sus_cambios_lo_ajustan_o_cierran(): void
    {
        [$empresa, $cupo, , $admin] = $this->escenarioLicencias(5, false);
        $this->assertSame(5, $cupo->total);
        $this->assertSame('vigente', $cupo->estado);
        $this->assertSame('2026-11-20', $cupo->vigencia_desde->format('Y-m-d'));

        $base = ['programa_id' => $cupo->programa_id, 'valor' => '4.500.000', 'moneda' => 'CLP', 'motivo_perdida' => '', 'fecha_propuesta' => '2026-11-02', 'fecha_cierre' => '2026-11-20'];
        $contrato = $cupo->contrato;

        $this->actingAs($admin)->patch(route('empresas.oportunidades.update', [$empresa, $contrato]), ['participantes' => '8', 'etapa' => 'ganada'] + $base)
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'El cupo ahora es de 8 licencias.'));
        $this->assertSame(8, $cupo->fresh()->total);

        // Sin licencias activas: dejar de estar ganada cierra el cupo; volver a ganarla lo reabre
        $this->actingAs($admin)->patch(route('empresas.oportunidades.update', [$empresa, $contrato]), ['participantes' => '8', 'etapa' => 'perdida', 'motivo_perdida' => 'Sin presupuesto'] + $base)
            ->assertSessionHasNoErrors();
        $this->assertSame('cerrado', $cupo->fresh()->estado);
        $this->actingAs($admin)->patch(route('empresas.oportunidades.update', [$empresa, $contrato]), ['participantes' => '6', 'etapa' => 'ganada'] + $base)
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Se reabrió el cupo de 6 licencias.'));
        $this->assertSame(['vigente', 6, null], [$cupo->fresh()->estado, $cupo->fresh()->total, $cupo->fresh()->motivo_estado]);
        $this->assertSame(1, \App\Models\CupoContrato::count());
    }

    public function test_habilita_licencias_matricula_en_systeme_e_inscribe_con_encargo_de_la_empresa(): void
    {
        $this->fakeSysteme();
        [$empresa, $cupo, $p, $admin] = $this->escenarioLicencias();

        $this->actingAs($admin)->post(route('empresas.licencias.habilitar', [$empresa, $cupo]), ['persona_ids' => [$p['ana']->id, $p['luis']->id]])
            ->assertRedirect(route('empresas.show', $empresa) . '#cupos-empresa')
            ->assertSessionHas('status', '2 licencias habilitadas. La matrícula en Systeme.io quedó en la cola.');

        $licencia = \App\Models\Licencia::query()->where('persona_id', $p['ana']->id)->sole();
        $this->assertSame('activa', $licencia->estado);
        $this->assertNotNull($licencia->id_systeme_inscripcion, 'la matrícula devuelta por Systeme.io queda en la licencia');
        $this->assertNotNull($p['ana']->fresh()->id_systeme_contacto);

        // Inscripción local en la cohorte, con base legal «encargo de la empresa»
        $inscripcion = DB::table('inscripcion')->find($licencia->inscripcion_id);
        $this->assertSame(['nomina_empresa', 'empresa', 'inscrito', $empresa->id], [$inscripcion->via, $inscripcion->financiamiento, $inscripcion->estado, (int) $inscripcion->empresa_id]);
        $this->assertSame($licencia->id_systeme_inscripcion, $inscripcion->id_systeme_inscripcion);
        $consentimiento = DB::table('consentimiento')->find($inscripcion->consentimiento_id);
        $this->assertSame(['encargo_empresa', $empresa->id, 'contrato_empresa'], [$consentimiento->base_legal, (int) $consentimiento->empresa_id, $consentimiento->medio]);
        $this->assertStringContainsString('Comercial Ficticia SpA', $consentimiento->texto_aceptado);
        $this->assertStringContainsString('contrato:' . $cupo->contrato_id, $consentimiento->evidencia_referencia);

        // Systeme.io: contacto, matrícula en el curso 500 y etiqueta corporativa, por la cola
        $tipos = \App\Models\OperacionSysteme::query()->where('persona_id', $p['ana']->id)->pluck('estado', 'tipo')->all();
        $this->assertSame(['buscar_o_crear_contacto' => 'completada', 'matricular' => 'completada', 'asignar_etiqueta' => 'completada'], $tipos);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/school/courses/500/enrollments') && $r['accessType'] === 'full_access');
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/tags') && $r['tagId'] === 4321);

        $movimiento = $licencia->movimientos()->sole();
        $this->assertSame(['habilitar', null, 'activa'], [$movimiento->accion, $movimiento->estado_anterior, $movimiento->estado_nuevo]);
        $this->assertSame('matricular', $movimiento->operacion->tipo);
        $this->assertSame(2, DB::table('auditoria_acceso')->where('recurso', 'licencia')->where('accion', 'creacion')->count());

        $this->actingAs($admin)->get(route('empresas.show', $empresa))->assertOk()
            ->assertSee('Cupos y licencias')->assertSee('Matriculado en Systeme.io')
            ->assertSeeInOrder(['data-total>2', 'data-activas>2', 'data-disponibles>0'], false)
            ->assertSee('No quedan cupos disponibles');
    }

    public function test_nunca_supera_el_total_y_valida_vinculo_privacidad_y_curso(): void
    {
        $this->fakeSysteme();
        [$empresa, $cupo, $p, $admin] = $this->escenarioLicencias(2);
        $habilitar = fn (array $ids) => $this->actingAs($admin)->post(route('empresas.licencias.habilitar', [$empresa, $cupo]), ['persona_ids' => $ids]);

        // Tres personas para dos cupos: todo o nada
        $habilitar([$p['ana']->id, $p['luis']->id, $p['eva']->id])->assertSessionHasErrorsIn('licencias', ['licencias' => 'Quedan 2 cupos disponibles y elegiste 3.']);
        $this->assertSame(0, \App\Models\Licencia::count());

        $sinVinculo = Persona::query()->create(['nombres' => 'Sin', 'apellidos' => 'Vinculo', 'email' => 'sin@ficticia.test', 'origen_lead' => 'manual']);
        $habilitar([$sinVinculo->id])->assertSessionHasErrorsIn('licencias', ['licencias' => 'Sin Vinculo no tiene un vínculo laboral vigente con la empresa.']);

        $p['eva']->forceFill(['bloqueada_en' => now()])->save();
        $habilitar([$p['eva']->id])->assertSessionHasErrorsIn('licencias', ['licencias' => 'Eva Ficticia tiene el tratamiento de datos bloqueado (Ley 21.719): no se puede habilitar.']);

        $habilitar([$p['ana']->id, $p['luis']->id])->assertSessionHasNoErrors();
        $habilitar([$p['ana']->id])->assertSessionHasErrorsIn('licencias', ['licencias' => 'Ana Ficticia ya tiene una licencia activa en este cupo.']);

        $p['eva']->forceFill(['bloqueada_en' => null])->save();
        $habilitar([$p['eva']->id])->assertSessionHasErrorsIn('licencias', ['licencias' => 'No quedan cupos disponibles (2 de 2 en uso).']);
        $this->assertSame(2, \App\Models\Licencia::query()->where('estado', 'activa')->count());

        // Oportunidad con licencias activas: no puede dejar de estar ganada ni bajar de 2 participantes
        $base = ['programa_id' => $cupo->programa_id, 'valor' => '1', 'moneda' => 'CLP', 'motivo_perdida' => 'x', 'fecha_propuesta' => '2026-11-02', 'fecha_cierre' => '2026-11-20'];
        $this->actingAs($admin)->patch(route('empresas.oportunidades.update', [$empresa, $cupo->contrato]), ['participantes' => '2', 'etapa' => 'perdida'] + $base)
            ->assertSessionHasErrors(['etapa' => 'La oportunidad tiene 2 licencias activas: suspéndelas o revócalas antes de cambiar la etapa.']);
        $this->actingAs($admin)->patch(route('empresas.oportunidades.update', [$empresa, $cupo->contrato]), ['participantes' => '1', 'etapa' => 'ganada'] + $base)
            ->assertSessionHasErrors('participantes');
        $this->assertSame('ganada', $cupo->contrato->fresh()->etapa);

        // Programa sin curso de Systeme.io
        DB::table('programa')->where('id', $cupo->programa_id)->update(['id_systeme_curso' => null]);
        $this->actingAs($admin)->patch(route('empresas.oportunidades.update', [$empresa, $cupo->contrato]), ['participantes' => '3', 'etapa' => 'ganada'] + $base)->assertSessionHasNoErrors();
        $habilitar([$p['eva']->id])->assertSessionHasErrorsIn('licencias', ['licencias' => 'El programa «Liderazgo Consciente» no está vinculado a un curso de Systeme.io: sincronízalo en Programas antes de habilitar licencias.']);
    }

    public function test_suspender_revocar_y_reactivar_con_baja_en_systeme_e_historial(): void
    {
        $this->fakeSysteme();
        [$empresa, $cupo, $p, $admin] = $this->escenarioLicencias(1);
        $this->actingAs($admin)->post(route('empresas.licencias.habilitar', [$empresa, $cupo]), ['persona_ids' => [$p['ana']->id]])->assertSessionHasNoErrors();
        $licencia = \App\Models\Licencia::query()->sole();
        $matricula = $licencia->id_systeme_inscripcion;

        $this->actingAs($admin)->patch(route('empresas.licencias.suspender', [$empresa, $licencia]), ['motivo' => ''])->assertSessionHasErrorsIn('licencias_' . $cupo->id, 'motivo');
        $this->actingAs($admin)->patch(route('empresas.licencias.suspender', [$empresa, $licencia]), ['motivo' => 'Licencia médica de tres meses'])->assertSessionHasNoErrors();

        $licencia->refresh();
        $this->assertSame(['suspendida', 'Licencia médica de tres meses', null], [$licencia->estado, $licencia->motivo, $licencia->id_systeme_inscripcion]);
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/api/school/enrollments/' . $matricula));
        $this->assertSame('inscrito', DB::table('inscripcion')->value('estado'), 'suspender conserva la inscripción');

        // El cupo quedó libre: otra persona puede usarlo, y entonces la suspendida no se puede reactivar
        $this->actingAs($admin)->post(route('empresas.licencias.habilitar', [$empresa, $cupo]), ['persona_ids' => [$p['luis']->id]])->assertSessionHasNoErrors();
        $this->actingAs($admin)->patch(route('empresas.licencias.reactivar', [$empresa, $licencia]))->assertSessionHasErrorsIn('licencias', ['licencias' => 'No quedan cupos disponibles (1 de 1 en uso).']);

        $luis = \App\Models\Licencia::query()->where('persona_id', $p['luis']->id)->sole();
        $this->actingAs($admin)->patch(route('empresas.licencias.revocar', [$empresa, $luis]), ['motivo' => 'Dejó la empresa'])->assertSessionHasNoErrors();
        $this->assertSame('retirado', DB::table('inscripcion')->where('persona_id', $p['luis']->id)->value('estado'));
        $this->actingAs($admin)->patch(route('empresas.licencias.reactivar', [$empresa, $luis]))
            ->assertSessionHasErrorsIn('licencias', ['licencias' => 'La licencia fue revocada de forma definitiva: no se puede reactivar.']);

        $this->actingAs($admin)->patch(route('empresas.licencias.reactivar', [$empresa, $licencia]))->assertSessionHasNoErrors();
        $licencia->refresh();
        $this->assertSame('activa', $licencia->estado);
        $this->assertNotNull($licencia->id_systeme_inscripcion);
        $this->assertNotSame($matricula, $licencia->id_systeme_inscripcion, 'una matrícula nueva en Systeme.io');

        $this->assertSame(['reactivar', 'suspender', 'habilitar'], $licencia->movimientos()->pluck('accion')->all());
        $this->assertSame('dar_de_baja_matricula', $licencia->movimientos()->where('accion', 'suspender')->sole()->operacion->tipo);
        $this->assertSame(3, DB::table('auditoria_acceso')->where('recurso', 'licencia')->where('accion', 'modificacion')->count());

        $this->actingAs($admin)->get(route('empresas.show', $empresa))->assertOk()->assertSee('Historial (3)')->assertSee('Licencia médica de tres meses')->assertSee('Revocada');
    }

    public function test_suspender_antes_de_matricular_cancela_la_matricula_pendiente(): void
    {
        $this->fakeSysteme(503); // Systeme.io no disponible: la matrícula queda pendiente de reintento
        [$empresa, $cupo, $p, $admin] = $this->escenarioLicencias(1, false);
        $this->actingAs($admin)->post(route('empresas.licencias.habilitar', [$empresa, $cupo]), ['persona_ids' => [$p['ana']->id]])->assertSessionHasNoErrors();
        $licencia = \App\Models\Licencia::query()->sole();
        $this->assertNull($licencia->inscripcion_id, 'sin cohorte no hay inscripción local');
        $matricula = \App\Models\OperacionSysteme::query()->where('tipo', 'matricular')->sole();
        $this->assertSame('pendiente', $matricula->estado);

        $this->actingAs($admin)->patch(route('empresas.licencias.suspender', [$empresa, $licencia]), ['motivo' => 'Error de carga'])->assertSessionHasNoErrors();

        $this->assertSame('cancelada', $matricula->fresh()->estado);
        $this->assertSame(0, \App\Models\OperacionSysteme::query()->where('tipo', 'dar_de_baja_matricula')->count());
        $this->assertNull($licencia->movimientos()->where('accion', 'suspender')->sole()->operacion_systeme_id);
    }

    public function test_cupos_de_otra_empresa_no_se_gestionan_desde_esta_ficha(): void
    {
        $this->fakeSysteme();
        [$empresa, $cupo, $p, $admin] = $this->escenarioLicencias(1, false);
        $otra = $this->empresa(['rut' => '5126663-3', 'razon_social' => 'Otra Ficticia']);
        $this->actingAs($admin)->post(route('empresas.licencias.habilitar', [$otra, $cupo]), ['persona_ids' => [$p['ana']->id]])->assertNotFound();
        $this->actingAs($this->cuentaConRol(UsuarioRol::ROL_FACILITADOR))->post(route('empresas.licencias.habilitar', [$empresa, $cupo]), ['persona_ids' => [$p['ana']->id]])->assertForbidden();
        $this->assertSame(0, \App\Models\Licencia::count());

        // Las licencias pertenecen a la empresa a través de su cupo: otra ficha no las suspende, revoca ni reactiva
        $this->actingAs($admin)->post(route('empresas.licencias.habilitar', [$empresa, $cupo]), ['persona_ids' => [$p['ana']->id]])->assertSessionHasNoErrors();
        $licencia = \App\Models\Licencia::query()->sole();
        $this->actingAs($admin)->patch(route('empresas.licencias.suspender', [$otra, $licencia]), ['motivo' => 'Intento desde otra ficha'])->assertNotFound();
        $this->actingAs($admin)->patch(route('empresas.licencias.revocar', [$otra, $licencia]), ['motivo' => 'Intento desde otra ficha'])->assertNotFound();
        $this->actingAs($admin)->patch(route('empresas.licencias.reactivar', [$otra, $licencia]))->assertNotFound();
        $this->assertSame('activa', $licencia->fresh()->estado);
    }

    // ── Fase 4: carga masiva de nóminas ──

    private function csv(array $lineas, string $sep = ';'): string
    {
        return implode("\n", array_map(fn ($l) => implode($sep, $l), $lineas)) . "\n";
    }

    private function subirNomina(Empresa $empresa, User $admin, string $contenido, ?int $cupoId = null, bool $acepta = true, string $nombre = 'nomina.csv')
    {
        return $this->actingAs($admin)->post(route('empresas.nominas.store', $empresa), array_filter([
            'archivo'            => \Illuminate\Http\UploadedFile::fake()->createWithContent($nombre, $contenido),
            'cupo_contrato_id'   => $cupoId,
            'acepta_declaracion' => $acepta ? '1' : null,
        ], fn ($v) => $v !== null));
    }

    public function test_descarga_la_plantilla_csv_de_ejemplo(): void
    {
        $empresa = $this->empresa();
        $r = $this->actingAs($this->admin())->get(route('empresas.nominas.plantilla', $empresa))->assertOk();

        $this->assertStringContainsString('plantilla-nomina.csv', $r->headers->get('Content-Disposition'));
        $this->assertStringStartsWith("\xEF\xBB\xBFrut;nombres;apellidos;email;telefono;cargo;area;nivel_jerarquico;centro_costo;fecha_inicio\n", $r->getContent());
        $this->assertSame(3, substr_count($r->getContent(), "\n"));

        // La plantilla tal cual es una nómina válida
        $lectura = app(\App\Services\Nominas\LectorCsvNomina::class)->leer($r->getContent());
        $filas = app(\App\Services\Nominas\ValidadorNomina::class)->validar($lectura['filas'], null);
        $this->assertSame(['valida', 'valida'], array_column($filas, 'estado_validacion'));
        $this->assertSame('2025-07-15', $filas[1]['fecha_inicio']);
    }

    public function test_vista_previa_valida_fila_por_fila_detecta_existentes_y_no_crea_nada(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $empresa = $this->empresa();
        $admin = $this->admin();
        $existente = Persona::query()->create(['nombres' => 'Valentina', 'apellidos' => 'Rojas', 'email' => 'valentina@ficticia.test', 'origen_lead' => 'manual']);
        $otra = Persona::query()->create(['nombres' => 'Otra', 'apellidos' => 'Persona', 'email' => 'otra@ficticia.test', 'tipo_documento' => 'rut', 'numero_documento' => '5126663-3', 'pais_documento' => 'CL', 'origen_lead' => 'manual']);

        // Separador «,», encabezados con mayúsculas, tildes y sinónimos
        $contenido = $this->csv([
            ['RUT', 'Nombres', 'Apellidos', 'Correo Electrónico', 'Teléfono', 'Cargo', 'Área', 'Nivel', 'Centro de costo', 'Fecha de ingreso', 'Comentario'],
            ['11.111.111-1', 'Ana', 'Ficticia', 'Ana@Ficticia.test', '+56 9 1111 1111', 'Analista', 'Ventas', 'Operativo', 'CC1', '15/07/2025', 'x'],
            ['11.111.111-2', 'Mal', 'Rut', 'correo-malo', '', 'Analista', 'Ventas', 'operativo', '', '', ''],
            ['', '', 'SinNombre', 'sin@ficticia.test', '', 'Analista', 'Ventas', 'director', '', '', ''],
            ['', 'Ana', 'Repetida', 'ana@ficticia.test', '', 'Analista', 'Ventas', 'operativo', '', '', ''],
            ['', 'Valentina', 'Rojas Actualizada', 'valentina@ficticia.test', '', 'Jefa', 'Personas', 'jefatura', '', '2024-01-01', ''],
            ['5.126.663-3', 'Choque', 'Identidad', 'valentina@ficticia.test', '', 'Analista', 'Ventas', 'operativo', '', '', ''],
        ], ',');

        $this->subirNomina($empresa, $admin, $contenido, null, false)->assertSessionHasErrors('acepta_declaracion');
        $this->assertSame(0, \App\Models\CargaNomina::count());

        $r = $this->subirNomina($empresa, $admin, $contenido);
        $carga = \App\Models\CargaNomina::query()->sole();
        $r->assertRedirect(route('empresas.nominas.show', [$empresa, $carga]))->assertSessionHas('avisos_lectura', ['Se ignoraron columnas desconocidas: Comentario.']);

        $this->assertSame(['previsualizada', ',', 6, 2, 4], [$carga->estado, $carga->separador, $carga->total_filas, $carga->filas_validas, $carga->filas_con_error]);
        $this->assertSame(hash('sha256', $contenido), $carga->archivo_hash);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($carga->archivo_ruta);
        $this->assertStringContainsString('Comercial Ficticia SpA', $carga->declaracion_texto);

        $f = $carga->filas()->get()->keyBy('numero_fila');
        $this->assertSame(['11111111-1', 'ana@ficticia.test', 'operativo', '2025-07-15', 'crear'], [$f[2]->rut, $f[2]->email, $f[2]->nivel_jerarquico, $f[2]->fecha_inicio->format('Y-m-d'), $f[2]->accion_persona]);
        $this->assertSame('rut: dígito verificador incorrecto; email: no es un correo válido', $f[3]->erroresTexto());
        $this->assertStringContainsString('nombres: es obligatorio', $f[4]->erroresTexto());
        $this->assertStringContainsString('nivel_jerarquico: usa:', $f[4]->erroresTexto());
        $this->assertSame('email: repetido en la fila 2', $f[5]->erroresTexto());
        $this->assertSame(['actualizar', $existente->id], [$f[6]->accion_persona, $f[6]->persona_existente_id]);
        $this->assertSame(['Ya registrada: se actualizarán sus datos y su vínculo laboral.'], $f[6]->avisos);
        $this->assertStringContainsString('el RUT y el correo corresponden a dos personas distintas', $f[7]->erroresTexto());
        $this->assertSame('omitida', $f[3]->estado_proceso);

        // Nada creado todavía
        $this->assertSame(2, Persona::count());
        $this->assertSame(0, DB::table('historial_laboral')->count());
        $this->assertSame('creacion', DB::table('auditoria_acceso')->where('recurso', 'carga_nomina')->value('accion'));

        $this->actingAs($admin)->get(route('empresas.nominas.show', [$empresa, $carga]))->assertOk()
            ->assertSee('Confirmar y procesar')->assertSee('1 nuevas · 1 a actualizar')->assertSee('Se actualizará')->assertSee('dígito verificador incorrecto');

        // La misma planilla no se puede subir dos veces; un archivo sin columnas obligatorias se rechaza
        $this->subirNomina($empresa, $admin, $contenido)->assertSessionHasErrors(['archivo' => "Esta planilla ya se cargó el " . $carga->creada_en->timezone('America/Santiago')->format('d/m/Y H:i') . " (carga #{$carga->id}). Si necesitas volver a cargarla, primero descarta esa carga."]);
        $this->subirNomina($empresa, $admin, "nombre;correo\nAna;ana@x.test\n", null, true, 'otra.csv')->assertSessionHasErrors('archivo');
        $this->assertSame(1, \App\Models\CargaNomina::count());

        // Descartar: no crea nada, borra el archivo y permite volver a subirla
        $this->actingAs($admin)->post(route('empresas.nominas.descartar', [$empresa, $carga]))->assertRedirect(route('empresas.nominas.index', $empresa));
        $this->assertSame('descartada', $carga->fresh()->estado);
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($carga->archivo_ruta);
        $this->subirNomina($empresa, $admin, $contenido)->assertSessionHasNoErrors();
    }

    public function test_bloquea_la_confirmacion_si_no_alcanzan_los_cupos(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->fakeSysteme();
        [$empresa, $cupo, , $admin] = $this->escenarioLicencias(1, false);

        $this->subirNomina($empresa, $admin, $this->csv([
            ['nombres', 'apellidos', 'email', 'cargo', 'area', 'nivel_jerarquico'],
            ['Uno', 'Ficticio', 'uno@ficticia.test', 'Analista', 'Ventas', 'operativo'],
            ['Dos', 'Ficticio', 'dos@ficticia.test', 'Analista', 'Ventas', 'operativo'],
        ]), $cupo->id)->assertSessionHasNoErrors();
        $carga = \App\Models\CargaNomina::query()->sole();

        $this->actingAs($admin)->get(route('empresas.nominas.show', [$empresa, $carga]))
            ->assertSee('id="cupos-insuficientes"', false)->assertSee('faltan 1');
        $this->actingAs($admin)->post(route('empresas.nominas.confirmar', [$empresa, $carga]))
            ->assertSessionHasErrors(['confirmar' => 'No alcanzan los cupos: la nómina necesita 2 licencias y quedan 1 disponibles (faltan 1). Amplía los participantes de la oportunidad o quita filas.']);

        $this->assertSame('previsualizada', $carga->fresh()->estado);
        $this->assertSame(0, \App\Models\Licencia::count());
        $this->assertSame(3, Persona::count(), 'solo las 3 personas del escenario');
    }

    public function test_confirmar_procesa_en_cola_personas_vinculos_encargo_licencias_inscripciones_y_systeme(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->fakeSysteme();
        [$empresa, $cupo, $p, $admin] = $this->escenarioLicencias(3);
        // Ana ya tiene licencia activa: se actualiza, sin otra licencia
        $this->actingAs($admin)->post(route('empresas.licencias.habilitar', [$empresa, $cupo]), ['persona_ids' => [$p['ana']->id]])->assertSessionHasNoErrors();
        Http::fake(); // se reinicia el registro de peticiones (las respuestas del escenario siguen vigentes)

        $this->subirNomina($empresa, $admin, $this->csv([
            ['rut', 'nombres', 'apellidos', 'email', 'telefono', 'cargo', 'area', 'nivel_jerarquico', 'centro_costo', 'fecha_inicio'],
            ['', 'Ana', 'Ficticia Actualizada', 'ana@ficticia.test', '', 'Jefa de Ventas', 'Ventas', 'jefatura', 'CC9', ''],
            ['11.111.111-1', 'Nueva', 'Colaboradora', 'nueva@ficticia.test', '+56 9 2222 2222', 'Analista', 'Finanzas', 'operativo', '', '01-03-2025'],
            ['', 'Luis', 'Ficticia', 'luis@ficticia.test', '', 'Analista', 'Ventas', 'operativo', '', ''],
            ['', 'Con', 'Error', 'no-es-correo', '', 'Analista', 'Ventas', 'operativo', '', ''],
        ]), $cupo->id)->assertSessionHasNoErrors();
        $carga = \App\Models\CargaNomina::query()->sole();
        $this->assertSame(['necesarias' => 2, 'disponibles' => 2, 'alcanza' => true], app(\App\Services\Nominas\GestionCargasNomina::class)->balanceCupo($carga));

        // QUEUE_CONNECTION=sync en pruebas: el trabajo corre al confirmar
        $this->actingAs($admin)->post(route('empresas.nominas.confirmar', [$empresa, $carga]))->assertSessionHasNoErrors();
        $carga->refresh();
        $this->assertSame(['completada_con_errores', 3, 0], [$carga->estado, $carga->filas_procesadas, $carga->filas_fallidas]);
        $this->assertNotNull($carga->confirmada_en);
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($carga->archivo_ruta);

        // Persona nueva con RUT, vínculo con la fecha de la planilla y licencia con inscripción
        $nueva = Persona::query()->where('email', 'nueva@ficticia.test')->sole();
        $this->assertSame(['rut', '11111111-1', 'CL', 'nomina_empresa', 'alumno_activo'], [$nueva->tipo_documento, $nueva->numero_documento, $nueva->pais_documento, $nueva->origen_lead, $nueva->estado]);
        $vinculo = DB::table('historial_laboral')->where('persona_id', $nueva->id)->sole();
        $this->assertSame(['Analista', 'Finanzas', 'operativo', '2025-03-01'], [$vinculo->cargo, $vinculo->area, $vinculo->nivel_jerarquico, substr($vinculo->fecha_inicio, 0, 10)]);
        $licencia = \App\Models\Licencia::query()->where('persona_id', $nueva->id)->sole();
        $this->assertSame('activa', $licencia->estado);
        $this->assertNotNull($licencia->id_systeme_inscripcion);

        // Base legal: un consentimiento por fila procesada, reutilizado en la inscripción
        $consentimiento = DB::table('consentimiento')->where('persona_id', $nueva->id)->sole();
        $this->assertSame(['encargo_empresa', 'carga_nomina', $empresa->id], [$consentimiento->base_legal, $consentimiento->medio, (int) $consentimiento->empresa_id]);
        $this->assertStringContainsString('carga_nomina:' . $carga->id . ';fila:3;sha256:' . $carga->archivo_hash, $consentimiento->evidencia_referencia);
        $inscripcion = DB::table('inscripcion')->find($licencia->inscripcion_id);
        $this->assertSame(['nomina_empresa', (int) $consentimiento->id], [$inscripcion->via, (int) $inscripcion->consentimiento_id]);

        // Ana: datos y vínculo actualizados, sin segunda licencia
        $this->assertSame('Ficticia Actualizada', $p['ana']->fresh()->apellidos);
        $this->assertSame(['Jefa de Ventas', 'jefatura', 'CC9'], array_values((array) DB::table('historial_laboral')->where('persona_id', $p['ana']->id)->select('cargo', 'nivel_jerarquico', 'centro_costo')->first()));
        $this->assertSame(1, \App\Models\Licencia::query()->where('persona_id', $p['ana']->id)->count());
        $this->assertSame(1, DB::table('historial_laboral')->where('persona_id', $p['luis']->id)->count(), 'no duplica el vínculo vigente');
        $this->assertSame(3, \App\Models\Licencia::query()->where('estado', 'activa')->count());

        // Filas con su resultado y la matrícula en Systeme.io
        $filas = $carga->filas()->get()->keyBy('numero_fila');
        $this->assertSame(['procesada', null], [$filas[2]->estado_proceso, $filas[2]->licencia_id]);
        $this->assertSame([$nueva->id, $licencia->id, 'completada'], [$filas[3]->persona_id, $filas[3]->licencia_id, $filas[3]->operacion->estado]);
        $this->assertSame('omitida', $filas[5]->estado_proceso);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/school/courses/500/enrollments'));
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/tags'));

        foreach (['carga_nomina.confirmacion', 'carga_nomina.proceso'] as $recurso) {
            $this->assertSame(1, DB::table('auditoria_acceso')->where('recurso', $recurso)->count(), $recurso);
        }
        $this->actingAs($admin)->get(route('empresas.nominas.show', [$empresa, $carga]))->assertOk()->assertSee('Creada · licencia habilitada')->assertSee('Matriculado');
        $this->actingAs($admin)->post(route('empresas.nominas.confirmar', [$empresa, $carga]))->assertSessionHasErrors('confirmar');
    }

    public function test_sin_cupo_solo_registra_colaboradores_y_no_envia_nada_a_systeme(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        Http::fake();
        $empresa = $this->empresa();
        $admin = $this->admin();

        $this->subirNomina($empresa, $admin, $this->csv([
            ['nombres', 'apellidos', 'email', 'cargo', 'area', 'nivel_jerarquico'],
            ['Uno', 'Ficticio', 'uno@ficticia.test', 'Analista', 'Ventas', 'operativo'],
        ]))->assertSessionHasNoErrors();
        $carga = \App\Models\CargaNomina::query()->sole();
        $this->actingAs($admin)->post(route('empresas.nominas.confirmar', [$empresa, $carga]))->assertSessionHasNoErrors();

        $this->assertSame('completada', $carga->fresh()->estado);
        $persona = Persona::query()->where('email', 'uno@ficticia.test')->sole();
        $this->assertSame('lead', $persona->estado);
        $this->assertSame(now()->toDateString(), substr(DB::table('historial_laboral')->where('persona_id', $persona->id)->value('fecha_inicio'), 0, 10), 'sin fecha: la de la carga');
        $this->assertSame(1, DB::table('consentimiento')->where('persona_id', $persona->id)->count());
        $this->assertSame(0, \App\Models\Licencia::count());
        $this->assertSame(0, \App\Models\OperacionSysteme::count());
        Http::assertNothingSent();
    }

    public function test_descarga_las_filas_con_error_para_corregirlas(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $empresa = $this->empresa();
        $admin = $this->admin();
        $this->subirNomina($empresa, $admin, $this->csv([
            ['nombres', 'apellidos', 'email', 'cargo', 'area', 'nivel_jerarquico'],
            ['Bien', 'Ficticio', 'bien@ficticia.test', 'Analista', 'Ventas', 'operativo'],
            ['=Mal', 'Ficticio', 'malo', 'Analista', 'Ventas', 'operativo'],
        ]));
        $carga = \App\Models\CargaNomina::query()->sole();

        $csv = $this->actingAs($admin)->get(route('empresas.nominas.errores', [$empresa, $carga]))->assertOk()->streamedContent();
        $lineas = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));
        $this->assertStringStartsWith("\xEF\xBB\xBFfila;rut;nombres", $csv);
        $this->assertCount(2, $lineas, 'encabezado + 1 fila con error');
        $this->assertStringContainsString("3;;'=Mal;Ficticio;malo;", $lineas[1]);
        $this->assertStringContainsString('"email: no es un correo válido"', $lineas[1]);
        $this->assertSame('exportacion', DB::table('auditoria_acceso')->where('recurso', 'carga_nomina.errores')->value('accion'));

        $otra = $this->empresa(['rut' => '5126663-3', 'razon_social' => 'Otra Ficticia']);
        $this->actingAs($admin)->get(route('empresas.nominas.show', [$otra, $carga]))->assertNotFound();
        $this->actingAs($this->cuentaConRol(UsuarioRol::ROL_FACILITADOR))->get(route('empresas.nominas.index', $empresa))->assertForbidden();
    }
}
