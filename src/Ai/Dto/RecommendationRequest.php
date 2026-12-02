<?php

namespace App\Ai\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RecommendationRequest
{
    public const MAX_LENGTH = 2000;

    public function __construct(
        #[Assert\NotBlank(message: 'Veuillez décrire votre demande.')]
        #[Assert\Length(max: self::MAX_LENGTH, maxMessage: 'La demande ne peut pas dépasser {{ limit }} caractères.')]
        public string $query,
    ) {
    }
}
