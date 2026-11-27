<?php

declare(strict_types=1);

namespace Tikkedo\Tests;

final class PaginationTest extends TestCase
{
    public function testSinglePageIterationAndQuery(): void
    {
        $this->transport->push(200, ['object' => 'list', 'data' => [self::doc('a'), self::doc('b')], 'hasMore' => true, 'nextCursor' => 'b']);

        $page = $this->tikkedo->documents->all(['limit' => 2, 'status' => 'accepted', 'issuerRuc' => null]);

        self::assertSame('https://api.test/v1/documents?limit=2&status=accepted', $this->transport->last()['url']);
        self::assertCount(2, $page);
        self::assertTrue($page->hasMore);
        self::assertSame('b', $page->nextCursor);
        self::assertSame(['a', 'b'], array_column(iterator_to_array($page), 'id'));
    }

    public function testAutoPagingFollowsCursorAndKeepsFilters(): void
    {
        $this->transport
            ->push(200, ['object' => 'list', 'data' => [self::doc('a'), self::doc('b')], 'hasMore' => true, 'nextCursor' => 'b'])
            ->push(200, ['object' => 'list', 'data' => [self::doc('c')], 'hasMore' => false, 'nextCursor' => null]);

        $ids = [];
        foreach ($this->tikkedo->documents->all(['limit' => 2, 'documentType' => '01'])->autoPagingIterator() as $doc) {
            $ids[] = $doc['id'];
        }

        self::assertSame(['a', 'b', 'c'], $ids);
        self::assertCount(2, $this->transport->requests);
        self::assertSame('https://api.test/v1/documents?startingAfter=b&limit=2&documentType=01', $this->transport->requests[1]['url']);
    }

    public function testNextPageIsNullOnLastPage(): void
    {
        $this->transport->push(200, ['object' => 'list', 'data' => [], 'hasMore' => false, 'nextCursor' => null]);

        $page = $this->tikkedo->documents->all();
        self::assertNull($page->nextPage());
        self::assertSame([], iterator_to_array($page->autoPagingIterator()));
    }
}
