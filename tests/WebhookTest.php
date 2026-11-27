<?php

declare(strict_types=1);

namespace Tikkedo\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tikkedo\Exception\SignatureVerificationException;
use Tikkedo\Webhook;

final class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_test_secret';
    private const PAYLOAD = '{"id":"evt_1","type":"document.accepted"}';
    private const T = 1795662016;
    // Vector calculado aparte con: printf '<t>.<payload>' | openssl dgst -sha256 -hmac whsec_test_secret
    private const V1 = 'd4765cac27a5ce864a8e931d3c0d302d1d60a7b2a4e11c69c061b306500f68f4';

    public function testValidSignature(): void
    {
        $event = Webhook::constructEvent(self::PAYLOAD, 't=' . self::T . ',v1=' . self::V1, self::SECRET, 300, self::T + 10);

        self::assertSame(['id' => 'evt_1', 'type' => 'document.accepted'], $event);
    }

    public function testToleratesSpacesAndOrder(): void
    {
        self::assertTrue(Webhook::verifySignature(self::PAYLOAD, ' v1=' . self::V1 . ' , t=' . self::T, self::SECRET, 300, self::T));
    }

    public function testUsesCurrentTimeByDefault(): void
    {
        $t = time();
        $sig = hash_hmac('sha256', $t . '.' . self::PAYLOAD, self::SECRET);

        self::assertTrue(Webhook::verifySignature(self::PAYLOAD, "t={$t},v1={$sig}", self::SECRET));
    }

    /** @return iterable<string, array{string, ?string, string, int}> */
    public static function invalid(): iterable
    {
        $header = 't=' . self::T . ',v1=' . self::V1;
        yield 'cuerpo modificado' => [self::PAYLOAD . ' ', $header, self::SECRET, self::T];
        yield 'otro secreto' => [self::PAYLOAD, $header, 'whsec_otro', self::T];
        yield 'firma vieja' => [self::PAYLOAD, $header, self::SECRET, self::T + 301];
        yield 'firma futura' => [self::PAYLOAD, $header, self::SECRET, self::T - 301];
        yield 'sin cabecera' => [self::PAYLOAD, null, self::SECRET, self::T];
        yield 'sin v1' => [self::PAYLOAD, 't=' . self::T, self::SECRET, self::T];
        yield 't no numérico' => [self::PAYLOAD, 't=abc,v1=' . self::V1, self::SECRET, self::T];
        yield 'v1 en mayúsculas' => [self::PAYLOAD, 't=' . self::T . ',v1=' . strtoupper(self::V1), self::SECRET, self::T];
    }

    #[DataProvider('invalid')]
    public function testInvalidSignatures(string $payload, ?string $header, string $secret, int $now): void
    {
        self::assertFalse(Webhook::verifySignature($payload, $header, $secret, 300, $now));

        $this->expectException(SignatureVerificationException::class);
        Webhook::constructEvent($payload, $header, $secret, 300, $now);
    }

    public function testBoundaryOfTolerance(): void
    {
        self::assertTrue(Webhook::verifySignature(self::PAYLOAD, 't=' . self::T . ',v1=' . self::V1, self::SECRET, 300, self::T + 300));
    }

    public function testValidSignatureButNonJsonBody(): void
    {
        $sig = hash_hmac('sha256', self::T . '.not-json', self::SECRET);

        $this->expectException(SignatureVerificationException::class);
        Webhook::constructEvent('not-json', 't=' . self::T . ',v1=' . $sig, self::SECRET, 300, self::T);
    }
}
