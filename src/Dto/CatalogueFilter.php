<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CatalogueFilter
{
    public function __construct(
        #[Assert\Length(max: 100)]
        public ?string $titre = null,
        #[Assert\Length(max: 100)]
        public ?string $auteur = null,
        #[Assert\Length(max: 100)]
        public ?string $categorie = null,
        #[Assert\Length(max: 100)]
        public ?string $editeur = null,
    ) {
    }

    public function isEmpty(): bool
    {
        foreach ([$this->titre, $this->auteur, $this->categorie, $this->editeur] as $value) {
            if ($value !== null && trim($value) !== '') {
                return false;
            }
        }

        return true;
    }
}
