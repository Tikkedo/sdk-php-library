<?php

declare(strict_types=1);

namespace Tikkedo\Transport;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Tikkedo\Exception\ConnectionException;

/**
 * Adaptador para usar cualquier cliente PSR-18 (Guzzle, Symfony HttpClient, etc.).
 *
 * El timeout lo controla el cliente PSR-18 que inyectes; el valor `timeout` del SDK no se aplica aquí.
 */
final class Psr18Transport implements TransportInterface
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
    ) {
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $request = $this->requestFactory->createRequest($method, $url);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($body !== null) {
            $request = $request->withBody($this->streamFactory->createStream($body));
        }

        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw new ConnectionException('Error de conexión con Tikkedo: ' . $e->getMessage(), previous: $e);
        }

        $responseHeaders = [];
        foreach (array_keys($response->getHeaders()) as $name) {
            $responseHeaders[(string) $name] = $response->getHeaderLine((string) $name);
        }

        return new Response($response->getStatusCode(), $responseHeaders, (string) $response->getBody());
    }
}
