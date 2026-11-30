<?php

namespace Tests\Feature;

use App\Models\Modulo;
use App\Models\Programa;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Esquema mínimo en SQLite en memoria para los cuestionarios por módulo (panel interno y página
 * del trabajador): un programa con un módulo presente en Systeme.io.
 */
trait EsquemaCuestionarios
{
    protected Programa $programa;
    protected Modulo $modulo;

    protected function crearEsquemaCuestionarios(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('programa', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('id_systeme_curso')->nullable();
            $table->string('url_publica', 2048)->nullable();
            $table->boolean('systeme_activo')->nullable();
            $table->boolean('systeme_presente')->nullable();
            $table->string('estructura_estado', 30)->nullable();
            $table->dateTime('estructura_confirmada_en')->nullable();
            $table->string('sincronizacion_mensaje', 500)->nullable();
        });
        Schema::create('modulo', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('programa_id');
            $table->string('titulo');
            $table->integer('orden');
            $table->string('id_systeme_modulo')->nullable();
            $table->boolean('systeme_presente')->nullable();
        });
        Schema::create('leccion', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('modulo_id');
            $table->string('titulo');
            $table->integer('orden');
            $table->boolean('systeme_activo')->nullable();
            $table->boolean('systeme_presente')->nullable();
            $table->string('id_systeme_leccion')->nullable();
        });
        Schema::create('persona', function (Blueprint $table) {
            $table->id();
            $table->string('nombres');
            $table->string('apellidos');
            $table->string('email')->nullable();
            $table->string('estado')->nullable();
            $table->string('id_systeme_contacto')->nullable();
            $table->dateTime('anonimizada_en')->nullable();
            $table->dateTime('bloqueada_en')->nullable();
        });
        Schema::create('modulo_completado', function (Blueprint $table) {
            $table->id();
            $table->string('id_systeme_contacto', 64);
            $table->string('id_systeme_modulo', 64);
            $table->unsignedBigInteger('modulo_id')->nullable();
            $table->unsignedBigInteger('persona_id')->nullable();
            $table->dateTime('completado_en');
        });
        Schema::create('usuario', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('persona_id')->nullable();
            $table->string('proveedor_auth');
            $table->string('sujeto_auth');
            $table->boolean('activo')->default(true);
        });
        Schema::create('usuario_rol', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('usuario_id');
            $table->string('rol');
            $table->unsignedBigInteger('empresa_id')->nullable();
            $table->unsignedBigInteger('empresa_scope')->default(0);
        });
        Schema::create('empresa', fn (Blueprint $table) => $table->id());
        (require database_path('migrations/2026_11_25_000100_create_operacion_systeme_table.php'))->up();
        (require database_path('migrations/2026_12_01_000200_create_cuestionario_tables.php'))->up();
        (require database_path('migrations/2026_12_01_000300_create_cuestionario_intento_tables.php'))->up();
        (require database_path('migrations/2026_12_01_000400_add_recordatorio_to_cuestionario_intento.php'))->up();

        $this->programa = (new Programa)->forceFill([
            'nombre' => 'Evolución Consciente', 'systeme_presente' => true, 'url_publica' => 'https://cursos.example.test/evolucion',
            'estructura_estado' => Programa::ESTRUCTURA_COMPLETA, 'estructura_confirmada_en' => now(),
        ]);
        $this->programa->save();
        $this->modulo = Modulo::create(['programa_id' => $this->programa->id, 'titulo' => 'Liderazgo consciente', 'orden' => 1, 'id_systeme_modulo' => '2700001']);
        $this->modulo->systeme_presente = true;
        $this->modulo->save();
    }

    protected function usuario(string $rol): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $usuario = Usuario::create(['proveedor_auth' => 'local', 'sujeto_auth' => (string) $user->id, 'activo' => true]);
        UsuarioRol::create(['usuario_id' => $usuario->id, 'rol' => $rol]);

        return $user;
    }
}
