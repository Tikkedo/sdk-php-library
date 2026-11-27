<?php

declare(strict_types=1);

namespace Tikkedo\Exception;

/**
 * Error 5xx u otro estado inesperado de la API (INTERNAL_ERROR, PDF_UNAVAILABLE, ...).
 */
class ApiException extends TikkedoException
{
}
