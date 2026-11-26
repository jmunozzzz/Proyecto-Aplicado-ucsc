<?php

namespace App\Console\Commands;

use App\Services\Calendly\CalendlyClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Crea la suscripción de webhooks de Calendly (invitee.created e invitee.canceled) apuntando a
 * /webhooks/calendly, con CALENDLY_WEBHOOK_SIGNING_KEY como clave de firma.
 *
 * Antes de crear revisa las suscripciones existentes para no duplicar: si ya hay una activa hacia la
 * misma URL no crea nada, y las que apuntan a otra URL de este endpoint (p. ej. un túnel de ngrok
 * anterior) solo se eliminan con --eliminar-anteriores y confirmación. Modifica la cuenta de
 * Calendly, por eso pide confirmación en cada cambio.
 */
class CalendlyRegistrarWebhook extends Command
{
    protected $signature = 'calendly:registrar-webhook
        {url? : URL HTTPS pública del webhook (por defecto APP_URL + /webhooks/calendly)}
        {--ngrok : Usa la URL HTTPS del túnel de ngrok activo (API local en 127.0.0.1:4040)}
        {--revisar : Solo muestra lo que se haría, sin crear ni eliminar nada}
        {--eliminar-anteriores : Elimina (con confirmación) suscripciones hacia otras URLs de /webhooks/calendly}';

    protected $description = 'Registra en Calendly el webhook de reservas y cancelaciones, sin duplicar suscripciones';

    private const EVENTOS = ['invitee.created', 'invitee.canceled'];

    public function handle(): int
    {
        $cliente = CalendlyClient::desdeConfig();
        $clave = (string) config('services.calendly.webhook_signing_key');

        if (! $cliente->configurado() || $clave === '') {
            $this->error('Faltan CALENDLY_PERSONAL_ACCESS_TOKEN o CALENDLY_WEBHOOK_SIGNING_KEY.');

            return self::FAILURE;
        }

        $url = $this->resolverUrl();
        if ($url === null) {
            return self::FAILURE;
        }
        if (! str_starts_with($url, 'https://') || str_contains($url, 'localhost') || str_contains($url, '127.0.0.1')) {
            $this->error("La URL debe ser HTTPS y pública (p. ej. la de ngrok): {$url}");

            return self::FAILURE;
        }
        $this->line("URL del webhook: {$url}");

        $yo = $cliente->usuarioActual();
        if (! $yo->successful()) {
            $this->error('El token no fue aceptado por Calendly (HTTP ' . $yo->status() . ').');

            return self::FAILURE;
        }
        $usuario = (array) $yo->json('resource');
        $organizacion = (string) ($usuario['current_organization'] ?? '');
        $usuarioUri = (string) ($usuario['uri'] ?? '');

        $lista = $cliente->suscripciones($organizacion, $usuarioUri);
        if (! $lista->successful()) {
            $this->error('No se pudieron leer las suscripciones existentes (HTTP ' . $lista->status() . '): '
                . mb_substr((string) ($lista->json('message') ?? ''), 0, 200));
            $this->line('Sin esa revisión no se crea nada, para evitar duplicados.');

            return self::FAILURE;
        }

        $propias = collect((array) $lista->json('collection'))
            ->filter(fn ($s) => str_ends_with(rtrim((string) ($s['callback_url'] ?? ''), '/'), '/webhooks/calendly'));
        $misma = $propias->filter(fn ($s) => rtrim((string) $s['callback_url'], '/') === rtrim($url, '/'));
        $anteriores = $propias->reject(fn ($s) => rtrim((string) $s['callback_url'], '/') === rtrim($url, '/'));

        $this->line('Suscripciones existentes hacia /webhooks/calendly: ' . $propias->count());
        foreach ($propias as $s) {
            $this->line('  · ' . $s['callback_url'] . ' — ' . ($s['state'] ?? '?') . ' — ' . implode(', ', (array) ($s['events'] ?? [])));
        }

        $resultado = self::SUCCESS;

        // Suscripciones de túneles anteriores: Calendly seguiría intentando entregarles los eventos
        if ($anteriores->isNotEmpty()) {
            if (! $this->option('eliminar-anteriores')) {
                $this->warn('Hay ' . $anteriores->count() . ' suscripción(es) hacia otra URL de este endpoint. '
                    . 'No se tocan; usa --eliminar-anteriores para quitarlas.');
            } elseif ($this->option('revisar')) {
                $this->line('[revisar] Se eliminarían ' . $anteriores->count() . ' suscripción(es) anteriores.');
            } else {
                foreach ($anteriores as $s) {
                    if (! $this->confirm('¿Eliminar en Calendly la suscripción hacia ' . $s['callback_url'] . '?')) {
                        continue;
                    }
                    $borrado = $cliente->eliminarSuscripcion((string) $s['uri']);
                    if ($borrado->successful()) {
                        $this->info('Eliminada: ' . $s['callback_url']);
                    } else {
                        $this->error('Calendly no eliminó la suscripción (HTTP ' . $borrado->status() . ').');
                        $resultado = self::FAILURE;
                    }
                }
            }
        }

        // Ya existe hacia la misma URL: no se duplica
        if ($misma->isNotEmpty()) {
            $activa = $misma->first(fn ($s) => ($s['state'] ?? '') === 'active');
            if ($activa === null) {
                $this->warn('Ya existe una suscripción hacia esta URL, pero no está activa (Calendly la desactiva tras fallos repetidos). '
                    . 'Elimínala en Calendly o con la API y vuelve a ejecutar este comando.');

                return self::FAILURE;
            }
            $faltan = array_diff(self::EVENTOS, (array) ($activa['events'] ?? []));
            if ($faltan !== []) {
                $this->warn('La suscripción existente no incluye: ' . implode(', ', $faltan) . '. Elimínala y vuelve a registrarla.');

                return self::FAILURE;
            }
            $this->info('Ya existe una suscripción activa hacia esta URL. No se crea otra.');
            $this->line('Si cambiaste CALENDLY_WEBHOOK_SIGNING_KEY después de crearla, elimínala y vuelve a registrarla: Calendly firma con la clave que recibió al crearla.');

            return $resultado;
        }

        if ($this->option('revisar')) {
            $this->line('[revisar] Se crearía una suscripción (scope user, eventos ' . implode(', ', self::EVENTOS) . ') hacia ' . $url . '.');

            return $resultado;
        }

        if (! $this->confirm("Se creará en Calendly una suscripción de webhooks hacia {$url}. ¿Continuar?")) {
            return self::FAILURE;
        }

        $respuesta = $cliente->crearSuscripcion($url, $organizacion, $usuarioUri, $clave);
        if ($respuesta->status() === 409) {
            $this->info('Calendly indica que ya existe un webhook para esa URL. No se creó otro.');

            return $resultado;
        }
        if (! $respuesta->successful()) {
            $this->error('Calendly rechazó la suscripción (HTTP ' . $respuesta->status() . '): ' . mb_substr((string) ($respuesta->json('message') ?? ''), 0, 200));

            return self::FAILURE;
        }

        $this->info('Webhook registrado: ' . ($respuesta->json('resource.state') ?? 'activo') . '.');

        return $resultado;
    }

    /** URL indicada, la del túnel de ngrok activo (--ngrok) o la de APP_URL. */
    private function resolverUrl(): ?string
    {
        if ($this->argument('url')) {
            return (string) $this->argument('url');
        }
        if (! $this->option('ngrok')) {
            return route('webhooks.calendly');
        }

        try {
            $tuneles = Http::timeout(3)->acceptJson()->get('http://127.0.0.1:4040/api/tunnels');
        } catch (\Throwable) {
            $this->error('ngrok no responde en 127.0.0.1:4040. Inícialo con: ngrok http 8000');

            return null;
        }
        $publica = collect((array) $tuneles->json('tunnels'))
            ->pluck('public_url')
            ->first(fn ($u) => is_string($u) && str_starts_with($u, 'https://'));
        if ($publica === null) {
            $this->error('No hay un túnel HTTPS activo en ngrok.');

            return null;
        }

        return rtrim($publica, '/') . '/webhooks/calendly';
    }
}
