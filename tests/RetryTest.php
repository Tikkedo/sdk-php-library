<?php

declare(strict_types=1);

namespace Tikkedo\Tests;

use Tikkedo\Exception\ApiException;
use Tikkedo\Exception\ConnectionException;

final class RetryTest extends TestCase
{
    public function testCreateRetriesNetworkErrorAnd500WithSameKeyAndBody(): void
    {
        $this->transport->pushNetworkError()
            ->push(500, ['error' => 'INTERNAL_ERROR', 'message' => 'x'])
            ->push(201, self::doc());

        $doc = $this->tikkedo->documents->create(['documentType' => '01', 'series' => 'F001']);

        self::assertSame('d1', $doc['id']);
        self::assertCount(3, $this->transport->requests);
        $keys = array_unique(array_map(static fn (array $r): string => $r['headers']['Idempotency-Key'], $this->transport->requests));
        $bodies = array_unique(array_map(static fn (array $r): ?string => $r['body'], $this->transport->requests));
        self::assertCount(1, $keys, 'La Idempotency-Key se reutiliza en cada reintento.');
        self::assertCount(1, $bodies, 'El cuerpo se reenvía byte por byte.');
        self::assertCount(2, $this->sleeps);
    }

    public function testBackoffIsExponentialWithJitter(): void
    {
        $this->transport->push(503)->push(503)->push(200, self::doc());

        $this->tikkedo->documents->retrieve('d1');

        [$first, $second] = $this->sleeps;
        self::assertGreaterThanOrEqual(0.25, $first);
        self::assertLessThanOrEqual(0.5, $first);
        self::assertGreaterThanOrEqual(0.5, $second);
        self::assertLessThanOrEqual(1.0, $second);
    }

    public function testRateLimitHonorsRetryAfter(): void
    {
        $this->transport->push(429, ['error' => 'RATE_LIMITED', 'message' => 'x'], ['Retry-After' => '3'])->push(200, self::doc());

        $this->tikkedo->documents->retrieve('d1');

        self::assertSame([3.0], $this->sleeps);
    }

    public function testRateLimitRetriesEvenNonIdempotentPost(): void
    {
        $this->transport->push(429, ['error' => 'RATE_LIMITED', 'message' => 'x'], ['Retry-After' => '1'])->push(201, ['id' => 'w1']);

        self::assertSame(['id' => 'w1'], $this->tikkedo->webhookEndpoints->create(['url' => 'https://example.com']));
        self::assertCount(2, $this->transport->requests);
    }

    public function testGivesUpAfterMaxRetries(): void
    {
        $this->transport->push(500)->push(500)->push(500);

        try {
            $this->tikkedo->documents->retrieve('d1');
            self::fail('Se esperaba ApiException.');
        } catch (ApiException $e) {
            self::assertSame(500, $e->getStatus());
        }
        self::assertCount(3, $this->transport->requests, '1 intento + max_retries (2).');
    }

    public function testNonIdempotentPostIsNotRetriedOn5xxOrNetworkError(): void
    {
        $this->transport->push(500, ['error' => 'INTERNAL_ERROR', 'message' => 'x']);
        try {
            $this->tikkedo->webhookEndpoints->create(['url' => 'https://example.com']);
            self::fail('Se esperaba ApiException.');
        } catch (ApiException) {
        }

        $this->transport->pushNetworkError();
        try {
            $this->tikkedo->documents->void('d1', ['reason' => 'Error en el RUC']);
            self::fail('Se esperaba ConnectionException.');
        } catch (ConnectionException) {
        }

        self::assertCount(2, $this->transport->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testNetworkErrorSurfacesAfterRetries(): void
    {
        $this->transport->pushNetworkError()->pushNetworkError()->pushNetworkError();

        $this->expectException(ConnectionException::class);
        $this->tikkedo->documents->all();
    }
}
