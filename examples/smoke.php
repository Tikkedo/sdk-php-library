<?php

// Prueba de solo lectura contra una API real: lista los últimos comprobantes y el estado de SUNAT.
// Uso: TIKKEDO_API_KEY=tk_test_... TIKKEDO_BASE_URL=http://localhost:8090 php examples/smoke.php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Tikkedo\Exception\TikkedoException;
use Tikkedo\TikkedoClient;

$tikkedo = new TikkedoClient([
    'api_key' => getenv('TIKKEDO_API_KEY'),
    'base_url' => getenv('TIKKEDO_BASE_URL') ?: TikkedoClient::DEFAULT_BASE_URL,
]);

try {
    $page = $tikkedo->documents->all(['limit' => 3]);
    printf("Página: %d comprobantes, hasMore=%s\n", count($page), $page->hasMore ? 'true' : 'false');
    foreach ($page as $doc) {
        printf("- %s %s %s\n", (string) $doc['number'], (string) $doc['status'], (string) $doc['issueDate']);
    }

    $count = 0;
    foreach ($tikkedo->documents->all(['limit' => 2])->autoPagingIterator() as $doc) {
        if (++$count >= 5) {
            break;
        }
    }
    printf("Autopaginación: %d comprobantes leídos\n", $count);

    if ($page->data !== []) {
        $first = $tikkedo->documents->retrieve((string) $page->data[0]['id']);
        printf("Obtener: %s (%s)\n", (string) $first['number'], (string) $first['status']);
    }

    $summary = $tikkedo->status->summary();
    printf("Estado: claves %s\n", implode(', ', array_keys($summary)));
} catch (TikkedoException $e) {
    fprintf(STDERR, "%s: %s (HTTP %s, %s)\n", $e::class, $e->getMessage(), (string) $e->getStatus(), (string) $e->getErrorCode());
    exit(1);
}
