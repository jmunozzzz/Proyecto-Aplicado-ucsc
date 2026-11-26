<?php

namespace App\Services\Systeme;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cliente de la API pública de Systeme.io (https://api.systeme.io).
 *
 * - Las lecturas (GET) se usan desde el panel; las escrituras solo desde la cola `operacion_systeme`.
 * - La clave se toma de config('services.systeme.api_key') y se envía únicamente
 *   en la cabecera X-API-Key; nunca se incluye en mensajes de error ni registros.
 */
class SystemeClient
{
    public const BASE_URL = 'https://api.systeme.io';

    /** Máximo permitido por la API para limit. */
    public const MAX_LIMIT = 100;

    private string $apiKey;

    public function __construct(
        ?string $apiKey = null,
        private int $timeout = 20,
        private int $connectTimeout = 10,
        private int $maxRetryAfter = 5,
    ) {
        $this->apiKey = (string) ($apiKey ?? config('services.systeme.api_key'));
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    /**
     * Primera página del listado de cursos (activos e inactivos).
     *
     * @return array{items: array<int, array<string, mixed>>, hasMore: bool}
     */
    public function listCourses(): array
    {
        $json = $this->get('/api/school/courses', ['limit' => self::MAX_LIMIT]);

        if (! isset($json['items']) || ! is_array($json['items']) || ! array_key_exists('hasMore', $json)) {
            throw new SystemeException('El listado de cursos no tiene el formato esperado (items/hasMore).');
        }

        return ['items' => array_values($json['items']), 'hasMore' => $json['hasMore'] === true];
    }

    /** @return array<string, mixed> */
    public function getCourse(int $courseId): array
    {
        return $this->get('/api/school/courses/' . $courseId);
    }

    /**
     * Estructura de módulos y lecciones (una sola página, limit=100).
     *
     * @return array<string, mixed>
     */
    public function getStructure(int $courseId): array
    {
        return $this->get(
            '/api/school/courses/' . $courseId . '/modules-with-lectures',
            ['limit' => self::MAX_LIMIT]
        );
    }

    /**
     * Lista plana de módulos de un curso (incluye módulos sin lecciones, que
     * modules-with-lectures omite).
     *
     * @return array<string, mixed>
     */
    public function getCourseModules(int $courseId): array
    {
        return $this->get(
            '/api/school/course-modules',
            ['courseId' => $courseId, 'limit' => self::MAX_LIMIT]
        );
    }

    /**
     * Página del listado de inscripciones de la escuela (`GET /api/school/enrollments`)
     * con `limit=100` y `order=desc`.
     *
     * @return array{items: array<int, array<string, mixed>>, hasMore: bool}
     */
    public function listEnrollments(?int $startingAfter = null, int $limit = self::MAX_LIMIT, ?string $courseId = null): array
    {
        $query = [
            'limit' => $limit,
            'order' => 'desc',
        ];

        if ($startingAfter !== null) {
            $query['startingAfter'] = $startingAfter;
        }

        if ($courseId !== null && $courseId !== '') {
            $query['course'] = $courseId;
        }

        $json = $this->get('/api/school/enrollments', $query);

        if (! isset($json['items']) || ! is_array($json['items']) || ! array_key_exists('hasMore', $json) || ! is_bool($json['hasMore'])) {
            throw new SystemeException('El listado de inscripciones no tiene el formato esperado (items/hasMore).');
        }

        return [
            'items'   => array_values($json['items']),
            'hasMore' => $json['hasMore'] === true,
        ];
    }

    /**
     * Detalle completo de un contacto (`GET /api/contacts/{id}`), incluyendo `fields`.
     *
     * @return array<string, mixed>
     */
    public function getContact(int|string $contactId): array
    {
        $id = trim((string) $contactId);
        if ($id === '' || ! ctype_digit($id) || (int) $id < 1) {
            throw new SystemeException('El identificador de contacto de Systeme.io no es válido.');
        }

        return $this->get('/api/contacts/' . $id);
    }

    // ── Escrituras (las usa la cola operacion_systeme; nunca se llaman desde una petición web) ──

    /** Primer contacto con ese correo, o null. @return array<string, mixed>|null */
    public function buscarContactoPorEmail(string $email): ?array
    {
        $json = $this->get('/api/contacts', ['email' => mb_strtolower(trim($email)), 'limit' => 10]);
        $items = is_array($json['items'] ?? null) ? $json['items'] : [];

        return isset($items[0]) && is_array($items[0]) ? $items[0] : null;
    }

    /**
     * Crea un contacto. $campos: slug => valor (p. ej. first_name, surname, phone_number).
     *
     * @return array<string, mixed>
     */
    public function crearContacto(string $email, array $campos = []): array
    {
        $fields = [];
        foreach ($campos as $slug => $valor) {
            if ($valor !== null && $valor !== '') {
                $fields[] = ['slug' => (string) $slug, 'value' => (string) $valor];
            }
        }

        return $this->enviar('post', '/api/contacts', array_filter([
            'email'  => mb_strtolower(trim($email)),
            'fields' => $fields,
        ], fn ($v) => $v !== []));
    }

    /** Actualiza campos de un contacto (JSON merge patch). @return array<string, mixed> */
    public function actualizarContacto(string $contactId, array $datos): array
    {
        return $this->enviar('patch', '/api/contacts/' . $this->id($contactId, 'contacto'), $datos, 'application/merge-patch+json');
    }

    public function eliminarContacto(string $contactId): void
    {
        $this->enviar('delete', '/api/contacts/' . $this->id($contactId, 'contacto'));
    }

    /** Etiqueta con ese nombre exacto (sin distinguir mayúsculas), o null. @return array<string, mixed>|null */
    public function buscarEtiqueta(string $nombre): ?array
    {
        $json = $this->get('/api/tags', ['query' => $nombre, 'limit' => self::MAX_LIMIT]);
        foreach ((array) ($json['items'] ?? []) as $tag) {
            if (is_array($tag) && mb_strtolower((string) ($tag['name'] ?? '')) === mb_strtolower($nombre)) {
                return $tag;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function crearEtiqueta(string $nombre): array
    {
        return $this->enviar('post', '/api/tags', ['name' => $nombre]);
    }

    public function asignarEtiqueta(string $contactId, string $tagId): void
    {
        $this->enviar('post', '/api/contacts/' . $this->id($contactId, 'contacto') . '/tags', ['tagId' => (int) $this->id($tagId, 'etiqueta')]);
    }

    public function quitarEtiqueta(string $contactId, string $tagId): void
    {
        $this->enviar('delete', '/api/contacts/' . $this->id($contactId, 'contacto') . '/tags/' . $this->id($tagId, 'etiqueta'));
    }

    /**
     * Matricula un contacto en un curso. accessType: full_access | partial_access | dripping_content | partial_dripping_access.
     *
     * @return array<string, mixed>
     */
    public function matricular(string $courseId, string $contactId, string $accessType = 'full_access'): array
    {
        return $this->enviar('post', '/api/school/courses/' . $this->id($courseId, 'curso') . '/enrollments', [
            'contactId'  => (int) $this->id($contactId, 'contacto'),
            'accessType' => $accessType,
        ]);
    }

    public function darDeBajaMatricula(string $enrollmentId): void
    {
        $this->enviar('delete', '/api/school/enrollments/' . $this->id($enrollmentId, 'matrícula'));
    }

    // ── Webhooks de desarrolladores (los usa systeme:registrar-webhook) ──

    /** @return list<array<string, mixed>> webhooks de la cuenta (máximo 10 por cuenta) */
    public function listarWebhooks(): array
    {
        $json = $this->get('/api/webhooks', ['limit' => self::MAX_LIMIT]);
        $items = $json['items'] ?? $json['hydra:member'] ?? (array_is_list($json) ? $json : []);

        return array_values(array_filter((array) $items, 'is_array'));
    }

    /**
     * @param  array<string, int>  $suscripciones  evento => versión de esquema (p. ej. SALE_NEW => 2)
     * @return array<string, mixed>
     */
    public function crearWebhook(string $nombre, string $url, string $secreto, array $suscripciones): array
    {
        $lista = [];
        foreach ($suscripciones as $evento => $version) {
            $lista[] = ['event' => (string) $evento, 'schemaVersion' => (int) $version];
        }

        return $this->enviar('post', '/api/webhooks', [
            'name'          => $nombre,
            'url'           => $url,
            'secret'        => $secreto,
            'subscriptions' => $lista,
            'active'        => true,
        ]);
    }

    public function eliminarWebhook(string $id): void
    {
        $this->enviar('delete', '/api/webhooks/' . rawurlencode($id));
    }

    private function id(string $valor, string $que): string
    {
        $valor = trim($valor);
        if ($valor === '' || ! ctype_digit($valor) || (int) $valor < 1) {
            throw new SystemeException("El identificador de {$que} de Systeme.io no es válido.");
        }

        return $valor;
    }

    /**
     * POST/PATCH/DELETE sin reintento interno: un 429 se informa con Retry-After para que la cola
     * reprograme la operación en vez de bloquear el proceso.
     *
     * @return array<string, mixed>
     */
    private function enviar(string $metodo, string $path, array $cuerpo = [], ?string $contentType = null): array
    {
        if (! $this->isConfigured()) {
            throw new SystemeException('La clave de la API de Systeme.io no está configurada (services.systeme.api_key).');
        }

        try {
            $peticion = Http::baseUrl(self::BASE_URL)
                ->withHeaders(['X-API-Key' => $this->apiKey])
                ->acceptJson()
                ->timeout($this->timeout)
                ->connectTimeout($this->connectTimeout);

            if ($contentType !== null) {
                $peticion = $peticion->withBody(json_encode($cuerpo), $contentType);
                $response = $peticion->send(strtoupper($metodo), $path);
            } else {
                $response = $metodo === 'delete'
                    ? $peticion->delete($path)
                    : $peticion->asJson()->{$metodo}($path, $cuerpo);
            }
        } catch (ConnectionException) {
            throw new SystemeException('No se pudo conectar con Systeme.io o se agotó el tiempo de espera.');
        } catch (Throwable $e) {
            throw new SystemeException('Error inesperado al enviar a Systeme.io: ' . $this->sanitize(class_basename($e)));
        }

        if ($response->status() === 429) {
            $retryAfter = max(1, (int) ($response->header('Retry-After') ?: 60));

            throw new SystemeException("Systeme.io limitó las peticiones (HTTP 429). Reintenta en {$retryAfter} s.", 429, $retryAfter);
        }

        if (! $response->successful()) {
            throw new SystemeException(
                "Systeme.io respondió HTTP {$response->status()}" . $this->errorDetail($response) . '.',
                $response->status()
            );
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    /** @return array<string, mixed> */
    private function get(string $path, array $query = [], int $attempt = 1): array
    {
        if (! $this->isConfigured()) {
            throw new SystemeException('La clave de la API de Systeme.io no está configurada (services.systeme.api_key).');
        }

        try {
            $response = Http::baseUrl(self::BASE_URL)
                ->withHeaders(['X-API-Key' => $this->apiKey])
                ->acceptJson()
                ->timeout($this->timeout)
                ->connectTimeout($this->connectTimeout)
                ->get($path, $query);
        } catch (ConnectionException) {
            throw new SystemeException('No se pudo conectar con Systeme.io o se agotó el tiempo de espera.');
        } catch (Throwable $e) {
            throw new SystemeException('Error inesperado al consultar Systeme.io: ' . $this->sanitize(class_basename($e)));
        }

        if ($response->status() === 429) {
            $retryAfter = (int) ($response->header('Retry-After') ?: 0);

            // Un único reintento si la espera indicada es breve; si no, se informa.
            if ($attempt === 1 && $retryAfter > 0 && $retryAfter <= $this->maxRetryAfter) {
                sleep($retryAfter);

                return $this->get($path, $query, 2);
            }

            throw new SystemeException(
                'Systeme.io limitó las peticiones (HTTP 429).'
                . ($retryAfter > 0 ? " Reintenta en {$retryAfter} s." : ' Reintenta más tarde.'),
                429,
                $retryAfter > 0 ? $retryAfter : 60
            );
        }

        if (! $response->successful()) {
            throw new SystemeException(
                "Systeme.io respondió HTTP {$response->status()}" . $this->errorDetail($response) . '.',
                $response->status()
            );
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new SystemeException('Systeme.io devolvió una respuesta que no es JSON válido.', $response->status());
        }

        return $json;
    }

    private function errorDetail(Response $response): string
    {
        $json = $response->json();
        $detail = is_array($json) ? ($json['detail'] ?? $json['title'] ?? $json['message'] ?? null) : null;

        return is_string($detail) && $detail !== '' ? ': ' . $this->sanitize($detail) : '';
    }

    /** Elimina la clave, URLs con parámetros y recorta el texto. */
    private function sanitize(string $text): string
    {
        if ($this->apiKey !== '') {
            $text = str_replace($this->apiKey, '[oculto]', $text);
        }
        $text = preg_replace('#https?://\S+#i', '[url]', $text) ?? '';

        return mb_strimwidth(trim($text), 0, 200, '…');
    }
}

