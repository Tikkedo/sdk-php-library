<?php

declare(strict_types=1);

namespace Tikkedo\Transport;

use Tikkedo\Exception\ConnectionException;

/**
 * Envía una petición HTTP. Implementa esta interfaz para usar tu propio cliente HTTP.
 */
interface TransportInterface
{
    /**
     * @param non-empty-string $method
     * @param array<string, string> $headers
     *
     * @throws ConnectionException si no hubo respuesta (DNS, conexión, TLS o timeout).
     */
    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response;
}
