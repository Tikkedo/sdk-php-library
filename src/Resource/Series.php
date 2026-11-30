<?php

declare(strict_types=1);

namespace Tikkedo\Resource;

/**
 * Series de un RUC y su último correlativo.
 */
final class Series extends AbstractResource
{
    /**
     * Series usadas por el RUC en el ambiente de la llave: `series`, `lastNumber`, `documentType` y `establishmentCode` (null si no se fijaron).
     *
     * @return list<array<string, mixed>>
     */
    public function all(string $issuerRuc): array
    {
        return self::data($this->client->request('GET', '/v1/series', ['issuerRuc' => $issuerRuc]));
    }

    /**
     * Fija el último número ya emitido con una serie en otro sistema. Solo sube el contador.
     *
     * @param array{issuerRuc: string, series: string, lastNumber: int} $params
     *
     * @return array<string, mixed>
     */
    public function setLastNumber(array $params): array
    {
        return $this->client->request('POST', '/v1/series', [], $params);
    }
}
