<?php

namespace App\Services\EvaluacionesEc;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Lee el resumen de resultados de Evolución Consciente que publica la función doGet del
 * Apps Script (docs/apps-script/app-nm-doget.gs). Solo lectura: una petición GET con el token.
 *
 * El token va en la URL porque Apps Script no expone las cabeceras al doGet; nunca se escribe
 * en registros ni en mensajes de error (se reemplaza por [oculto]).
 */
class ClienteEvaluacionesEc
{
    public const VERSION = 1;

    public function __construct(
        private ?string $url = null,
        private ?string $token = null,
        private ?int $timeout = null,
    ) {
        $this->url ??= (string) config('services.evaluaciones_ec.url');
        $this->token ??= (string) config('services.evaluaciones_ec.token');
        $this->timeout ??= (int) config('services.evaluaciones_ec.timeout', 60);
    }

    public function configurado(): bool
    {
        return $this->url !== '' && $this->token !== '';
    }

    /**
     * @return array{generado_en: string, quizzes: array{encabezados_dimensiones: list<string>, filas: list<array<string, mixed>>}, liderazgo: array{dimensiones: list<array{codigo: string, nombre: string}>, filas: list<array<string, mixed>>}}
     */
    public function obtener(): array
    {
        if (! $this->configurado()) {
            throw new EvaluacionesEcException('Faltan EC_APPS_SCRIPT_URL o EC_APPS_SCRIPT_TOKEN en el .env.');
        }
        if (! str_starts_with($this->url, 'https://script.google.com/')) {
            throw new EvaluacionesEcException('EC_APPS_SCRIPT_URL debe ser la URL de la aplicación web de Apps Script (https://script.google.com/macros/s/…/exec).');
        }

        try {
            // Apps Script responde con una redirección a script.googleusercontent.com: se sigue
            $respuesta = Http::acceptJson()->timeout($this->timeout)->withOptions(['allow_redirects' => ['max' => 3]])
                ->get($this->url, ['token' => $this->token]);
        } catch (ConnectionException) {
            throw new EvaluacionesEcException('No se pudo conectar con el Apps Script o se agotó el tiempo de espera.');
        }

        $json = $respuesta->json();
        if (! $respuesta->successful() || ! is_array($json)) {
            throw new EvaluacionesEcException(
                "El Apps Script respondió HTTP {$respuesta->status()} sin un JSON válido. Revisa que esté publicado como aplicación web con acceso para «Cualquier persona».",
                $respuesta->status()
            );
        }

        if (($json['ok'] ?? false) !== true) {
            throw new EvaluacionesEcException(match ($json['error'] ?? '') {
                'no_autorizado' => 'El Apps Script rechazó el token: revisa que APP_NM_TOKEN (Propiedades del script) y EC_APPS_SCRIPT_TOKEN sean iguales.',
                'error_lectura' => 'El Apps Script no pudo leer la planilla: ' . $this->ocultar((string) ($json['detalle'] ?? 'sin detalle')),
                default         => 'El Apps Script devolvió un error desconocido.',
            });
        }

        if ((int) ($json['version'] ?? 0) !== self::VERSION
            || ! is_array($json['quizzes']['filas'] ?? null) || ! is_array($json['liderazgo']['filas'] ?? null)) {
            throw new EvaluacionesEcException('La respuesta del Apps Script no tiene el formato esperado (versión ' . self::VERSION . '): actualiza la función doGet.');
        }

        return [
            'generado_en' => (string) ($json['generado_en'] ?? ''),
            'quizzes'     => [
                'encabezados_dimensiones' => array_values(array_map('strval', (array) ($json['quizzes']['encabezados_dimensiones'] ?? []))),
                'filas'                   => array_values(array_filter($json['quizzes']['filas'], 'is_array')),
            ],
            'liderazgo'   => [
                'dimensiones' => array_values(array_filter((array) ($json['liderazgo']['dimensiones'] ?? []), 'is_array')),
                'filas'       => array_values(array_filter($json['liderazgo']['filas'], 'is_array')),
            ],
        ];
    }

    private function ocultar(string $texto): string
    {
        if ($this->token !== '') {
            $texto = str_replace($this->token, '[oculto]', $texto);
        }

        return mb_strimwidth($texto, 0, 200, '…');
    }
}
