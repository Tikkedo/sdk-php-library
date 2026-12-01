<?php

declare(strict_types=1);

namespace Tikkedo\Resource;

/**
 * Comprobantes: facturas (01), boletas (03), notas de crédito (07) y de débito (08).
 *
 * Además de los datos del comprobante, `create()` acepta:
 * - `items[].discount`, `discount` (toda la venta) y `consumptionCharge`: `['amount' => …]` o `['percent' => …]`.
 * - `items[].taxCode` 11 a 16, 21 o 31 a 37: operación gratuita, solo en facturas y sus notas.
 * - `detraction`: `['code' => '037', 'percent' => 12]`, solo en facturas.
 * - `reference.lines`: `'all'` o una lista de `['line' => 1, 'quantity' => 1]`. La nota de crédito toma las líneas del
 *   comprobante (las numera `retrieve()` en `items`) y no lleva `items`.
 * - `simulate`: `'rejected'`, `'outage'` u `'observed'`, solo en sandbox.
 */
final class Documents extends IssuedResource
{
    protected const PATH = '/v1/documents';

    /**
     * Pide la baja del comprobante ante SUNAT. El resultado llega con `document.voided` o `document.void_rejected`.
     *
     * @param array{reason: string} $params
     *
     * @return array<string, mixed>
     */
    public function void(string $id, array $params): array
    {
        return $this->client->request('POST', self::path(self::PATH, $id, '/void'), [], $params);
    }

    /**
     * PDF del comprobante.
     *
     * @param array{format?: 'a4'|'ticket'} $params
     */
    public function pdf(string $id, array $params = []): string
    {
        return $this->client->requestFile(self::path(self::PATH, $id, '/pdf'), $params);
    }
}
