<?php

declare(strict_types=1);

namespace Tikkedo\Exception;

/**
 * No hubo respuesta de la API: error de DNS, conexión, TLS o timeout.
 */
class ConnectionException extends TikkedoException
{
}
