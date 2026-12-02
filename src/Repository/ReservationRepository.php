<?php

namespace App\Repository;

use App\Entity\Book;
use App\Entity\Reservation;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    /**
     * @return Reservation[]
     */
    public function findAllWithRelations(): array
    {
        return $this->createQueryBuilder('r')
            ->leftJoin('r.user', 'u')->addSelect('u')
            ->leftJoin('r.book', 'b')->addSelect('b')
            ->orderBy('r.dateReservation', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findValidConfirmedForUserAndBook(
        User $user,
        Book $book,
        ?\DateTimeInterface $now = null
    ): ?Reservation {
        return $this->createQueryBuilder('r')
            ->andWhere('r.user = :user')
            ->andWhere('r.book = :book')
            ->andWhere('r.statut = :status')
            ->andWhere('r.dateExpiration > :now')
            ->setParameter('user', $user)
            ->setParameter('book', $book)
            ->setParameter('status', Reservation::STATUS_CONFIRMED)
            ->setParameter('now', $now ?? new \DateTimeImmutable())
            ->orderBy('r.dateExpiration', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findExpiredConfirmedForUserAndBook(
        User $user,
        Book $book,
        ?\DateTimeInterface $now = null
    ): ?Reservation {
        return $this->createQueryBuilder('r')
            ->andWhere('r.user = :user')
            ->andWhere('r.book = :book')
            ->andWhere('(r.statut = :expired OR (r.statut = :confirmed AND r.dateExpiration <= :now))')
            ->setParameter('user', $user)
            ->setParameter('book', $book)
            ->setParameter('expired', Reservation::STATUS_EXPIRED)
            ->setParameter('confirmed', Reservation::STATUS_CONFIRMED)
            ->setParameter('now', $now ?? new \DateTimeImmutable())
            ->orderBy('r.dateExpiration', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findFulfilledForUserAndBook(User $user, Book $book): ?Reservation
    {
        return $this->findOneBy([
            'user' => $user,
            'book' => $book,
            'statut' => Reservation::STATUS_FULFILLED,
        ]);
    }

    /**
     * @return Reservation[]
     */
    public function findByUserWithRelations(User $user): array
    {
        return $this->createQueryBuilder('r')
            ->leftJoin('r.book', 'b')->addSelect('b')
            ->andWhere('r.user = :user')
            ->setParameter('user', $user)
            ->orderBy('r.dateReservation', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Retourne une réservation encore active (en attente ou confirmée) pour un étudiant et un livre.
     */
    public function findActiveForUserAndBook(
        User $user,
        Book $book,
        ?\DateTimeInterface $now = null
    ): ?Reservation {
        return $this->createQueryBuilder('r')
            ->andWhere('r.user = :user')
            ->andWhere('r.book = :book')
            ->andWhere('r.statut IN (:statuses)')
            ->andWhere('r.dateExpiration > :now')
            ->setParameter('user', $user)
            ->setParameter('book', $book)
            ->setParameter('statuses', [Reservation::STATUS_PENDING, Reservation::STATUS_CONFIRMED])
            ->setParameter('now', $now ?? new \DateTimeImmutable())
            ->orderBy('r.dateExpiration', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function countActiveForUser(User $user, ?\DateTimeInterface $now = null): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.user = :user')
            ->andWhere('r.statut = :status')
            ->andWhere('r.dateExpiration > :now')
            ->setParameter('user', $user)
            ->setParameter('status', Reservation::STATUS_CONFIRMED)
            ->setParameter('now', $now ?? new \DateTimeImmutable())
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countPendingForUser(User $user, ?\DateTimeInterface $now = null): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.user = :user')
            ->andWhere('r.statut = :status')
            ->andWhere('r.dateExpiration > :now')
            ->setParameter('user', $user)
            ->setParameter('status', Reservation::STATUS_PENDING)
            ->setParameter('now', $now ?? new \DateTimeImmutable())
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Marque comme expirées toutes les réservations confirmées dont la date
     * d'expiration est atteinte ou dépassée.
     *
     * La mise à jour est faite en une seule requête DQL pour ne pas charger
     * inutilement les entités en mémoire. Elle est idempotente : seules les
     * réservations encore "Confirmée" sont concernées.
     *
     * @return int Nombre de réservations effectivement expirées
     */
    public function expireConfirmedDue(\DateTimeInterface $now): int
    {
        return (int) $this->createQueryBuilder('r')
            ->update()
            ->set('r.statut', ':expiredStatus')
            ->where('r.statut = :confirmedStatus')
            ->andWhere('r.dateExpiration <= :now')
            ->setParameter('expiredStatus', Reservation::STATUS_EXPIRED)
            ->setParameter('confirmedStatus', Reservation::STATUS_CONFIRMED)
            ->setParameter('now', $now)
            ->getQuery()
            ->execute();
    }
}
