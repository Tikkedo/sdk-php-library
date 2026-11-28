<?php

declare(strict_types=1);

namespace Tikkedo\Tests;

use Tikkedo\Exception\ApiException;
use Tikkedo\Exception\NotFoundException;

final class LookupsTest extends TestCase
{
    public function testRucSendsPostBody(): void
    {
        $this->transport->push(200, ['object' => 'ruc', 'ruc' => '20100047218', 'name' => 'BANCO DE CREDITO DEL PERU']);

        $ruc = $this->tikkedo->lookups->ruc('20100047218');

        self::assertSame('BANCO DE CREDITO DEL PERU', $ruc['name']);
        self::assertSame('POST', $this->transport->last()['method']);
        self::assertSame('https://api.test/v1/lookups/ruc', $this->transport->last()['url']);
        self::assertSame('{"ruc":"20100047218"}', $this->transport->last()['body']);
    }

    public function testExchangeRateAndUbigeos(): void
    {
        $lince = ['code' => '150116', 'department' => 'LIMA', 'province' => 'LIMA', 'district' => 'LINCE'];
        $this->transport->push(200, ['object' => 'exchange_rate', 'sell' => '3.484'])
            ->push(200, ['object' => 'exchange_rate', 'sell' => '3.484'])
            ->push(200, ['object' => 'list', 'data' => [$lince]])
            ->push(200, $lince);

        self::assertSame('3.484', $this->tikkedo->lookups->exchangeRate('2026-11-22')['sell']);
        self::assertSame('https://api.test/v1/exchange-rate?date=2026-11-22', $this->transport->last()['url']);
        $this->tikkedo->lookups->exchangeRate();
        self::assertSame('https://api.test/v1/exchange-rate', $this->transport->last()['url']);

        self::assertSame([$lince], $this->tikkedo->lookups->ubigeos('lince', 5));
        self::assertSame('https://api.test/v1/lookups/ubigeos?q=lince&limit=5', $this->transport->last()['url']);
        self::assertSame('LINCE', $this->tikkedo->lookups->ubigeo('150116')['district']);
        self::assertSame('https://api.test/v1/lookups/ubigeos/150116', $this->transport->last()['url']);
    }

    public function testNotFoundAndUnavailableAreTypedAndUnavailableIsRetried(): void
    {
        $this->transport->push(404, ['error' => 'RUC_NOT_FOUND', 'message' => 'El RUC no figura en el padrón']);
        try {
            $this->tikkedo->lookups->ruc('20000000001');
            self::fail('Se esperaba NotFoundException');
        } catch (NotFoundException $e) {
            self::assertSame('RUC_NOT_FOUND', $e->getErrorCode());
        }

        // Es de solo lectura: un 503 se reintenta aunque la consulta de RUC sea POST.
        $this->transport->push(503, ['error' => 'LOOKUP_UNAVAILABLE', 'message' => 'El servicio de consultas no respondió'])
            ->push(200, ['object' => 'ruc', 'ruc' => '20100047218']);
        self::assertSame('20100047218', $this->tikkedo->lookups->ruc('20100047218')['ruc']);
        self::assertCount(3, $this->transport->requests);

        $this->transport->push(503, ['error' => 'LOOKUP_UNAVAILABLE', 'message' => 'x'])->push(503, ['error' => 'LOOKUP_UNAVAILABLE', 'message' => 'x'])
            ->push(503, ['error' => 'LOOKUP_UNAVAILABLE', 'message' => 'x'])->push(503, ['error' => 'LOOKUP_UNAVAILABLE', 'message' => 'x']);
        try {
            $this->tikkedo->lookups->exchangeRate();
            self::fail('Se esperaba ApiException');
        } catch (ApiException $e) {
            self::assertSame('LOOKUP_UNAVAILABLE', $e->getErrorCode());
        }
    }
}
