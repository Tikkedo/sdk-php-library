<?php

declare(strict_types=1);

namespace Tikkedo\Tests;

use Tikkedo\Exception\ConnectionException;
use Tikkedo\Transport\Response;
use Tikkedo\Transport\TransportInterface;

/**
 * Transporte en memoria: devuelve respuestas encoladas y registra cada petición.
 */
final class FakeTransport implements TransportInterface
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    public array $requests = [];

    /** @var list<Response|ConnectionException> */
    private array $queue = [];

    /**
     * @param array<string, mixed>|string $body
     * @param array<string, string> $headers
     */
    public function push(int $status, array|string $body = [], array $headers = []): self
    {
        $this->queue[] = new Response($status, $headers, is_string($body) ? $body : (string) json_encode($body));

        return $this;
    }

    public function pushNetworkError(): self
    {
        $this->queue[] = new ConnectionException('timeout');

        return $this;
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        $next = array_shift($this->queue) ?? throw new \LogicException('No hay respuestas encoladas.');
        if ($next instanceof ConnectionException) {
            throw $next;
        }

        return $next;
    }

    /** @return array{method: string, url: string, headers: array<string, string>, body: ?string} */
    public function last(): array
    {
        return $this->requests[array_key_last($this->requests) ?? throw new \LogicException('Sin peticiones.')];
    }
}
