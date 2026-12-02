<?php

namespace App\Repository;

use App\Entity\Book;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Book>
 */
class BookRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Book::class);
    }

    /**
     * Recherche les livres du catalogue étudiant en filtrant directement en base.
     *
     * @return Book[]
     */
    public function searchCatalogue(
        ?string $titre = null,
        ?string $auteur = null,
        ?string $categorie = null,
        ?string $editeur = null,
    ): array {
        $queryBuilder = $this->createQueryBuilder('b')
            ->leftJoin('b.author', 'a')->addSelect('a')
            ->leftJoin('b.category', 'c')->addSelect('c')
            ->leftJoin('b.publisher', 'p')->addSelect('p')
            ->orderBy('b.titre', 'ASC')
            ->addOrderBy('b.id', 'ASC');

        if (($titre = $this->normalizeFilter($titre)) !== null) {
            $queryBuilder
                ->andWhere('LOWER(b.titre) LIKE :titre')
                ->setParameter('titre', '%'.$titre.'%');
        }

        if (($auteur = $this->normalizeFilter($auteur)) !== null) {
            $authorIds = $this->findAuthorIdsByTerm($auteur);

            if ($authorIds === []) {
                return [];
            }

            $queryBuilder
                ->andWhere('a.id IN (:authorIds)')
                ->setParameter('authorIds', $authorIds);
        }

        if (($categorie = $this->normalizeFilter($categorie)) !== null) {
            $queryBuilder
                ->andWhere('LOWER(COALESCE(c.nom, \'\')) LIKE :categorie')
                ->setParameter('categorie', '%'.$categorie.'%');
        }

        if (($editeur = $this->normalizeFilter($editeur)) !== null) {
            $queryBuilder
                ->andWhere('LOWER(COALESCE(p.nom, \'\')) LIKE :editeur')
                ->setParameter('editeur', '%'.$editeur.'%');
        }

        return $queryBuilder
            ->getQuery()
            ->getResult();
    }

    /**
     * Le nom de colonne « prénom » contient un accent : DQL ne sait pas parser
     * cet identifiant. On résout donc les auteurs correspondants via une requête
     * SQL paramétrée, puis on filtre les livres avec un IN en DQL.
     *
     * @return int[]
     */
    private function findAuthorIdsByTerm(string $term): array
    {
        $sql = <<<'SQL'
            SELECT id FROM author
            WHERE LOWER(`prénom`) LIKE :terme
               OR LOWER(nom) LIKE :terme
               OR LOWER(CONCAT(`prénom`, ' ', nom)) LIKE :terme
               OR LOWER(CONCAT(nom, ' ', `prénom`)) LIKE :terme
            SQL;

        $ids = $this->getEntityManager()
            ->getConnection()
            ->fetchFirstColumn($sql, ['terme' => '%'.$term.'%']);

        return array_map(static fn ($id): int => (int) $id, $ids);
    }

    private function normalizeFilter(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        return mb_substr(mb_strtolower($value), 0, 100);
    }

    /**
     * Vue catalogue réelle pour les questions générales du type « présente les livres disponibles ».
     * Le statut persisté est dérivé de la quantité réelle par l'entité, sans inventer de disponibilité.
     *
     * @return Book[]
     */
    public function findCatalogueOverview(bool $onlyAvailable = false, int $limit = 50): array
    {
        $limit = max(1, min($limit, 50));

        $queryBuilder = $this->createQueryBuilder('b')
            ->leftJoin('b.author', 'a')->addSelect('a')
            ->leftJoin('b.category', 'c')->addSelect('c')
            ->leftJoin('b.publisher', 'p')->addSelect('p')
            ->orderBy('b.titre', 'ASC')
            ->addOrderBy('b.id', 'ASC')
            ->setMaxResults($limit);

        if ($onlyAvailable) {
            // Le statut est recalculé côté serveur depuis la quantité réelle (PrePersist/PreUpdate).
            $queryBuilder
                ->andWhere('b.statut = :available')
                ->setParameter('available', Book::STATUS_AVAILABLE);
        }

        return $queryBuilder->getQuery()->getResult();
    }

    /**
     * Recherche catalogue combinée sur un nombre borné de mots-clés.
     *
     * UNE requête DQL (titre OR auteur OR catégorie OR éditeur OR résumé via sous-ensembles),
     * au lieu de 4 requêtes par mot + 1 requête résumé + N+1 find(). Les mots-clés sont
     * des paramètres liés ; aucune entrée utilisateur n'est concaténée dans le SQL.
     *
     * @param list<string> $terms mots-clés normalisés (déjà bornés en nombre et longueur)
     *
     * @return Book[]
     */
    public function searchCatalogueKeywords(array $terms, int $limit = 50): array
    {
        $terms = array_values(array_filter(array_map(
            static fn (string $t): string => trim(mb_strtolower($t)),
            $terms,
        ), static fn (string $t): bool => $t !== ''));

        if ($terms === []) {
            return [];
        }

        $limit = max(1, min($limit, 50));
        $connection = $this->getEntityManager()->getConnection();

        // Auteurs correspondants (colonne accentuée `prénom` : requête SQL brute paramétrée), UNE requête.
        $authorOr = [];
        $authorParams = [];
        foreach ($terms as $i => $term) {
            $p = 'a'.$i;
            $authorOr[] = 'LOWER(`prénom`) LIKE :'.$p.' OR LOWER(nom) LIKE :'.$p
                .' OR LOWER(CONCAT(`prénom`, \' \', nom)) LIKE :'.$p
                .' OR LOWER(CONCAT(nom, \' \', `prénom`)) LIKE :'.$p;
            $authorParams[$p] = '%'.$term.'%';
        }
        $authorIds = array_map(
            static fn ($id): int => (int) $id,
            $connection->fetchFirstColumn('SELECT DISTINCT id FROM author WHERE '.implode(' OR ', $authorOr), $authorParams),
        );

        // Livres dont le résumé (colonne accentuée `résumé`) contient un mot-clé, UNE requête.
        $summaryOr = [];
        $summaryParams = [];
        foreach ($terms as $i => $term) {
            $p = 's'.$i;
            $summaryOr[] = 'LOWER(COALESCE(`résumé`, \'\')) LIKE :'.$p;
            $summaryParams[$p] = '%'.$term.'%';
        }
        $summaryIds = array_map(
            static fn ($id): int => (int) $id,
            $connection->fetchFirstColumn('SELECT DISTINCT id FROM `book` WHERE '.implode(' OR ', $summaryOr), $summaryParams),
        );

        // Requête DQL principale : OR combiné, paramètres liés.
        $queryBuilder = $this->createQueryBuilder('b')
            ->leftJoin('b.author', 'a')->addSelect('a')
            ->leftJoin('b.category', 'c')->addSelect('c')
            ->leftJoin('b.publisher', 'p')->addSelect('p')
            ->orderBy('b.titre', 'ASC')
            ->addOrderBy('b.id', 'ASC')
            ->setMaxResults(200);

        $or = [];
        foreach ($terms as $i => $term) {
            $p = 'k'.$i;
            $like = '%'.$term.'%';
            $or[] = 'LOWER(b.titre) LIKE :'.$p;
            $or[] = 'LOWER(COALESCE(c.nom, \'\')) LIKE :'.$p;
            $or[] = 'LOWER(COALESCE(p.nom, \'\')) LIKE :'.$p;
            $queryBuilder->setParameter($p, $like);
        }

        if ($authorIds !== []) {
            $or[] = 'a.id IN (:authorIds)';
            $queryBuilder->setParameter('authorIds', $authorIds);
        }
        if ($summaryIds !== []) {
            $or[] = 'b.id IN (:summaryIds)';
            $queryBuilder->setParameter('summaryIds', $summaryIds);
        }

        $queryBuilder->andWhere('('.implode(' OR ', $or).')');

        return $queryBuilder->getQuery()->getResult();
    }
}
