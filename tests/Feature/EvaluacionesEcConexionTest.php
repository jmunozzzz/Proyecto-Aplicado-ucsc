<?php

namespace Tests\Feature;

use App\Services\EvaluacionesEc\ClienteEvaluacionesEc;
use App\Services\EvaluacionesEc\EvaluacionesEcException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Lectura del doGet de Evolución Consciente (Apps Script) y comandos ec:probar-conexion / ec:generar-token. */
class EvaluacionesEcConexionTest extends TestCase
{
    private const URL = 'https://script.google.com/macros/s/ficticio/exec';
    private const TOKEN = 'token-de-prueba-0123456789abcdef0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.evaluaciones_ec.url' => self::URL, 'services.evaluaciones_ec.token' => self::TOKEN, 'services.evaluaciones_ec.timeout' => 5]);
    }

    private function respuestaOk(): array
    {
        return [
            'ok' => true, 'version' => 1, 'generado_en' => '2026-12-10T15:00:00.000Z',
            'quizzes' => [
                'encabezados_dimensiones' => ['Dim 1', 'Puntaje dim 1', 'Nivel dim 1'],
                'filas' => [
                    ['id' => 'EC-0004', 'correo' => 'ana@meneghello.test', 'modulo' => 'El Gobernador', 'medicion' => 'Inicial', 'puntaje' => 80, 'validacion' => 'Aprobado'],
                    ['id' => 'EC-0005', 'correo' => 'luis@meneghello.test', 'modulo' => 'El Analista', 'medicion' => 'Inicial', 'puntaje' => 60, 'validacion' => 'Pendiente'],
                ],
            ],
            'liderazgo' => [
                'dimensiones' => [['codigo' => 'D01', 'nombre' => 'Representación del equipo'], ['codigo' => 'D02', 'nombre' => 'Tolerancia a la incertidumbre']],
                'filas' => [['id' => 'LID-0005', 'correo' => 'ana@meneghello.test', 'validacion' => 'Pendiente', 'dimensiones' => ['D01' => 75.0, 'D02' => 58.3]]],
            ],
        ];
    }

    public function test_lee_el_resumen_con_el_token_y_solo_por_get(): void
    {
        Http::fake([self::URL . '*' => Http::response($this->respuestaOk())]);

        $datos = (new ClienteEvaluacionesEc())->obtener();

        $this->assertCount(2, $datos['quizzes']['filas']);
        $this->assertSame('D01', $datos['liderazgo']['dimensiones'][0]['codigo']);
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && str_starts_with($r->url(), self::URL) && $r['token'] === self::TOKEN);
        Http::assertSentCount(1);
    }

    public function test_errores_con_mensajes_claros_y_sin_mostrar_el_token(): void
    {
        $casos = [
            [Http::response(['ok' => false, 'error' => 'no_autorizado']), 'rechazó el token'],
            [Http::response('<html>Iniciar sesión</html>', 200, ['Content-Type' => 'text/html']), 'acceso para «Cualquier persona»'],
            [Http::response(['ok' => false, 'error' => 'error_lectura', 'detalle' => 'No existe la hoja Base liderazgo ' . self::TOKEN]), 'No existe la hoja Base liderazgo [oculto]'],
            [Http::response(['ok' => true, 'version' => 2, 'quizzes' => ['filas' => []], 'liderazgo' => ['filas' => []]]), 'actualiza la función doGet'],
        ];

        $secuencia = Http::sequence();
        foreach ($casos as [$respuesta]) {
            $secuencia->pushResponse($respuesta);
        }
        Http::fake([self::URL . '*' => $secuencia]);

        foreach ($casos as [, $esperado]) {
            try {
                (new ClienteEvaluacionesEc())->obtener();
                $this->fail("Debió fallar: {$esperado}");
            } catch (EvaluacionesEcException $e) {
                $this->assertStringContainsString($esperado, $e->getMessage());
                $this->assertStringNotContainsString(self::TOKEN, $e->getMessage());
            }
        }

        $this->expectExceptionMessage('debe ser la URL de la aplicación web de Apps Script');
        (new ClienteEvaluacionesEc('https://otro-sitio.test/exec', self::TOKEN))->obtener();
    }

    public function test_sin_configuracion_no_hace_peticiones(): void
    {
        Http::fake();
        $this->assertFalse((new ClienteEvaluacionesEc('', ''))->configurado());

        config(['services.evaluaciones_ec.token' => '']);
        $this->artisan('ec:probar-conexion')->expectsOutputToContain('Faltan EC_APPS_SCRIPT_URL o EC_APPS_SCRIPT_TOKEN')->assertFailed();
        Http::assertNothingSent();
    }

    public function test_comando_muestra_conteos_y_dimensiones_sin_correos(): void
    {
        Http::fake([self::URL . '*' => Http::response($this->respuestaOk())]);

        $this->artisan('ec:probar-conexion')
            ->expectsOutput('Quizzes activos: 2')
            ->expectsOutput('  Por módulo: El Analista: 1 · El Gobernador: 1')
            ->expectsOutput('  Por validación: Aprobado: 1 · Pendiente: 1')
            ->expectsOutput('  Dimensiones: D01 Representación del equipo | D02 Tolerancia a la incertidumbre')
            ->doesntExpectOutputToContain('@meneghello.test')
            ->expectsOutputToContain('Conexión correcta (solo lectura)')
            ->assertSuccessful();
    }

    public function test_generar_token_lo_guarda_en_el_env_y_no_lo_reemplaza_sin_pedirlo(): void
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ec-env-' . uniqid();
        mkdir($dir);
        file_put_contents($dir . '/.env', "APP_NAME=Prueba\nEC_APPS_SCRIPT_TOKEN=\n");
        $this->app->useEnvironmentPath($dir);
        $this->app->loadEnvironmentFrom('.env');

        try {
            $this->artisan('ec:generar-token')->expectsOutputToContain('Token guardado en el .env')->assertSuccessful();
            $contenido = file_get_contents($dir . '/.env');
            $this->assertMatchesRegularExpression('/^EC_APPS_SCRIPT_TOKEN=[0-9a-f]{64}$/m', $contenido);
            $this->assertStringContainsString('APP_NAME=Prueba', $contenido);

            $this->artisan('ec:generar-token')->expectsOutputToContain('Ya hay un EC_APPS_SCRIPT_TOKEN')->assertFailed();
            $this->assertSame($contenido, file_get_contents($dir . '/.env'));

            $this->artisan('ec:generar-token', ['--reemplazar' => true])->assertSuccessful();
            $this->assertNotSame($contenido, file_get_contents($dir . '/.env'));
            $this->assertSame(1, substr_count(file_get_contents($dir . '/.env'), 'EC_APPS_SCRIPT_TOKEN='));
        } finally {
            @unlink($dir . '/.env');
            @rmdir($dir);
        }
    }
}
