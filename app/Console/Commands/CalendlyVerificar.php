<?php

namespace App\Console\Commands;

use App\Services\Calendly\CalendlyClient;
use Illuminate\Console\Command;

/**
 * Revisa la configuración de Calendly sin mostrar secretos: variables presentes y, con el token,
 * qué permite la cuenta (usuario, tipo de evento de 45 minutos, zona horaria y webhooks).
 * Solo hace consultas de lectura.
 */
class CalendlyVerificar extends Command
{
    protected $signature = 'calendly:verificar';

    protected $description = 'Verifica la configuración de Calendly (solo lectura, sin mostrar secretos)';

    public function handle(): int
    {
        $eventoUrl = (string) config('services.calendly.event_url');
        $duracion = (int) config('services.calendly.duration_minutes', 45);
        $zona = (string) config('services.calendly.timezone', 'America/Santiago');
        $problemas = 0;

        $this->line('Variables:');
        $this->estado('CALENDLY_EVENT_URL', str_starts_with($eventoUrl, 'https://calendly.com/'), 'debe ser el enlace https://calendly.com/… del evento de Jorge') || $problemas++;
        $this->estado('CALENDLY_WEBHOOK_SIGNING_KEY', filled(config('services.calendly.webhook_signing_key')), 'sin ella el webhook responde 503 y no se registran reservas') || $problemas++;
        $tieneToken = $this->estado('CALENDLY_PERSONAL_ACCESS_TOKEN', filled(config('services.calendly.token')), 'necesario para verificar la cuenta, registrar el webhook y cancelar desde el panel');
        $tieneToken || $problemas++;

        if (! $tieneToken) {
            $this->newLine();
            $this->warn('Sin token no se puede revisar la cuenta de Calendly. Crea uno en Calendly › Integraciones › API y webhooks.');

            return self::FAILURE;
        }

        $cliente = CalendlyClient::desdeConfig();
        $yo = $cliente->usuarioActual();
        if (! $yo->successful()) {
            $this->error('El token no fue aceptado por Calendly (HTTP ' . $yo->status() . '). Revisa que esté vigente y tenga el scope users:read.');

            return self::FAILURE;
        }

        $usuario = (array) $yo->json('resource');
        $this->newLine();
        $this->line('Cuenta:');
        $this->line('  · Usuario: ' . ($usuario['name'] ?? '—') . ' · zona horaria ' . ($usuario['timezone'] ?? '—'));
        if (($usuario['timezone'] ?? null) !== $zona) {
            $this->warn("  ! La zona horaria de la cuenta no es {$zona}. Ajústala en Calendly › Disponibilidad.");
            $problemas++;
        }

        $tipos = $cliente->tiposDeEvento((string) ($usuario['uri'] ?? ''));
        if (! $tipos->successful()) {
            $this->warn('  ! No se pudieron leer los tipos de evento (HTTP ' . $tipos->status() . '; scope event_types:read).');
            $problemas++;
        } else {
            $evento = collect($tipos->json('collection', []))
                ->first(fn ($t) => rtrim((string) ($t['scheduling_url'] ?? ''), '/') === rtrim(strtok($eventoUrl, '?') ?: '', '/'));
            if ($evento === null) {
                $this->warn('  ! CALENDLY_EVENT_URL no corresponde a ningún tipo de evento de esta cuenta.');
                $problemas++;
            } else {
                $this->line('  · Evento: ' . ($evento['name'] ?? '—') . ' · ' . ($evento['duration'] ?? '?') . ' min · ' . (($evento['active'] ?? false) ? 'activo' : 'inactivo'));
                if ((int) ($evento['duration'] ?? 0) !== $duracion) {
                    $this->warn("  ! La duración debe ser {$duracion} minutos.");
                    $problemas++;
                }
                if (! ($evento['active'] ?? false)) {
                    $this->warn('  ! El tipo de evento está inactivo.');
                    $problemas++;
                }
            }
        }

        $subs = $cliente->suscripciones((string) ($usuario['current_organization'] ?? ''), (string) ($usuario['uri'] ?? ''));
        if ($subs->status() === 403) {
            $this->warn('  ! La cuenta o el token no permiten webhooks (HTTP 403). Revisa el plan y el scope webhooks:read.');
            $problemas++;
        } elseif ($subs->successful()) {
            $this->line('  · Acceso a webhooks: sí (lectura de suscripciones permitida)');
            // Cualquier suscripción hacia /webhooks/calendly (APP_URL o un túnel como ngrok)
            $propias = collect($subs->json('collection', []))
                ->filter(fn ($s) => str_ends_with(rtrim((string) ($s['callback_url'] ?? ''), '/'), '/webhooks/calendly'));
            foreach ($propias as $s) {
                $this->line('  · Webhook registrado hacia ' . $s['callback_url'] . ' (' . ($s['state'] ?? '?') . ')');
            }
            if ($propias->isEmpty()) {
                $this->line('  · Webhook hacia /webhooks/calendly: no registrado');
                $this->line('    Regístralo con: php artisan calendly:registrar-webhook --ngrok (o con la URL HTTPS pública)');
                $problemas++;
            } elseif (! $propias->contains(fn ($s) => ($s['state'] ?? '') === 'active')) {
                $this->warn('  ! Ninguna suscripción está activa.');
                $problemas++;
            }
        }

        $this->newLine();
        $this->line('Revisa en Calendly (la API no expone todo): horario laboral, aviso mínimo, margen entre reuniones y Google Calendar conectado con «Check for conflicts».');

        return $problemas === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function estado(string $variable, bool $ok, string $ayuda): bool
    {
        $ok ? $this->line("  ✓ {$variable}") : $this->warn("  ✗ {$variable}: {$ayuda}");

        return $ok;
    }
}
