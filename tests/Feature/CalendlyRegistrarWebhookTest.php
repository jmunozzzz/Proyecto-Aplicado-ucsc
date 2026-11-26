<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** calendly:registrar-webhook con la API de Calendly y ngrok simuladas (datos ficticios). */
class CalendlyRegistrarWebhookTest extends TestCase
{
    private const TUNEL = 'https://tunel-ficticio.ngrok-free.dev';
    private const URL = self::TUNEL . '/webhooks/calendly';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.calendly.token' => 'token-ficticio',
            'services.calendly.webhook_signing_key' => str_repeat('a', 64),
        ]);
    }

    private function fakeCalendly(array $suscripciones, int $estadoCreacion = 201): void
    {
        Http::fake([
            '127.0.0.1:4040/api/tunnels' => Http::response(['tunnels' => [
                ['proto' => 'https', 'public_url' => self::TUNEL],
            ]]),
            'api.calendly.com/users/me' => Http::response(['resource' => [
                'uri' => 'https://api.calendly.com/users/U1', 'current_organization' => 'https://api.calendly.com/organizations/O1',
            ]]),
            'api.calendly.com/webhook_subscriptions?*' => Http::response(['collection' => $suscripciones]),
            'api.calendly.com/webhook_subscriptions/*' => Http::response(null, 204),
            'api.calendly.com/webhook_subscriptions' => Http::response(['resource' => ['state' => 'active']], $estadoCreacion),
        ]);
    }

    private function suscripcion(string $url, string $estado = 'active', string $id = 'S1'): array
    {
        return ['uri' => "https://api.calendly.com/webhook_subscriptions/{$id}", 'callback_url' => $url,
            'state' => $estado, 'events' => ['invitee.created', 'invitee.canceled']];
    }

    private function creaciones(): int
    {
        return Http::recorded(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/webhook_subscriptions'))->count();
    }

    public function test_crea_la_suscripcion_con_la_url_de_ngrok_tras_confirmar(): void
    {
        $this->fakeCalendly([]);

        $this->artisan('calendly:registrar-webhook', ['--ngrok' => true])
            ->expectsOutputToContain('URL del webhook: ' . self::URL)
            ->expectsConfirmation('Se creará en Calendly una suscripción de webhooks hacia ' . self::URL . '. ¿Continuar?', 'yes')
            ->expectsOutputToContain('Webhook registrado')
            ->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/webhook_subscriptions')
            && $r['url'] === self::URL && $r['scope'] === 'user' && $r['signing_key'] === str_repeat('a', 64)
            && $r['events'] === ['invitee.created', 'invitee.canceled']);
    }

    public function test_no_duplica_si_ya_existe_una_activa_hacia_la_misma_url(): void
    {
        $this->fakeCalendly([$this->suscripcion(self::URL)]);

        $this->artisan('calendly:registrar-webhook', ['--ngrok' => true])
            ->expectsOutputToContain('Ya existe una suscripción activa hacia esta URL. No se crea otra.')
            ->assertSuccessful();

        $this->assertSame(0, $this->creaciones());
    }

    public function test_avisa_si_la_existente_esta_desactivada_y_no_crea_otra(): void
    {
        $this->fakeCalendly([$this->suscripcion(self::URL, 'disabled')]);

        $this->artisan('calendly:registrar-webhook', ['--ngrok' => true])
            ->expectsOutputToContain('no está activa')
            ->assertFailed();

        $this->assertSame(0, $this->creaciones());
    }

    public function test_revisar_no_crea_ni_elimina(): void
    {
        $this->fakeCalendly([$this->suscripcion('https://tunel-viejo.ngrok-free.dev/webhooks/calendly')]);

        $this->artisan('calendly:registrar-webhook', ['--ngrok' => true, '--revisar' => true, '--eliminar-anteriores' => true])
            ->expectsOutputToContain('[revisar] Se eliminarían 1')
            ->expectsOutputToContain('[revisar] Se crearía una suscripción')
            ->assertSuccessful();

        $this->assertSame(0, $this->creaciones());
        Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE');
    }

    public function test_las_de_tuneles_anteriores_solo_se_eliminan_con_opcion_y_confirmacion(): void
    {
        $vieja = 'https://tunel-viejo.ngrok-free.dev/webhooks/calendly';
        $this->fakeCalendly([$this->suscripcion($vieja, 'active', 'VIEJA'), $this->suscripcion('https://otra-app.test/hook', 'active', 'AJENA')]);

        // Sin la opción: solo avisa y crea la nueva
        $this->artisan('calendly:registrar-webhook', ['--ngrok' => true])
            ->expectsOutputToContain('Hay 1 suscripción(es) hacia otra URL')
            ->expectsConfirmation('Se creará en Calendly una suscripción de webhooks hacia ' . self::URL . '. ¿Continuar?', 'yes')
            ->assertSuccessful();
        Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE');

        // Con la opción: pide confirmación y elimina solo la de este endpoint
        $this->artisan('calendly:registrar-webhook', ['--ngrok' => true, '--eliminar-anteriores' => true])
            ->expectsConfirmation("¿Eliminar en Calendly la suscripción hacia {$vieja}?", 'yes')
            ->expectsConfirmation('Se creará en Calendly una suscripción de webhooks hacia ' . self::URL . '. ¿Continuar?', 'no')
            ->assertFailed();
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/webhook_subscriptions/VIEJA'));
        Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE' && str_contains($r->url(), 'AJENA'));
    }

    public function test_no_crea_si_no_puede_leer_las_suscripciones(): void
    {
        Http::fake([
            '127.0.0.1:4040/api/tunnels' => Http::response(['tunnels' => [['proto' => 'https', 'public_url' => self::TUNEL]]]),
            'api.calendly.com/users/me' => Http::response(['resource' => ['uri' => 'u', 'current_organization' => 'o']]),
            'api.calendly.com/webhook_subscriptions?*' => Http::response(['message' => 'Permission denied'], 403),
        ]);

        $this->artisan('calendly:registrar-webhook', ['--ngrok' => true])
            ->expectsOutputToContain('No se pudieron leer las suscripciones existentes (HTTP 403)')
            ->assertFailed();

        $this->assertSame(0, $this->creaciones());
    }

    public function test_falla_sin_tunel_de_ngrok(): void
    {
        Http::fake(['127.0.0.1:4040/api/tunnels' => Http::response(['tunnels' => []])]);

        $this->artisan('calendly:registrar-webhook', ['--ngrok' => true])
            ->expectsOutputToContain('No hay un túnel HTTPS activo en ngrok.')
            ->assertFailed();
    }
}
