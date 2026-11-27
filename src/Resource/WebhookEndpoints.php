<?php

declare(strict_types=1);

namespace Tikkedo\Resource;

/**
 * URLs que reciben los eventos de los comprobantes y del estado de SUNAT.
 */
final class WebhookEndpoints extends AbstractResource
{
    /**
     * Crea un endpoint. El `secret` (whsec_…) solo viene en esta respuesta: guárdalo.
     *
     * @param array{url: string, events?: list<string>} $params
     *
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/v1/webhook-endpoints', [], $params);
    }

    /**
     * Endpoints activos del ambiente de la llave (sin secretos ni paginación).
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return self::data($this->client->request('GET', '/v1/webhook-endpoints'));
    }

    /** Desactiva el endpoint (no se puede reactivar). */
    public function disable(string $id): void
    {
        $this->client->request('DELETE', self::path('/v1/webhook-endpoints', $id));
    }
}
