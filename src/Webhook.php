<?php

declare(strict_types=1);

namespace Tikkedo;

use Tikkedo\Exception\SignatureVerificationException;

/**
 * Verificación de la firma de los webhooks (cabecera `X-Tikkedo-Signature: t=<unix>,v1=<hex>`).
 *
 * @see https://docs.tikkedo.com/webhooks/verify-signature/
 */
final class Webhook
{
    public const SIGNATURE_HEADER = 'X-Tikkedo-Signature';
    public const DEFAULT_TOLERANCE = 300;

    /**
     * Verifica la firma y devuelve el evento decodificado.
     *
     * @param string $payload Cuerpo crudo de la petición, sin parsear (p. ej. `file_get_contents('php://input')`).
     * @param string|null $sigHeader Valor de `X-Tikkedo-Signature`.
     * @param string $secret Secreto del endpoint (`whsec_…`), tal cual.
     * @param int $tolerance Segundos máximos entre `t` y la hora actual.
     *
     * @return array<string, mixed>
     *
     * @throws SignatureVerificationException
     */
    public static function constructEvent(string $payload, ?string $sigHeader, string $secret, int $tolerance = self::DEFAULT_TOLERANCE, ?int $now = null): array
    {
        $error = self::verificationError($payload, $sigHeader, $secret, $tolerance, $now ?? time());
        if ($error !== null) {
            throw new SignatureVerificationException($error);
        }

        $event = json_decode($payload, true);
        if (!is_array($event)) {
            throw new SignatureVerificationException('El cuerpo del webhook no es JSON válido.');
        }

        /** @var array<string, mixed> $event */
        return $event;
    }

    /**
     * Igual que constructEvent, pero solo responde si la firma es válida.
     */
    public static function verifySignature(string $payload, ?string $sigHeader, string $secret, int $tolerance = self::DEFAULT_TOLERANCE, ?int $now = null): bool
    {
        return self::verificationError($payload, $sigHeader, $secret, $tolerance, $now ?? time()) === null;
    }

    private static function verificationError(string $payload, ?string $sigHeader, string $secret, int $tolerance, int $now): ?string
    {
        $parts = [];
        foreach (explode(',', $sigHeader ?? '') as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) === 2) {
                $parts[$pair[0]] = $pair[1];
            }
        }
        if (!isset($parts['t'], $parts['v1']) || !ctype_digit($parts['t'])) {
            return 'La cabecera X-Tikkedo-Signature falta o no tiene el formato t=<unix>,v1=<hex>.';
        }

        $timestamp = (int) $parts['t'];
        if (abs($now - $timestamp) > $tolerance) {
            return 'La firma del webhook está fuera de la tolerancia de tiempo.';
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        if (!hash_equals($expected, $parts['v1'])) {
            return 'La firma del webhook no coincide.';
        }

        return null;
    }
}
