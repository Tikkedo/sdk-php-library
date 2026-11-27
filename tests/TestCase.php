<?php

declare(strict_types=1);

namespace Tikkedo\Tests;

use Tikkedo\TikkedoClient;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected FakeTransport $transport;
    /** @var list<float> */
    protected array $sleeps = [];
    protected TikkedoClient $tikkedo;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->tikkedo = new TikkedoClient([
            'api_key' => 'tk_test_123',
            'base_url' => 'https://api.test',
            'transport' => $this->transport,
            'sleeper' => function (float $seconds): void {
                $this->sleeps[] = $seconds;
            },
        ]);
    }

    /** @return array<string, mixed> */
    protected static function doc(string $id = 'd1'): array
    {
        return ['id' => $id, 'object' => 'document', 'status' => 'accepted'];
    }
}
