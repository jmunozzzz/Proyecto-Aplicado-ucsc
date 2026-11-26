<?php

namespace App\Services\Calendly;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cliente mínimo de la API v2 de Calendly (token de acceso personal, Bearer).
 * Solo expone las operaciones oficiales que usa el panel: identificar la cuenta, revisar tipos de
 * evento y suscripciones, registrar el webhook y cancelar un evento programado.
 */
class CalendlyClient
{
    public function __construct(private readonly ?string $token = null)
    {
    }

    public static function desdeConfig(): self
    {
        return new self(config('services.calendly.token'));
    }

    public function configurado(): bool
    {
        return is_string($this->token) && $this->token !== '';
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl((string) config('services.calendly.api_base', 'https://api.calendly.com'))
            ->withToken((string) $this->token)
            ->acceptJson()
            ->timeout(15);
    }

    /** GET /users/me (scope users:read): usuario y organización del token. */
    public function usuarioActual(): Response
    {
        return $this->http()->get('/users/me');
    }

    /** GET /event_types?user=… (scope event_types:read). */
    public function tiposDeEvento(string $usuarioUri): Response
    {
        return $this->http()->get('/event_types', ['user' => $usuarioUri, 'count' => 100]);
    }

    /** GET /webhook_subscriptions (scope webhooks:read). */
    public function suscripciones(string $organizacionUri, string $usuarioUri): Response
    {
        return $this->http()->get('/webhook_subscriptions', [
            'organization' => $organizacionUri, 'user' => $usuarioUri, 'scope' => 'user', 'count' => 100,
        ]);
    }

    /** DELETE /webhook_subscriptions/{uuid} (scope webhooks:write). */
    public function eliminarSuscripcion(string $suscripcionUri): Response
    {
        return $this->http()->delete('/webhook_subscriptions/' . rawurlencode(basename($suscripcionUri)));
    }

    /** POST /webhook_subscriptions (scope webhooks:write). */
    public function crearSuscripcion(string $url, string $organizacionUri, string $usuarioUri, string $claveFirma): Response
    {
        return $this->http()->post('/webhook_subscriptions', [
            'url'          => $url,
            'events'       => ['invitee.created', 'invitee.canceled'],
            'organization' => $organizacionUri,
            'user'         => $usuarioUri,
            'scope'        => 'user',
            'signing_key'  => $claveFirma,
        ]);
    }

    /** POST /scheduled_events/{uuid}/cancellation (scope scheduled_events:write). Calendly avisa al invitado. */
    public function cancelarEvento(string $uuidEvento, string $motivo): Response
    {
        return $this->http()->post('/scheduled_events/' . rawurlencode($uuidEvento) . '/cancellation', [
            'reason' => $motivo,
        ]);
    }
}
