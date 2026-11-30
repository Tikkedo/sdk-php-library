<?php

declare(strict_types=1);

namespace Tikkedo\Tests;

use Tikkedo\Exception\AuthenticationException;
use Tikkedo\Exception\TikkedoException;
use Tikkedo\TikkedoClient;

final class ResourcesTest extends TestCase
{
    public function testCreateDocumentSendsJsonAuthAndIdempotencyKey(): void
    {
        $this->transport->push(201, self::doc(), ['Idempotent-Replayed' => 'true']);

        $doc = $this->tikkedo->documents->create(
            ['documentType' => '01', 'series' => 'F001', 'items' => [['description' => 'Café', 'quantity' => 1, 'unitPrice' => 118.00]]],
            ['idempotency_key' => 'pedido-1042', 'respond_async' => true],
        );

        self::assertSame('d1', $doc['id']);
        $req = $this->transport->last();
        self::assertSame('POST', $req['method']);
        self::assertSame('https://api.test/v1/documents', $req['url']);
        self::assertSame('Bearer tk_test_123', $req['headers']['Authorization']);
        self::assertSame('pedido-1042', $req['headers']['Idempotency-Key']);
        self::assertSame('respond-async', $req['headers']['Prefer']);
        self::assertSame('application/json', $req['headers']['Content-Type']);
        self::assertSame('{"documentType":"01","series":"F001","items":[{"description":"Café","quantity":1,"unitPrice":118.0}]}', $req['body']);
        self::assertSame('true', $this->tikkedo->getLastResponse()?->header('Idempotent-Replayed'));
    }

    public function testCreateGeneratesUuidV4WhenNoKeyAndNoPreferHeader(): void
    {
        $this->transport->push(201, self::doc());
        $this->tikkedo->documents->create(['documentType' => '03']);

        $req = $this->transport->last();
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $req['headers']['Idempotency-Key']);
        self::assertArrayNotHasKey('Prefer', $req['headers']);
    }

    public function testCreateSendsCustomerEmail(): void
    {
        $this->transport->push(201, self::doc());
        $this->tikkedo->documents->create([
            'documentType' => '01',
            'customer' => ['documentType' => '6', 'documentNumber' => '20123456789', 'name' => 'Comercial Andina SAC', 'email' => 'compras@andina.pe'],
        ]);

        $body = json_decode((string) $this->transport->last()['body'], true);
        self::assertIsArray($body);
        self::assertSame('compras@andina.pe', $body['customer']['email']);
    }

    public function testCreateSendsDiscountsChargeLinesAndSimulateAsIs(): void
    {
        $factura = [
            'documentType' => '01',
            'items' => [['description' => 'Menú', 'quantity' => 3, 'unitPrice' => 118, 'discount' => ['percent' => 10]]],
            'discount' => ['amount' => '20.00'],
            'consumptionCharge' => ['percent' => 10],
            'simulate' => 'observed',
        ];
        $nota = ['documentType' => '07', 'reference' => ['documentType' => '01', 'number' => 'F001-1', 'lines' => [['line' => 1, 'quantity' => 1]]]];
        foreach ([$factura, $nota] as $params) {
            $this->transport->push(201, self::doc());
            $this->tikkedo->documents->create($params);
            self::assertSame($params, json_decode((string) $this->transport->last()['body'], true));
        }
    }

    public function testRetrieveReturnsNumberedLinesAndSeriesTheirType(): void
    {
        $this->transport->push(200, self::doc() + ['items' => [['line' => 1, 'discount' => '30.00']]]);
        self::assertSame([['line' => 1, 'discount' => '30.00']], $this->tikkedo->documents->retrieve('d1')['items']);

        $series = ['series' => 'F001', 'lastNumber' => 7, 'documentType' => '01', 'establishmentCode' => null];
        $this->transport->push(200, ['data' => [$series]]);
        self::assertSame([$series], $this->tikkedo->series->all('20000000001'));
    }

    public function testCancelVoidSendsNoBody(): void
    {
        foreach (['retentions' => $this->tikkedo->retentions, 'perceptions' => $this->tikkedo->perceptions] as $path => $resource) {
            $this->transport->push(200, ['id' => 'r1', 'void' => null]);
            self::assertNull($resource->cancelVoid('r1')['void']);
            $req = $this->transport->last();
            self::assertSame('POST', $req['method']);
            self::assertSame("https://api.test/v1/{$path}/r1/void/cancel", $req['url']);
            self::assertEmpty($req['body']);
            self::assertArrayNotHasKey('Content-Type', $req['headers']);
        }
    }

    public function testCancelVoidIsNotRetried(): void
    {
        $this->transport->push(500, ['error' => 'INTERNAL_ERROR', 'message' => 'x']);
        $this->transport->push(200, ['id' => 'r1', 'void' => null]);
        $this->expectException(TikkedoException::class);
        $this->tikkedo->retentions->cancelVoid('r1');
    }

    public function testCreateRejectsUnknownOptions(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->tikkedo->documents->create([], ['idempotencyKey' => 'x']);
    }

    public function testRetrieveVoidAndFiles(): void
    {
        $this->transport->push(200, self::doc('a/b'))
            ->push(202, self::doc())
            ->push(200, '<xml/>')
            ->push(200, 'PK-zip')
            ->push(200, '%PDF-a4')
            ->push(200, '%PDF-ticket');

        $this->tikkedo->documents->retrieve('a/b');
        self::assertSame('https://api.test/v1/documents/a%2Fb', $this->transport->last()['url']);

        $this->tikkedo->documents->void('d1', ['reason' => 'Error en el RUC del cliente']);
        self::assertSame('https://api.test/v1/documents/d1/void', $this->transport->last()['url']);
        self::assertSame('{"reason":"Error en el RUC del cliente"}', $this->transport->last()['body']);
        self::assertArrayNotHasKey('Idempotency-Key', $this->transport->last()['headers']);

        self::assertSame('<xml/>', $this->tikkedo->documents->xml('d1'));
        self::assertSame('https://api.test/v1/documents/d1/xml', $this->transport->last()['url']);
        self::assertSame('PK-zip', $this->tikkedo->documents->cdr('d1'));
        self::assertSame('https://api.test/v1/documents/d1/cdr', $this->transport->last()['url']);
        self::assertSame('%PDF-a4', $this->tikkedo->documents->pdf('d1'));
        self::assertSame('https://api.test/v1/documents/d1/pdf', $this->transport->last()['url']);
        self::assertSame('%PDF-ticket', $this->tikkedo->documents->pdf('d1', ['format' => 'ticket']));
        self::assertSame('https://api.test/v1/documents/d1/pdf?format=ticket', $this->transport->last()['url']);
    }

    public function testDespatches(): void
    {
        $this->transport->push(201, ['id' => 'g1'])
            ->push(200, ['id' => 'g1'])
            ->push(200, ['object' => 'list', 'data' => [['id' => 'g1']], 'hasMore' => false, 'nextCursor' => null])
            ->push(200, '<xml/>')->push(200, 'zip')->push(200, 'pdf');

        $this->tikkedo->despatches->create(['despatchType' => '09'], ['idempotency_key' => 'despacho-2207']);
        self::assertSame('https://api.test/v1/despatches', $this->transport->last()['url']);
        self::assertSame('despacho-2207', $this->transport->last()['headers']['Idempotency-Key']);

        $this->tikkedo->despatches->retrieve('g1');
        self::assertSame('https://api.test/v1/despatches/g1', $this->transport->last()['url']);

        $page = $this->tikkedo->despatches->all(['despatchType' => '09,31']);
        self::assertCount(1, $page);
        self::assertSame('https://api.test/v1/despatches?despatchType=09%2C31', $this->transport->last()['url']);

        $this->tikkedo->despatches->xml('g1');
        self::assertSame('https://api.test/v1/despatches/g1/xml', $this->transport->last()['url']);
        $this->tikkedo->despatches->cdr('g1');
        self::assertSame('https://api.test/v1/despatches/g1/cdr', $this->transport->last()['url']);
        $this->tikkedo->despatches->pdf('g1');
        self::assertSame('https://api.test/v1/despatches/g1/pdf', $this->transport->last()['url']);
    }

    /**
     * @dataProvider agentResources
     *
     * @param 'retentions'|'perceptions' $name
     */
    public function testRetentionsAndPerceptions(string $name): void
    {
        $this->transport->push(500, ['error' => 'INTERNAL_ERROR', 'message' => 'x'])
            ->push(202, ['id' => 'r1'])
            ->push(200, ['id' => 'r1'])
            ->push(200, ['object' => 'list', 'data' => [['id' => 'r1']], 'hasMore' => true, 'nextCursor' => 'r1'])
            ->push(200, ['object' => 'list', 'data' => [['id' => 'r0']], 'hasMore' => false, 'nextCursor' => null])
            ->push(202, ['id' => 'r1'])
            ->push(200, '<xml/>')->push(200, 'zip')->push(200, 'pdf')->push(200, 'ticket');
        $resource = $this->tikkedo->{$name};
        $base = "https://api.test/v1/{$name}";

        // El reintento del 500 reenvía la misma llave y el mismo cuerpo.
        $resource->create(['series' => 'R001', 'items' => [['total' => '1180.00']]], ['idempotency_key' => 'pago-77', 'respond_async' => true]);
        self::assertSame($base, $this->transport->last()['url']);
        self::assertCount(2, $this->transport->requests);
        self::assertSame($this->transport->requests[0]['body'], $this->transport->requests[1]['body']);
        self::assertSame('pago-77', $this->transport->requests[0]['headers']['Idempotency-Key']);
        self::assertSame('pago-77', $this->transport->last()['headers']['Idempotency-Key']);
        self::assertSame('respond-async', $this->transport->last()['headers']['Prefer']);
        self::assertSame('{"series":"R001","items":[{"total":"1180.00"}]}', $this->transport->last()['body']);

        $resource->retrieve('r1');
        self::assertSame("{$base}/r1", $this->transport->last()['url']);

        $ids = [];
        foreach ($resource->all(['status' => 'pending'])->autoPagingIterator() as $item) {
            $ids[] = $item['id'];
        }
        self::assertSame(['r1', 'r0'], $ids);
        self::assertSame("{$base}?startingAfter=r1&status=pending", $this->transport->last()['url']);

        $resource->void('r1', ['reason' => 'Error en el proveedor']);
        self::assertSame("{$base}/r1/void", $this->transport->last()['url']);
        self::assertSame('{"reason":"Error en el proveedor"}', $this->transport->last()['body']);
        self::assertArrayNotHasKey('Idempotency-Key', $this->transport->last()['headers']);

        self::assertSame('<xml/>', $resource->xml('r1'));
        self::assertSame("{$base}/r1/xml", $this->transport->last()['url']);
        self::assertSame('zip', $resource->cdr('r1'));
        self::assertSame("{$base}/r1/cdr", $this->transport->last()['url']);
        self::assertSame('pdf', $resource->pdf('r1'));
        self::assertSame("{$base}/r1/pdf", $this->transport->last()['url']);
        self::assertSame('ticket', $resource->pdf('r1', ['format' => 'ticket']));
        self::assertSame("{$base}/r1/pdf?format=ticket", $this->transport->last()['url']);
    }

    /** @return list<array{string}> */
    public static function agentResources(): array
    {
        return [['retentions'], ['perceptions']];
    }

    public function testSeries(): void
    {
        $this->transport->push(200, ['data' => [['series' => 'F001', 'lastNumber' => 128]]])
            ->push(200, ['series' => 'F001', 'lastNumber' => 500]);

        self::assertSame([['series' => 'F001', 'lastNumber' => 128]], $this->tikkedo->series->all('20000000001'));
        self::assertSame('https://api.test/v1/series?issuerRuc=20000000001', $this->transport->last()['url']);

        $series = $this->tikkedo->series->setLastNumber(['issuerRuc' => '20000000001', 'series' => 'F001', 'lastNumber' => 500]);
        self::assertSame(500, $series['lastNumber']);
        self::assertSame('POST', $this->transport->last()['method']);
        self::assertSame('{"issuerRuc":"20000000001","series":"F001","lastNumber":500}', $this->transport->last()['body']);
    }

    public function testWebhookEndpoints(): void
    {
        $this->transport->push(201, ['id' => 'w1', 'secret' => 'whsec_x'])
            ->push(200, ['data' => [['id' => 'w1']]])
            ->push(204, '');

        $endpoint = $this->tikkedo->webhookEndpoints->create(['url' => 'https://example.com/hook', 'events' => ['document.*']]);
        self::assertSame('whsec_x', $endpoint['secret']);
        self::assertSame('https://api.test/v1/webhook-endpoints', $this->transport->last()['url']);

        self::assertSame([['id' => 'w1']], $this->tikkedo->webhookEndpoints->all());

        $this->tikkedo->webhookEndpoints->disable('w1');
        self::assertSame('DELETE', $this->transport->last()['method']);
        self::assertSame('https://api.test/v1/webhook-endpoints/w1', $this->transport->last()['url']);
    }

    public function testStatusSummaryWorksWithoutApiKey(): void
    {
        $transport = (new FakeTransport())->push(200, ['services' => []]);
        $client = new TikkedoClient(['api_key' => false, 'base_url' => 'https://api.test', 'transport' => $transport]);

        self::assertSame(['services' => []], $client->status->summary());
        self::assertSame('https://api.test/status/v1/summary', $transport->last()['url']);
        self::assertArrayNotHasKey('Authorization', $transport->last()['headers']);
    }

    public function testV1WithoutApiKeyFailsFast(): void
    {
        $client = new TikkedoClient(['transport' => new FakeTransport()]);

        $this->expectException(AuthenticationException::class);
        $client->documents->retrieve('d1');
    }

    public function testStringConfigAndUnknownOption(): void
    {
        self::assertInstanceOf(TikkedoClient::class, new TikkedoClient('tk_test_1'));

        $this->expectException(\InvalidArgumentException::class);
        new TikkedoClient(['apiKey' => 'x']);
    }
}
