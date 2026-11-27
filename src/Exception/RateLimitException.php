<?php

declare(strict_types=1);

namespace Tikkedo\Exception;

/**
 * 429 RATE_LIMITED: se superó el límite de peticiones por minuto de la llave.
 */
class RateLimitException extends TikkedoException
{
    /** Segundos de la cabecera `Retry-After`, si vino. */
    public function getRetryAfter(): ?int
    {
        $value = $this->getHeaders()['retry-after'] ?? null;

        return $value !== null && ctype_digit($value) ? (int) $value : null;
    }
}
