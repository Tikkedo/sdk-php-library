<?php

declare(strict_types=1);

namespace Tikkedo\Resource;

/**
 * Estado público de SUNAT y de la API (no requiere llave).
 */
final class Status extends AbstractResource
{
    /** @return array<string, mixed> */
    public function summary(): array
    {
        return $this->client->request('GET', '/status/v1/summary');
    }
}
