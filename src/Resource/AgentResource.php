<?php

declare(strict_types=1);

namespace Tikkedo\Resource;

/**
 * Operaciones comunes de retenciones y percepciones. Los montos los calcula la API.
 *
 * @internal
 */
abstract class AgentResource extends IssuedResource
{
    /**
     * Pide la reversión ante SUNAT. El resultado llega con `document.voided` o `document.void_rejected`.
     *
     * @param array{reason: string} $params
     *
     * @return array<string, mixed>
     */
    public function void(string $id, array $params): array
    {
        return $this->client->request('POST', self::path(static::PATH, $id, '/void'), [], $params);
    }

    /**
     * PDF. Sin `format`, el formato por defecto de la marca del RUC emisor.
     *
     * @param array{format?: 'a4'|'ticket'} $params
     */
    public function pdf(string $id, array $params = []): string
    {
        return $this->client->requestFile(self::path(static::PATH, $id, '/pdf'), $params);
    }
}
