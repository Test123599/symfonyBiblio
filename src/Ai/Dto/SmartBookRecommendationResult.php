<?php

namespace App\Ai\Dto;

final readonly class SmartBookRecommendationResult
{
    public const STATUS_OK = 'ok';
    public const STATUS_INVALID_REQUEST = 'invalid_request';
    public const STATUS_TOO_LONG = 'too_long';
    public const STATUS_FORBIDDEN = 'forbidden';
    public const STATUS_NO_MATCHING_BOOKS = 'no_matching_books';
    public const STATUS_PROVIDER_UNAVAILABLE = 'provider_unavailable';

    /**
     * @param list<RecommendedBook> $recommendations
     */
    public function __construct(
        public string $status,
        public string $message,
        public array $recommendations = [],
        public bool $providerAvailable = true,
        public string $query = '',
    ) {
    }
}
