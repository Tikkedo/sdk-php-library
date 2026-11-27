<?php

declare(strict_types=1);

namespace Tikkedo\Resource;

use Tikkedo\TikkedoClient;

/**
 * @internal
 */
abstract class AbstractResource
{
    public function __construct(protected readonly TikkedoClient $client)
    {
    }

    protected static function path(string $base, string $id, string $suffix = ''): string
    {
        return $base . '/' . rawurlencode($id) . $suffix;
    }

    /**
     * @param array<string, mixed> $response
     *
     * @return list<array<string, mixed>>
     */
    protected static function data(array $response): array
    {
        /** @var list<array<string, mixed>> */
        return is_array($response['data'] ?? null) ? array_values($response['data']) : [];
    }
}
