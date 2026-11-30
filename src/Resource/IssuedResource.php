<?php

declare(strict_types=1);

namespace Tikkedo\Resource;

use InvalidArgumentException;
use Tikkedo\Collection;

/**
 * Operaciones comunes de comprobantes, guías, retenciones y percepciones: crear, obtener, listar y descargar archivos.
 *
 * @internal
 */
abstract class IssuedResource extends AbstractResource
{
    protected const PATH = '';

    /**
     * Emite un comprobante, una guía, una retención o una percepción.
     *
     * Opciones:
     * - `idempotency_key`: identifica la venta en tu sistema (p. ej. `pedido-1042`). Si no la envías, el SDK
     *   genera un UUID v4 y lo reutiliza en sus reintentos automáticos, pero no te protege si tu sistema repite la llamada.
     * - `respond_async`: `true` envía `Prefer: respond-async` (responde 202 sin esperar a SUNAT).
     *
     * @param array<string, mixed> $params
     * @param array{idempotency_key?: string, respond_async?: bool} $options
     *
     * @return array<string, mixed>
     */
    public function create(array $params, array $options = []): array
    {
        $unknown = array_diff(array_keys($options), ['idempotency_key', 'respond_async']);
        if ($unknown !== []) {
            throw new InvalidArgumentException('Opciones desconocidas: ' . implode(', ', $unknown));
        }

        $headers = ['Idempotency-Key' => $options['idempotency_key'] ?? self::uuid4()];
        if ($options['respond_async'] ?? false) {
            $headers['Prefer'] = 'respond-async';
        }

        return $this->client->request('POST', static::PATH, [], $params, $headers);
    }

    /** @return array<string, mixed> */
    public function retrieve(string $id): array
    {
        return $this->client->request('GET', self::path(static::PATH, $id));
    }

    /**
     * Una página del listado (del más reciente al más antiguo). Usa `autoPagingIterator()` para recorrer todas.
     *
     * @param array<string, mixed> $params limit, startingAfter, status, number, issuerRuc, issueDateFrom, issueDateTo, ...
     */
    public function all(array $params = []): Collection
    {
        $response = $this->client->request('GET', static::PATH, $params);

        return new Collection(
            self::data($response),
            (bool) ($response['hasMore'] ?? false),
            is_string($response['nextCursor'] ?? null) ? $response['nextCursor'] : null,
            fn (string $cursor): Collection => $this->all(['startingAfter' => $cursor] + $params),
        );
    }

    /** XML firmado. */
    public function xml(string $id): string
    {
        return $this->client->requestFile(self::path(static::PATH, $id, '/xml'));
    }

    /** CDR de SUNAT (ZIP). */
    public function cdr(string $id): string
    {
        return $this->client->requestFile(self::path(static::PATH, $id, '/cdr'));
    }

    /** PDF. */
    public function pdf(string $id): string
    {
        return $this->client->requestFile(self::path(static::PATH, $id, '/pdf'));
    }

    private static function uuid4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
