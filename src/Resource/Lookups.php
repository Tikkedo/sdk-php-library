<?php

declare(strict_types=1);

namespace Tikkedo\Resource;

/**
 * Consultas de datos públicos: padrón RUC de SUNAT, tipo de cambio y ubigeos del INEI. Funcionan con llaves
 * `tk_test_` y `tk_live_`. Son de solo lectura, por eso se reintentan (también la consulta de RUC, que es un POST).
 *
 * Errores: `NotFoundException` con `getErrorCode()` `RUC_NOT_FOUND`, `EXCHANGE_RATE_NOT_FOUND` o `UBIGEO_NOT_FOUND`,
 * y `ApiException` con `LOOKUP_UNAVAILABLE` si el servicio de consultas no respondió.
 */
final class Lookups extends AbstractResource
{
    /**
     * Razón social, estado, condición y domicilio fiscal de un RUC (11 dígitos con dígito verificador válido).
     *
     * @return array<string, mixed>
     */
    public function ruc(string $ruc): array
    {
        return $this->client->request('POST', '/v1/lookups/ruc', [], ['ruc' => $ruc], [], true);
    }

    /**
     * Tipo de cambio del dólar de SUNAT (`buy` y `sell` como texto con 3 decimales). Sin fecha, el de hoy en Lima;
     * sin publicación ese día, el último publicado (`publishedDate`).
     *
     * @return array<string, mixed>
     */
    public function exchangeRate(?string $date = null): array
    {
        return $this->client->request('GET', '/v1/exchange-rate', ['date' => $date]);
    }

    /**
     * Distritos del INEI por nombre de distrito, provincia o departamento, o por el inicio del código.
     *
     * @return list<array<string, mixed>>
     */
    public function ubigeos(string $q, ?int $limit = null): array
    {
        return self::data($this->client->request('GET', '/v1/lookups/ubigeos', ['q' => $q, 'limit' => $limit]));
    }

    /**
     * Un ubigeo por su código de 6 dígitos.
     *
     * @return array<string, mixed>
     */
    public function ubigeo(string $code): array
    {
        return $this->client->request('GET', self::path('/v1/lookups/ubigeos', $code));
    }
}
