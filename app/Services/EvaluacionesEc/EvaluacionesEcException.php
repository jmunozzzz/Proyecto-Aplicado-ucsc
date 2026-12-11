<?php

namespace App\Services\EvaluacionesEc;

use RuntimeException;

/** Error al leer el doGet de Evolución Consciente, con un mensaje apto para mostrar (sin el token). */
class EvaluacionesEcException extends RuntimeException
{
    public function __construct(string $mensaje, public readonly int $status = 0)
    {
        parent::__construct($mensaje);
    }
}
