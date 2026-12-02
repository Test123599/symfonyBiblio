<?php

namespace App\Ai\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ReaderAssistantRequest
{
    public const MAX_LENGTH = 2000;

    public function __construct(
        #[Assert\NotBlank(message: 'Veuillez saisir un message.')]
        #[Assert\Length(max: self::MAX_LENGTH, maxMessage: 'Le message ne peut pas dépasser {{ limit }} caractères.')]
        public string $message,
    ) {
    }
}
