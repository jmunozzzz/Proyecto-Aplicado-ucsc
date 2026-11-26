<?php

namespace App\Services\Systeme;

use RuntimeException;

/** El contacto de Systeme.io no se puede vincular sin revisión manual (correo repetido o ya vinculado a otro contacto). */
class ConflictoPersonaException extends RuntimeException
{
}
