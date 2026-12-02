<?php

namespace App\Ai\Service;

use App\Ai\Dto\CatalogueBook;
use App\Ai\Dto\RecommendedBook;
use App\Ai\Exception\AiResponseInvalidException;

/**
 * Convertit une réponse LLM non fiable en recommandations vérifiées.
 */
final class RecommendationResponseParser
{
    private const MAX_RECOMMENDATIONS = 4;
    private const MAX_REASON_LENGTH = 600;

    /**
     * @param list<CatalogueBook> $catalogue
     * @return list<RecommendedBook>
     */
    public function parse(string $rawResponse, array $catalogue): array
    {
        $payload = $this->decodeJson($rawResponse);

        if (!\is_array($payload) || !isset($payload['recommendations']) || !\is_array($payload['recommendations'])) {
            throw new AiResponseInvalidException('Réponse IA structurée invalide.');
        }

        /** @var array<int, CatalogueBook> $booksById */
        $booksById = [];
        foreach ($catalogue as $book) {
            $booksById[$book->id] = $book;
        }

        $recommendations = [];
        $seen = [];

        foreach ($payload['recommendations'] as $item) {
            if (!\is_array($item)) {
                continue;
            }

            $bookId = $item['book_id'] ?? null;

            if (\is_int($bookId)) {
                $id = $bookId;
            } elseif (\is_string($bookId) && preg_match('/^\d+$/', $bookId)) {
                $id = (int) $bookId;
            } else {
                // Identifiant inconnu, absent, booléen ou flottant : rejeté.
                continue;
            }

            if ($id <= 0 || !isset($booksById[$id]) || isset($seen[$id])) {
                continue; // livre inconnu ou non fourni au LLM : jamais affiché
            }

            $reason = $item['reason'] ?? null;
            if (!\is_string($reason) || trim($reason) === '') {
                continue; // pas d'explication vérifiable : pas de recommandation
            }

            $recommendations[] = new RecommendedBook(
                book: $booksById[$id],
                reason: mb_substr(trim($reason), 0, self::MAX_REASON_LENGTH),
            );
            $seen[$id] = true;

            if (\count($recommendations) >= self::MAX_RECOMMENDATIONS) {
                break;
            }
        }

        return $recommendations;
    }

    /** @return array<string, mixed> */
    private function decodeJson(string $rawResponse): array
    {
        $json = trim($rawResponse);
        $json = (string) preg_replace('/^```(?:json)?\s*/iu', '', $json);
        $json = (string) preg_replace('/\s*```$/u', '', $json);

        try {
            $decoded = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $start = strpos($json, '{');
            $end = strrpos($json, '}');

            if ($start === false || $end === false || $end <= $start) {
                throw new AiResponseInvalidException('Réponse IA non JSON.');
            }

            try {
                $decoded = json_decode(substr($json, $start, $end - $start + 1), true, 32, JSON_THROW_ON_ERROR);
            } catch (\JsonException $exception) {
                throw new AiResponseInvalidException('Réponse IA JSON invalide.', 0, $exception);
            }
        }

        if (!\is_array($decoded)) {
            throw new AiResponseInvalidException('Réponse IA invalide.');
        }

        return $decoded;
    }
}
