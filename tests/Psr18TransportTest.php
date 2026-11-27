<?php

declare(strict_types=1);

namespace Tikkedo\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tikkedo\Exception\ConnectionException;
use Tikkedo\TikkedoClient;
use Tikkedo\Transport\Psr18Transport;

final class Psr18TransportTest extends TestCase
{
    public function testSendsThroughPsr18Client(): void
    {
        $client = new class () implements ClientInterface {
            public ?RequestInterface $request = null;

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->request = $request;

                return new Response(201, ['Idempotent-Replayed' => 'true'], '{"id":"d1"}');
            }
        };
        $factory = new Psr17Factory();
        $tikkedo = new TikkedoClient(['api_key' => 'tk_test_1', 'transport' => new Psr18Transport($client, $factory, $factory)]);

        self::assertSame(['id' => 'd1'], $tikkedo->documents->create(['documentType' => '01'], ['idempotency_key' => 'k1']));
        self::assertSame('true', $tikkedo->getLastResponse()?->header('idempotent-replayed'));
        self::assertNotNull($client->request);
        self::assertSame('https://api.tikkedo.com/v1/documents', (string) $client->request->getUri());
        self::assertSame('k1', $client->request->getHeaderLine('Idempotency-Key'));
        self::assertSame('{"documentType":"01"}', (string) $client->request->getBody());
    }

    public function testClientExceptionBecomesConnectionException(): void
    {
        $client = new class () implements ClientInterface {
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                throw new class ($request) extends \RuntimeException implements NetworkExceptionInterface {
                    public function __construct(private readonly RequestInterface $request)
                    {
                        parent::__construct('down');
                    }

                    public function getRequest(): RequestInterface
                    {
                        return $this->request;
                    }
                };
            }
        };
        $factory = new Psr17Factory();
        $tikkedo = new TikkedoClient(['transport' => new Psr18Transport($client, $factory, $factory), 'max_retries' => 0]);

        $this->expectException(ConnectionException::class);
        $tikkedo->status->summary();
    }
}
