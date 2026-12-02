<?php

namespace App\Ai\Contract;

use App\Ai\Dto\CatalogueBook;

/**
 * Recherche Doctrine fermée : le LLM ne reçoit jamais d'accès SQL ou base de données.
 */
interface CatalogueRetrievalServiceInterface
{
    /** @return list<CatalogueBook> */
    public function findRelevantBooks(string $query, int $limit = 12): array;

    /**
     * Vue catalogue réelle et exhaustive (bornée) utilisée pour les réponses factuelles
     * construites directement depuis Doctrine, sans génération par le LLM.
     *
     * @return list<CatalogueBook>
     */
    public function findCatalogueOverview(bool $onlyAvailable = false, int $limit = 50): array;

    public function findBookById(int $id): ?CatalogueBook;
}
