<?php

declare(strict_types=1);

namespace Tikkedo;

use Closure;
use InvalidArgumentException;
use Tikkedo\Exception\AuthenticationException;
use Tikkedo\Exception\ConnectionException;
use Tikkedo\Exception\TikkedoException;
use Tikkedo\Resource\Despatches;
use Tikkedo\Resource\Documents;
use Tikkedo\Resource\Lookups;
use Tikkedo\Resource\Perceptions;
use Tikkedo\Resource\Retentions;
use Tikkedo\Resource\Series;
use Tikkedo\Resource\Status;
use Tikkedo\Resource\WebhookEndpoints;
use Tikkedo\Transport\CurlTransport;
use Tikkedo\Transport\Response;
use Tikkedo\Transport\TransportInterface;

/**
 * Cliente de la API de Tikkedo.
 *
 * ```php
 * $tikkedo = new \Tikkedo\TikkedoClient(['api_key' => getenv('TIKKEDO_API_KEY')]);
 * ```
 */
final class TikkedoClient
{
    public const VERSION = '0.1.0';
    public const DEFAULT_BASE_URL = 'https://api.tikkedo.com';

    private const OPTIONS = ['api_key', 'base_url', 'timeout', 'max_retries', 'transport', 'sleeper'];
    private const RETRY_BASE_DELAY = 0.5;
    private const RETRY_MAX_DELAY = 8.0;

    public readonly Documents $documents;
    public readonly Despatches $despatches;
    public readonly Retentions $retentions;
    public readonly Perceptions $perceptions;
    public readonly Series $series;
    public readonly WebhookEndpoints $webhookEndpoints;
    public readonly Status $status;
    /** Consultas: padrón RUC, tipo de cambio y ubigeos. */
    public readonly Lookups $lookups;

    private readonly ?string $apiKey;
    private readonly string $baseUrl;
    private readonly float $timeout;
    private readonly int $maxRetries;
    private readonly TransportInterface $transport;
    /** @var Closure(float): void */
    private readonly Closure $sleeper;
    private ?Response $lastResponse = null;

    /**
     * @param array{
     *     api_key?: string|null|false,
     *     base_url?: string,
     *     timeout?: int|float,
     *     max_retries?: int,
     *     transport?: TransportInterface,
     *     sleeper?: callable(float): void,
     * }|string $config Opciones, o directamente la llave de API.
     */
    public function __construct(array|string $config = [])
    {
        if (is_string($config)) {
            $config = ['api_key' => $config];
        }
        $unknown = array_diff(array_keys($config), self::OPTIONS);
        if ($unknown !== []) {
            throw new InvalidArgumentException('Opciones desconocidas: ' . implode(', ', $unknown));
        }

        // getenv() devuelve false si la variable no existe.
        $apiKey = $config['api_key'] ?? null;
        $this->apiKey = is_string($apiKey) && $apiKey !== '' ? $apiKey : null;
        $this->baseUrl = rtrim($config['base_url'] ?? self::DEFAULT_BASE_URL, '/');
        $this->timeout = (float) ($config['timeout'] ?? 60);
        $this->maxRetries = max(0, $config['max_retries'] ?? 2);
        $this->transport = $config['transport'] ?? new CurlTransport();
        $this->sleeper = isset($config['sleeper'])
            ? Closure::fromCallable($config['sleeper'])
            : static function (float $seconds): void {
                usleep((int) ($seconds * 1_000_000));
            };

        $this->documents = new Documents($this);
        $this->despatches = new Despatches($this);
        $this->retentions = new Retentions($this);
        $this->perceptions = new Perceptions($this);
        $this->series = new Series($this);
        $this->webhookEndpoints = new WebhookEndpoints($this);
        $this->status = new Status($this);
        $this->lookups = new Lookups($this);
    }

    /**
     * La última respuesta HTTP recibida (por ejemplo, para leer `Idempotent-Replayed` o las cabeceras de límite).
     */
    public function getLastResponse(): ?Response
    {
        return $this->lastResponse;
    }

    /**
     * Petición JSON. Devuelve el cuerpo decodificado (arreglo vacío si la respuesta no tiene cuerpo).
     *
     * @param non-empty-string $method
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body
     * @param array<string, string> $headers
     * @param bool $readOnly la petición no cambia nada en la API aunque sea POST (consultas): se puede reintentar
     *
     * @return array<string, mixed>
     *
     * @throws TikkedoException
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null, array $headers = [], bool $readOnly = false): array
    {
        $response = $this->send($method, $path, $query, $body, $headers + ['Accept' => 'application/json'], $readOnly);
        if ($response->body === '') {
            return [];
        }
        $decoded = json_decode($response->body, true);
        if (!is_array($decoded)) {
            throw new TikkedoException('La API de Tikkedo devolvió una respuesta que no es JSON.', $response->status, null, [], $response->header('x-request-id'), $response->headers, $response->body);
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * Petición que devuelve un archivo (XML, ZIP o PDF) como bytes.
     *
     * @param array<string, mixed> $query
     *
     * @throws TikkedoException
     */
    public function requestFile(string $path, array $query = []): string
    {
        return $this->send('GET', $path, $query, null, [], false)->body;
    }

    /**
     * @param non-empty-string $method
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body
     * @param array<string, string> $headers
     */
    private function send(string $method, string $path, array $query, ?array $body, array $headers, bool $readOnly): Response
    {
        if ($this->apiKey === null && str_starts_with($path, '/v1/')) {
            throw new AuthenticationException('Falta la llave de API: pasa api_key al crear TikkedoClient.');
        }

        $url = $this->baseUrl . $path;
        $query = array_filter($query, static fn ($value): bool => $value !== null);
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $headers += ['User-Agent' => 'tikkedo-php/' . self::VERSION . ' PHP/' . PHP_VERSION];
        if ($this->apiKey !== null) {
            $headers['Authorization'] = 'Bearer ' . $this->apiKey;
        }

        // Se serializa una sola vez: los reintentos reenvían exactamente los mismos bytes (requisito de la idempotencia).
        $payload = null;
        if ($body !== null) {
            $payload = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
            $headers['Content-Type'] = 'application/json';
        }

        // Solo se reintenta lo que no puede duplicar nada: GET/DELETE, consultas de solo lectura o peticiones con Idempotency-Key.
        $safeToRetry = $readOnly || in_array($method, ['GET', 'DELETE'], true) || isset($headers['Idempotency-Key']);

        for ($attempt = 0; ; $attempt++) {
            try {
                $response = $this->transport->send($method, $url, $headers, $payload, $this->timeout);
            } catch (ConnectionException $e) {
                if (!$safeToRetry || $attempt >= $this->maxRetries) {
                    throw $e;
                }
                ($this->sleeper)($this->backoff($attempt));
                continue;
            }

            $this->lastResponse = $response;
            if ($response->status < 400) {
                return $response;
            }

            // Un 429 significa que la API no procesó la petición: siempre es seguro reintentarlo.
            $retryable = $response->status === 429 || ($response->status >= 500 && $safeToRetry);
            if (!$retryable || $attempt >= $this->maxRetries) {
                throw TikkedoException::fromResponse($response);
            }
            ($this->sleeper)($this->retryAfter($response) ?? $this->backoff($attempt));
        }
    }

    /** Espera exponencial con jitter: entre la mitad y el total de base * 2^intento, con tope. */
    private function backoff(int $attempt): float
    {
        $delay = min(self::RETRY_MAX_DELAY, self::RETRY_BASE_DELAY * (2 ** $attempt));

        return $delay * (0.5 + mt_rand() / mt_getrandmax() / 2);
    }

    private function retryAfter(Response $response): ?float
    {
        $value = $response->header('retry-after');

        return $value !== null && ctype_digit($value) ? (float) $value : null;
    }
}
