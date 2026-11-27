<?php

declare(strict_types=1);

namespace Tikkedo\Exception;

use RuntimeException;
use Throwable;
use Tikkedo\Transport\Response;

/**
 * Excepción base de todos los errores del SDK.
 *
 * `getErrorCode()` es el código estable de la API (`VALIDATION_ERROR`, `NOT_FOUND`, ...): úsalo en tu código.
 * `getMessage()` es la explicación para personas y puede cambiar.
 */
class TikkedoException extends RuntimeException
{
    /**
     * @param list<array{field: string, message: string}> $details
     * @param array<string, string> $headers
     */
    public function __construct(
        string $message,
        private readonly ?int $status = null,
        private readonly ?string $errorCode = null,
        private readonly array $details = [],
        private readonly ?string $requestId = null,
        private readonly array $headers = [],
        private readonly ?string $body = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /** Estado HTTP de la respuesta, o `null` si no hubo respuesta. */
    public function getStatus(): ?int
    {
        return $this->status;
    }

    /** Código de error de la API, por ejemplo `VALIDATION_ERROR`. */
    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    /**
     * Problemas por campo (solo en `VALIDATION_ERROR`).
     *
     * @return list<array{field: string, message: string}>
     */
    public function getDetails(): array
    {
        return $this->details;
    }

    /** Valor de la cabecera `X-Request-Id`, si la API la envió. */
    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    /** @return array<string, string> */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /** Cuerpo crudo de la respuesta de error. */
    public function getBody(): ?string
    {
        return $this->body;
    }

    /**
     * Construye la excepción que corresponde a una respuesta HTTP de error.
     *
     * @internal
     */
    public static function fromResponse(Response $response): self
    {
        $decoded = json_decode($response->body, true);
        $payload = is_array($decoded) ? $decoded : [];

        $errorCode = isset($payload['error']) && is_string($payload['error']) ? $payload['error'] : null;
        $message = isset($payload['message']) && is_string($payload['message'])
            ? $payload['message']
            : sprintf('La API de Tikkedo respondió HTTP %d.', $response->status);

        $details = [];
        foreach (is_array($payload['details'] ?? null) ? $payload['details'] : [] as $detail) {
            if (is_array($detail)) {
                $details[] = ['field' => (string) ($detail['field'] ?? ''), 'message' => (string) ($detail['message'] ?? '')];
            }
        }

        $args = [$message, $response->status, $errorCode, $details, $response->header('x-request-id'), $response->headers, $response->body];

        return match (true) {
            $response->status === 401 => new AuthenticationException(...$args),
            $response->status === 403 => new PermissionException(...$args),
            $response->status === 404 => new NotFoundException(...$args),
            $response->status === 409 => new ConflictException(...$args),
            $response->status === 429 => new RateLimitException(...$args),
            in_array($response->status, [400, 413, 415, 422], true) => new ValidationException(...$args),
            default => new ApiException(...$args),
        };
    }
}
