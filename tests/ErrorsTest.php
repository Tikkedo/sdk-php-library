<?php

declare(strict_types=1);

namespace Tikkedo\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Tikkedo\Exception\ApiException;
use Tikkedo\Exception\AuthenticationException;
use Tikkedo\Exception\ConflictException;
use Tikkedo\Exception\NotFoundException;
use Tikkedo\Exception\PermissionException;
use Tikkedo\Exception\RateLimitException;
use Tikkedo\Exception\TikkedoException;
use Tikkedo\Exception\ValidationException;

final class ErrorsTest extends TestCase
{
    /** @return iterable<string, array{int, string, class-string<TikkedoException>}> */
    public static function errors(): iterable
    {
        yield 'invalid json' => [400, 'INVALID_JSON', ValidationException::class];
        yield 'unauthorized' => [401, 'UNAUTHORIZED', AuthenticationException::class];
        yield 'production' => [403, 'PRODUCTION_NOT_ENABLED', PermissionException::class];
        yield 'not found' => [404, 'NOT_FOUND', NotFoundException::class];
        yield 'not available' => [404, 'NOT_AVAILABLE', NotFoundException::class];
        yield 'conflict' => [409, 'IDEMPOTENCY_KEY_REUSED', ConflictException::class];
        yield 'void in progress' => [409, 'VOID_IN_PROGRESS', ConflictException::class];
        yield 'already voided' => [409, 'ALREADY_VOIDED', ConflictException::class];
        yield 'not voidable' => [409, 'NOT_VOIDABLE', ConflictException::class];
        yield 'void already sent' => [409, 'VOID_ALREADY_SENT', ConflictException::class];
        yield 'no pending void' => [409, 'NO_PENDING_VOID', ConflictException::class];
        yield 'void deadline' => [422, 'VOID_DEADLINE_PASSED', ValidationException::class];
        yield 'invalid cursor' => [422, 'INVALID_CURSOR', ValidationException::class];
        yield 'too large' => [413, 'PAYLOAD_TOO_LARGE', ValidationException::class];
        yield 'media type' => [415, 'UNSUPPORTED_MEDIA_TYPE', ValidationException::class];
        yield 'validation' => [422, 'VALIDATION_ERROR', ValidationException::class];
        yield 'rate limited' => [429, 'RATE_LIMITED', RateLimitException::class];
        yield 'internal' => [500, 'INTERNAL_ERROR', ApiException::class];
        yield 'pdf' => [503, 'PDF_UNAVAILABLE', ApiException::class];
    }

    /** @param class-string<TikkedoException> $class */
    #[DataProvider('errors')]
    public function testMapsStatusToException(int $status, string $code, string $class): void
    {
        $client = new \Tikkedo\TikkedoClient(['api_key' => 'tk_test_1', 'transport' => $this->transport, 'max_retries' => 0]);
        $this->transport->push($status, ['error' => $code, 'message' => 'mensaje'], ['X-Request-Id' => 'req_1']);

        try {
            $client->documents->retrieve('d1');
            self::fail('Se esperaba una excepción.');
        } catch (TikkedoException $e) {
            self::assertInstanceOf($class, $e);
            self::assertSame($status, $e->getStatus());
            self::assertSame($code, $e->getErrorCode());
            self::assertSame('mensaje', $e->getMessage());
            self::assertSame('req_1', $e->getRequestId());
        }
    }

    public function testValidationDetails(): void
    {
        $this->transport->push(422, [
            'error' => 'VALIDATION_ERROR',
            'message' => 'La solicitud tiene datos inválidos',
            'details' => [['field' => 'items.0.quantity', 'message' => 'debe ser un número positivo']],
        ]);

        try {
            $this->tikkedo->documents->create(['documentType' => '01']);
            self::fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame([['field' => 'items.0.quantity', 'message' => 'debe ser un número positivo']], $e->getDetails());
            self::assertNull($e->getRequestId());
        }
        self::assertCount(1, $this->transport->requests, 'Un 4xx no se reintenta.');
    }

    public function testNonJsonErrorBody(): void
    {
        $this->transport->push(502, '<html>Bad gateway</html>')->push(502, '')->push(502, '');

        try {
            $this->tikkedo->status->summary();
            self::fail('Se esperaba ApiException.');
        } catch (ApiException $e) {
            self::assertSame(502, $e->getStatus());
            self::assertNull($e->getErrorCode());
            self::assertStringContainsString('502', $e->getMessage());
        }
    }

    public function testRateLimitRetryAfter(): void
    {
        $client = new \Tikkedo\TikkedoClient(['api_key' => 'tk_test_1', 'transport' => $this->transport, 'max_retries' => 0]);
        $this->transport->push(429, ['error' => 'RATE_LIMITED', 'message' => 'límite'], ['Retry-After' => '7']);

        try {
            $client->documents->all();
            self::fail('Se esperaba RateLimitException.');
        } catch (RateLimitException $e) {
            self::assertSame(7, $e->getRetryAfter());
        }
    }

    public function testInvalidJsonSuccessBody(): void
    {
        $this->transport->push(200, 'not json');

        $this->expectException(TikkedoException::class);
        $this->tikkedo->documents->retrieve('d1');
    }
}
