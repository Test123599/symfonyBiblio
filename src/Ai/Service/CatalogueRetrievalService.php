<?php

namespace App\Ai\Service;

use App\Ai\Contract\CatalogueRetrievalServiceInterface;
use App\Ai\Dto\CatalogueBook;
use App\Entity\Book;
use App\Repository\BookRepository;

/**
 * Recherche Doctrine fermée sur les champs catalogue publics.
 */
final class CatalogueRetrievalService implements CatalogueRetrievalServiceInterface
{
    private const STOP_WORDS = [
        // Français
        'a', 'ai', 'au', 'aux', 'avec', 'besoin', 'book', 'books', 'bonjour', 'car', 'ce', 'cet', 'cette', 'cherche', 'chercher',
        'dans', 'de', 'des', 'disponibilité', 'disponibilite', 'disponible', 'disponibles', 'donne', 'donnez', 'du', 'en',
        'bibliothèque', 'bibliotheque', 'catalogue', 'catalog',
        'est', 'et', 'faire', 'je', 'la', 'le', 'les', 'livre', 'livres', 'ma', 'mes', 'mon', 'no', 'non', 'ou',
        'ouvrage', 'ouvrages', 'par', 'peux', 'pour', 'propose', 'proposer', 'présenter', 'presenter', 'quel', 'quelle',
        'quels', 'quelles', 'que', 'qui', 'recommande', 'recommander', 'recommandation', 'souhaite', 'suggere', 'suggérer',
        'sur', 'tu', 'un', 'une', 'veux', 'veut', 'voudrais', 'notre', 'contient', 'contenu', 'quoi', 'combien', 'comment',
        // Verbes et qualificatifs génériques d'une demande de lecture/recommandation : ils ne
        // désignent aucun contenu précis et ne doivent pas empêcher la vue catalogue réelle.
        'lire', 'lecture', 'intéressant', 'interessant', 'débutant', 'debutant', 'avancé', 'avance',
        'bon', 'bonne', 'meilleur', 'meilleure', 'utile', 'simple', 'facile', 'clair', 'claire',
        'plaisir', 'découvrir', 'decouvrir', 'apprendre', 'emprunter', 'emprunt', 'retour', 'retours',
        'réserver', 'reserver', 'réservation', 'reservation', 'annuler', 'annulation', 'expiration', 'expirée', 'expiree',
        // Anglais
        'a', 'about', 'an', 'and', 'are', 'book', 'books', 'can', 'do', 'find', 'for', 'from', 'i', 'in', 'interested',
        'is', 'me', 'my', 'of', 'on', 'or', 'recommend', 'recommendation', 'recommendations', 'show', 'suggest',
        'the', 'to', 'want', 'wants', 'what', 'which', 'with', 'you',
    ];

    public function __construct(
        private readonly BookRepository $bookRepository,
    ) {
    }

    /** @return list<CatalogueBook> */
    public function findRelevantBooks(string $query, int $limit = 12): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $limit = max(1, min($limit, 50));
        $keywords = $this->extractKeywords($query);

        /** @var array<int, Book> $books */
        $books = [];
        /** @var array<int, int> $scores nombre de mots-clés distincts qui correspondent au livre */
        $scores = [];

        $addBook = static function (Book $book, int $weight = 1) use (&$books, &$scores): void {
            $id = $book->getId();
            if ($id === null) {
                return;
            }

            $books[$id] = $book;
            $scores[$id] = ($scores[$id] ?? 0) + $weight;
        };

        // Correspondance exacte sur la phrase : une seule requête, poids fort.
        // On ne lance PAS 4 recherches de phrase complète : une question naturelle ne matche presque jamais.
        foreach ($this->bookRepository->searchCatalogue(titre: $query) as $book) {
            $addBook($book, 2);
        }

        // Un mot-clé à la fois, mais un nombre BORNÉ (≤ MAX_KEYWORDS) et une requête combinée par mot-clé.
        // Le score privilégie les livres qui correspondent à plusieurs mots-clés : un mot fréquent ne
        // peut plus évincer le terme unique/discriminant avant le tri final.
        foreach ($keywords as $keyword) {
            foreach ($this->bookRepository->searchCatalogueKeywords([$keyword], $limit) as $book) {
                $addBook($book);
            }
        }

        // Question générale sur le catalogue (« présente les livres disponibles », « que contient
        // la bibliothèque ? ») : aucun mot-clé ne correspond forcément à un titre. Dans ce cas,
        // on interroge réellement le catalogue au lieu de laisser le LLM croire qu'il est vide.
        // Si la question contient un terme de contenu (« livre Princess »), on ne remplace pas
        // l'absence de correspondance par tout le catalogue.
        if ($books === [] && $this->isCatalogueOverviewQuery($query) && $this->hasOnlyCatalogueIntentKeywords($keywords)) {
            $onlyAvailable = $this->isAvailabilityQuery($query);
            $overview = $this->bookRepository->findCatalogueOverview($onlyAvailable, $limit);

            // S'il n'y a aucun livre disponible, fournir quand même les livres réels (marqués
            // indisponibles) pour que l'IA puisse répondre sans prétendre que le catalogue est vide.
            if ($overview === [] && $onlyAvailable) {
                $overview = $this->bookRepository->findCatalogueOverview(false, $limit);
            }

            foreach ($overview as $book) {
                $addBook($book);
            }
        }

        $values = array_values($books);
        usort($values, static function (Book $a, Book $b) use ($scores): int {
            $score = ($scores[$b->getId()] ?? 0) <=> ($scores[$a->getId()] ?? 0);

            return $score
                ?: strcasecmp((string) $a->getTitre(), (string) $b->getTitre())
                ?: ($a->getId() <=> $b->getId());
        });

        return array_map($this->fromBook(...), \array_slice($values, 0, $limit));
    }

    /** @return list<CatalogueBook> */
    public function findCatalogueOverview(bool $onlyAvailable = false, int $limit = 50): array
    {
        $limit = max(1, min($limit, 50));

        return array_map(
            $this->fromBook(...),
            $this->bookRepository->findCatalogueOverview($onlyAvailable, $limit),
        );
    }

    public function findBookById(int $id): ?CatalogueBook
    {
        $book = $this->bookRepository->find($id);

        return $book instanceof Book ? $this->fromBook($book) : null;
    }

    public function fromBook(Book $book): CatalogueBook
    {
        $author = null;
        if ($book->getAuthor() !== null) {
            $author = trim(((string) $book->getAuthor()->getPrénom()).' '.((string) $book->getAuthor()->getNom()));
            $author = $author !== '' ? $author : null;
        }

        $quantity = max(0, $book->getQuantité() ?? 0);
        $available = $book->isAvailable();
        $year = $book->getAnnée()?->format('Y');

        return new CatalogueBook(
            id: (int) $book->getId(),
            title: $book->getTitre() ?? 'Titre non renseigné',
            author: $author,
            category: $book->getCategory()?->getNom(),
            publisher: $book->getPublisher()?->getNom(),
            isbn: $book->getIsbn(),
            summary: $book->getRésumé(),
            quantity: $quantity,
            available: $available,
            availability: $available ? Book::STATUS_AVAILABLE : Book::STATUS_UNAVAILABLE,
            year: $year !== null ? (int) $year : null,
        );
    }

    /** Termes indiquant une question générale sur le catalogue ou la bibliothèque. */
    private const CATALOGUE_INTENT_TERMS = [
        'catalogue', 'catalog', 'bibliothèque', 'bibliotheque', 'livre', 'livres',
        'ouvrage', 'ouvrages', 'book', 'books',
    ];

    /** Termes indiquant que l'étudiant demande ce qui est réellement disponible. */
    private const AVAILABILITY_INTENT_TERMS = [
        'disponible', 'disponibles', 'disponibilité', 'disponibilite', 'stock', 'exemplaire', 'exemplaires',
    ];

    /** Termes indiquant une demande de présentation / liste. */
    private const LISTING_INTENT_TERMS = [
        'présenter', 'presenter', 'présente', 'presente', 'lister', 'liste',
        'montrer', 'montre', 'afficher', 'affiche',
    ];

    /** Nombre maximum de mots-clés utiles retenus : évite une requête SQL par mot d'une question entière. */
    private const MAX_KEYWORDS = 5;

    /** Longueur maximale d'un mot-clé (protection base + recherche LIKE bornée). */
    private const MAX_KEYWORD_LENGTH = 50;

    private function isCatalogueOverviewQuery(string $query): bool
    {
        $normalized = mb_strtolower($query);

        foreach (array_merge(self::CATALOGUE_INTENT_TERMS, self::AVAILABILITY_INTENT_TERMS, self::LISTING_INTENT_TERMS) as $term) {
            if (str_contains($normalized, $term)) {
                return true;
            }
        }

        return false;
    }

    private function isAvailabilityQuery(string $query): bool
    {
        $normalized = mb_strtolower($query);

        foreach (self::AVAILABILITY_INTENT_TERMS as $term) {
            if (str_contains($normalized, $term)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $keywords */
    private function hasOnlyCatalogueIntentKeywords(array $keywords): bool
    {
        $intentTerms = array_merge(
            self::CATALOGUE_INTENT_TERMS,
            self::AVAILABILITY_INTENT_TERMS,
            self::LISTING_INTENT_TERMS,
        );

        foreach ($keywords as $keyword) {
            if (!\in_array($keyword, $intentTerms, true)) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    public function extractKeywords(string $query): array
    {
        $normalized = mb_strtolower(trim($query));
        $normalized = str_replace(['’', "'", '-', '_'], ' ', $normalized);
        $normalized = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $normalized);

        $parts = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $keywords = [];

        foreach ($parts as $part) {
            if (\in_array($part, self::STOP_WORDS, true)) {
                continue;
            }

            if (mb_strlen($part) < 2 && !ctype_digit($part)) {
                continue;
            }

            $keywords[] = mb_substr($part, 0, self::MAX_KEYWORD_LENGTH);
        }

        // Expressions composées fréquentes.
        $compact = trim($normalized);
        if (str_contains($compact, 'intelligence artificielle')) {
            $keywords[] = 'intelligence artificielle';
        }
        if (str_contains($compact, 'artificial intelligence')) {
            $keywords[] = 'artificial intelligence';
            $keywords[] = 'intelligence artificielle';
        }
        if (str_contains($compact, 'science fiction')) {
            $keywords[] = 'science-fiction';
            $keywords[] = 'science fiction';
        }
        if (str_contains($compact, 'science-fiction')) {
            $keywords[] = 'science fiction';
        }

        return \array_slice(array_values(array_unique($keywords)), 0, self::MAX_KEYWORDS);
    }
}
