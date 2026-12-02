<?php

namespace App\Ai\Dto;

final readonly class RecommendedBook
{
    public function __construct(
        public CatalogueBook $book,
        public string $reason,
    ) {
    }
}
