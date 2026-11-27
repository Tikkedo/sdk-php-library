<?php

declare(strict_types=1);

namespace Tikkedo\Exception;

/**
 * La petición no es válida: 400 INVALID_JSON, 413 PAYLOAD_TOO_LARGE, 415 UNSUPPORTED_MEDIA_TYPE o 422 (VALIDATION_ERROR y demás). Revisa getDetails().
 */
class ValidationException extends TikkedoException
{
}
