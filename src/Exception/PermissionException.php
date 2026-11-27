<?php

declare(strict_types=1);

namespace Tikkedo\Exception;

/**
 * 403: por ejemplo PRODUCTION_NOT_ENABLED al emitir con una llave tk_live_.
 */
class PermissionException extends TikkedoException
{
}
