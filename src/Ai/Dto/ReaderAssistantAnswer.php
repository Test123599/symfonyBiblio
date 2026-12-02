<?php

namespace App\Ai\Dto;

final readonly class ReaderAssistantAnswer
{
    public const STATUS_OK = 'ok';
    public const STATUS_INVALID_REQUEST = 'invalid_request';
    public const STATUS_TOO_LONG = 'too_long';
    public const STATUS_FORBIDDEN = 'forbidden';
    public const STATUS_PROVIDER_UNAVAILABLE = 'provider_unavailable';

    /**
     * @param list<CatalogueBook> $books
     * @param list<AiMessage> $conversation
     */
    public function __construct(
        public string $status,
        public string $message,
        public array $books = [],
        public bool $providerAvailable = true,
        public array $conversation = [],
    ) {
    }
}
