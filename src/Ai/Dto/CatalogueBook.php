<?php

namespace App\Ai\Dto;

/**
 * Vue publique et sûre d'un livre réellement présent en base.
 */
final readonly class CatalogueBook
{
    public function __construct(
        public int $id,
        public string $title,
        public ?string $author,
        public ?string $category,
        public ?string $publisher,
        public ?string $isbn,
        public ?string $summary,
        public int $quantity,
        public bool $available,
        public string $availability,
        public ?int $year,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'titre' => $this->title,
            'auteur' => $this->author,
            'categorie' => $this->category,
            'editeur' => $this->publisher,
            'isbn' => $this->isbn,
            'resume' => $this->summary,
            'quantite' => $this->quantity,
            'disponible' => $this->available,
            'disponibilite' => $this->availability,
            'annee' => $this->year,
        ];
    }
}
