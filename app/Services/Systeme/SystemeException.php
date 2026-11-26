<?php

namespace App\Services\Systeme;

use RuntimeException;

/**
 * Error controlado al consultar Systeme.io. El mensaje es apto para mostrarse
 * en pantalla y registrarse: nunca contiene la clave ni cabeceras.
 */
class SystemeException extends RuntimeException
{
    /**
     * @param  int|null  $status      código HTTP (null si no hubo respuesta)
     * @param  int|null  $retryAfter  segundos indicados por Systeme.io en un 429 (Retry-After)
     */
    public function __construct(string $message, public readonly ?int $status = null, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }

    /** Vale la pena reintentar: límite de peticiones, error del servidor o sin respuesta. */
    public function esTransitorio(): bool
    {
        return $this->status === null || $this->status === 429 || $this->status >= 500;
    }
}
