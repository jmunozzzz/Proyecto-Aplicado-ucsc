<?php

namespace App\Console\Commands;

use App\Services\Systeme\SystemeClient;
use App\Services\Systeme\SystemeException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Registra en Systeme.io el webhook de desarrolladores hacia /webhooks/systeme/eventos
 * (CONTACT_TAG_ADDED, CONTACT_TAG_REMOVED, SALE_NEW, SALE_CANCELED), firmado con
 * SYSTEME_WEBHOOK_SECRET. Primero lista los existentes: si ya hay uno hacia la misma URL no crea
 * otro, y los que apuntan a otra URL de este endpoint (p. ej. un túnel de ngrok anterior) solo
 * se eliminan con --eliminar-anteriores y confirmación. Modifica la cuenta de Systeme.io, por eso
 * pide confirmación en cada cambio. Systeme.io admite un máximo de 10 webhooks por cuenta.
 */
class SystemeRegistrarWebhook extends Command
{
    protected $signature = 'systeme:registrar-webhook
        {url? : URL HTTPS pública del webhook (por defecto APP_URL + /webhooks/systeme/eventos)}
        {--ngrok : Usa la URL HTTPS del túnel de ngrok activo (API local en 127.0.0.1:4040)}
        {--revisar : Solo lista los webhooks y muestra lo que se haría, sin crear ni eliminar nada}
        {--eliminar-anteriores : Elimina (con confirmación) webhooks hacia otras URLs de /webhooks/systeme/eventos}';

    protected $description = 'Registra en Systeme.io el webhook firmado de etiquetas y ventas, sin duplicarlo';

    public const EVENTOS = ['CONTACT_TAG_ADDED', 'CONTACT_TAG_REMOVED', 'SALE_NEW', 'SALE_CANCELED'];
    public const NOMBRE = 'NeuroManagement · panel (etiquetas y ventas)';

    public function handle(SystemeClient $cliente): int
    {
        $secreto = (string) config('services.systeme.eventos_secret');
        if (! $cliente->isConfigured() || $secreto === '') {
            $this->error('Faltan SYSTEME_API_KEY o SYSTEME_WEBHOOK_SECRET en el .env.');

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

        try {
            $webhooks = $cliente->listarWebhooks();
        } catch (SystemeException $e) {
            $this->error('No se pudieron leer los webhooks existentes: ' . $e->getMessage());
            $this->line('Sin esa revisión no se crea nada, para evitar duplicados.');

            return self::FAILURE;
        }

        $normalizar = fn ($u) => rtrim((string) $u, '/');
        $propios = collect($webhooks)->filter(fn ($w) => str_ends_with($normalizar($w['url'] ?? ''), '/webhooks/systeme/eventos'));
        $misma = $propios->filter(fn ($w) => $normalizar($w['url']) === $normalizar($url));
        $anteriores = $propios->reject(fn ($w) => $normalizar($w['url']) === $normalizar($url));

        $this->line('Webhooks en la cuenta: ' . count($webhooks) . ' de 10 · hacia /webhooks/systeme/eventos: ' . $propios->count());
        foreach ($propios as $w) {
            $eventos = collect((array) ($w['subscriptions'] ?? []))->map(fn ($s) => is_array($s) ? ($s['event'] ?? '?') . (! empty($s['disabledAt']) ? ' (desactivado)' : '') : $s)->implode(', ');
            $this->line('  · #' . ($w['id'] ?? '?') . ' ' . $w['url'] . ' — ' . (($w['active'] ?? true) ? 'activo' : 'inactivo') . ' — ' . $eventos);
        }

        $resultado = self::SUCCESS;

        if ($anteriores->isNotEmpty()) {
            if (! $this->option('eliminar-anteriores')) {
                $this->warn('Hay ' . $anteriores->count() . ' webhook(s) hacia otra URL de este endpoint. No se tocan; usa --eliminar-anteriores para quitarlos.');
            } elseif ($this->option('revisar')) {
                $this->line('[revisar] Se eliminarían ' . $anteriores->count() . ' webhook(s) anteriores.');
            } else {
                foreach ($anteriores as $w) {
                    if (! $this->confirm('¿Eliminar en Systeme.io el webhook hacia ' . $w['url'] . '?')) {
                        continue;
                    }
                    try {
                        $cliente->eliminarWebhook((string) $w['id']);
                        $this->info('Eliminado: ' . $w['url']);
                    } catch (SystemeException $e) {
                        $this->error('Systeme.io no eliminó el webhook: ' . $e->getMessage());
                        $resultado = self::FAILURE;
                    }
                }
            }
        }

        if ($misma->isNotEmpty()) {
            $w = $misma->first();
            $activos = collect((array) ($w['subscriptions'] ?? []))->filter(fn ($s) => is_array($s) ? empty($s['disabledAt']) : true)
                ->map(fn ($s) => is_array($s) ? $s['event'] : $s)->all();
            $faltan = array_diff(self::EVENTOS, $activos);
            if (! ($w['active'] ?? true) || $faltan !== []) {
                $this->warn('Ya existe un webhook hacia esta URL, pero ' . (! ($w['active'] ?? true) ? 'está inactivo' : 'le faltan o tiene desactivados: ' . implode(', ', $faltan))
                    . '. Systeme.io desactiva suscripciones con menos de 80 % de entregas exitosas: reactívalo en Systeme.io o elimínalo y vuelve a ejecutar este comando.');

                return self::FAILURE;
            }
            $this->info('Ya existe un webhook activo hacia esta URL. No se crea otro.');
            $this->line('Si cambiaste SYSTEME_WEBHOOK_SECRET después de crearlo, elimínalo y vuelve a registrarlo: Systeme.io firma con el secreto que recibió al crearlo.');

            return $resultado;
        }

        if (count($webhooks) - ($this->option('eliminar-anteriores') && ! $this->option('revisar') ? $anteriores->count() : 0) >= 10) {
            $this->error('La cuenta ya tiene 10 webhooks (el máximo de Systeme.io). Elimina alguno antes de registrar este.');

            return self::FAILURE;
        }

        if ($this->option('revisar')) {
            $this->line('[revisar] Se crearía el webhook «' . self::NOMBRE . '» (' . implode(', ', self::EVENTOS) . ') hacia ' . $url . '.');

            return $resultado;
        }

        if (! $this->confirm("Se creará en Systeme.io un webhook firmado hacia {$url} con los eventos " . implode(', ', self::EVENTOS) . '. ¿Continuar?')) {
            return self::FAILURE;
        }

        $suscripciones = $this->suscripciones();
        $this->line('Versiones de esquema: ' . collect($suscripciones)->map(fn ($v, $e) => "{$e} v{$v}")->implode(', '));

        // Si Systeme.io exige otra versión para algún evento («Use the latest supported version N»),
        // se ajusta solo ese evento y se reintenta (como máximo una vez por evento).
        for ($intento = 0; $intento <= count(self::EVENTOS); $intento++) {
            try {
                $creado = $cliente->crearWebhook(self::NOMBRE, $url, $secreto, $suscripciones);
                break;
            } catch (SystemeException $e) {
                $ajuste = $e->status === 422 ? $this->versionExigida($e->getMessage(), $suscripciones) : null;
                if ($ajuste === null) {
                    $this->error('Systeme.io rechazó el webhook: ' . $e->getMessage());

                    return self::FAILURE;
                }
                [$evento, $version] = $ajuste;
                $this->warn("Systeme.io exige la versión {$version} para {$evento}: se ajusta y se reintenta. Actualiza services.systeme.webhook_versiones.");
                $suscripciones[$evento] = $version;
            }
        }

        if (! isset($creado)) {
            $this->error('Systeme.io siguió rechazando las versiones de esquema. Revisa config/services.php (webhook_versiones).');

            return self::FAILURE;
        }

        $this->info('Webhook registrado' . (isset($creado['id']) ? ' (#' . $creado['id'] . ')' : '') . ': '
            . collect($suscripciones)->map(fn ($v, $e) => "{$e} v{$v}")->implode(', ') . '.');

        return $resultado;
    }

    /** @return array<string, int> evento => versión de esquema (config/services.php) */
    private function suscripciones(): array
    {
        $versiones = (array) config('services.systeme.webhook_versiones', []);

        return collect(self::EVENTOS)->mapWithKeys(fn ($e) => [$e => max(1, (int) ($versiones[$e] ?? 1))])->all();
    }

    /**
     * Lee de un 422 de Systeme.io la versión exigida para una suscripción, p. ej.:
     * «subscriptions[2].schemaVersion: Cannot create new subscription for event SALE_NEW with schema
     * version 1. Use the latest supported version 2.»
     *
     * @return array{0: string, 1: int}|null
     */
    private function versionExigida(string $mensaje, array $suscripciones): ?array
    {
        if (! preg_match('/subscriptions\[(\d+)\]\.schemaVersion.*?version\s+(\d+)\s*\.?\s*$/is', $mensaje, $m)
            && ! preg_match('/subscriptions\[(\d+)\]\.schemaVersion.*supported version (\d+)/is', $mensaje, $m)) {
            return null;
        }
        $eventos = array_keys($suscripciones);
        $evento = $eventos[(int) $m[1]] ?? null;
        if (preg_match('/for event ([A-Z_]+)/', $mensaje, $e) && isset($suscripciones[$e[1]])) {
            $evento = $e[1];
        }
        $version = (int) $m[2];

        // Solo se ajusta si cambia algo (evita reintentar en círculos)
        return $evento !== null && $version > 0 && $suscripciones[$evento] !== $version ? [$evento, $version] : null;
    }

    /** URL indicada, la del túnel de ngrok activo (--ngrok) o la de APP_URL. */
    private function resolverUrl(): ?string
    {
        if ($this->argument('url')) {
            return (string) $this->argument('url');
        }
        if (! $this->option('ngrok')) {
            return route('webhooks.systeme.eventos');
        }

        try {
            $tuneles = Http::timeout(3)->acceptJson()->get('http://127.0.0.1:4040/api/tunnels');
        } catch (\Throwable) {
            $this->error('ngrok no responde en 127.0.0.1:4040. Inícialo con: ngrok http 8000');

            return null;
        }
        $publica = collect((array) $tuneles->json('tunnels'))->pluck('public_url')
            ->first(fn ($u) => is_string($u) && str_starts_with($u, 'https://'));
        if ($publica === null) {
            $this->error('No hay un túnel HTTPS activo en ngrok.');

            return null;
        }

        return rtrim($publica, '/') . '/webhooks/systeme/eventos';
    }
}
