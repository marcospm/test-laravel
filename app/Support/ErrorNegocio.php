<?php

namespace App\Support;

use RuntimeException;

/** Error de regla de negocio: el mensaje se enseña tal cual al usuario. */
class ErrorNegocio extends RuntimeException
{
    /** Id de la solicitud creada si el fallo llegó después de crearla (p. ej. al autoaprobar). */
    public ?int $solicitudId = null;
}
