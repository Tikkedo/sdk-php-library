<?php

declare(strict_types=1);

namespace Tikkedo;

use ArrayIterator;
use Closure;
use Countable;
use Generator;
use IteratorAggregate;

/**
 * Una página de un listado con paginación por cursor.
 *
 * `foreach ($page as $item)` recorre solo esta página; `autoPagingIterator()` recorre todas.
 *
 * @implements IteratorAggregate<int, array<string, mixed>>
 */
final class Collection implements IteratorAggregate, Countable
{
    /**
     * @param list<array<string, mixed>> $data
     * @param Closure(string): self $fetchAfter Pide la página que sigue al cursor dado.
     */
    public function __construct(
        public readonly array $data,
        public readonly bool $hasMore,
        public readonly ?string $nextCursor,
        private readonly Closure $fetchAfter,
    ) {
    }

    /** La página siguiente, o `null` si esta es la última. */
    public function nextPage(): ?self
    {
        if (!$this->hasMore || $this->nextCursor === null) {
            return null;
        }

        return ($this->fetchAfter)($this->nextCursor);
    }

    /**
     * Recorre esta página y las siguientes, pidiéndolas a la API a medida que se necesitan.
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function autoPagingIterator(): Generator
    {
        $page = $this;
        while ($page !== null) {
            foreach ($page->data as $item) {
                yield $item;
            }
            $page = $page->nextPage();
        }
    }

    /** @return ArrayIterator<int, array<string, mixed>> */
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->data);
    }

    public function count(): int
    {
        return count($this->data);
    }
}
