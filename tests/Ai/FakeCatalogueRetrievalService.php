<?php

namespace App\Tests\Ai;

use App\Ai\Contract\CatalogueRetrievalServiceInterface;
use App\Ai\Dto\CatalogueBook;

final class FakeCatalogueRetrievalService implements CatalogueRetrievalServiceInterface
{
    /** @param list<CatalogueBook> $books */
    public function __construct(public array $books = [])
    {
    }

    /** @var list<string> */
    public array $queries = [];

    public function findRelevantBooks(string $query, int $limit = 12): array
    {
        $this->queries[] = $query;

        return \array_slice($this->books, 0, $limit);
    }

    public function findCatalogueOverview(bool $onlyAvailable = false, int $limit = 50): array
    {
        $books = $onlyAvailable
            ? array_values(array_filter($this->books, static fn (CatalogueBook $book): bool => $book->available))
            : array_values($this->books);

        return \array_slice($books, 0, max(1, min($limit, 50)));
    }

    public function findBookById(int $id): ?CatalogueBook
    {
        foreach ($this->books as $book) {
            if ($book->id === $id) {
                return $book;
            }
        }

        return null;
    }
}
