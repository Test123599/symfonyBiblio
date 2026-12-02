<?php

namespace App\Repository;

use App\Entity\Book;
use App\Entity\Loan;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Loan>
 */
class LoanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Loan::class);
    }

    /**
     * @return Loan[]
     */
    public function findAllWithRelations(): array
    {
        return $this->createQueryBuilder('l')
            ->leftJoin('l.user', 'u')->addSelect('u')
            ->leftJoin('l.book', 'b')->addSelect('b')
            ->orderBy('l.dateEmprunt', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Loan[]
     */
    public function findUnreturned(): array
    {
        return $this->createQueryBuilder('l')
            ->leftJoin('l.user', 'u')->addSelect('u')
            ->leftJoin('l.book', 'b')->addSelect('b')
            ->andWhere('l.dateRetourEffective IS NULL')
            ->orderBy('l.dateRetourPrevue', 'ASC')
            ->addOrderBy('l.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Loan[]
     */
    public function findOverdue(?\DateTimeInterface $today = null): array
    {
        return $this->createQueryBuilder('l')
            ->leftJoin('l.user', 'u')->addSelect('u')
            ->leftJoin('l.book', 'b')->addSelect('b')
            ->andWhere('l.dateRetourEffective IS NULL')
            ->andWhere('l.dateRetourPrevue < :today')
            ->setParameter('today', $today ?? new \DateTimeImmutable('today'))
            ->orderBy('l.dateRetourPrevue', 'ASC')
            ->addOrderBy('l.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Loan[]
     */
    public function findActiveNotOverdue(?\DateTimeInterface $today = null): array
    {
        return $this->createQueryBuilder('l')
            ->leftJoin('l.user', 'u')->addSelect('u')
            ->leftJoin('l.book', 'b')->addSelect('b')
            ->andWhere('l.dateRetourEffective IS NULL')
            ->andWhere('l.dateRetourPrevue >= :today')
            ->setParameter('today', $today ?? new \DateTimeImmutable('today'))
            ->orderBy('l.dateRetourPrevue', 'ASC')
            ->addOrderBy('l.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findActiveByUserAndBook(User $user, Book $book): ?Loan
    {
        return $this->createQueryBuilder('l')
            ->andWhere('l.user = :user')
            ->andWhere('l.book = :book')
            ->andWhere('l.dateRetourEffective IS NULL')
            ->setParameter('user', $user)
            ->setParameter('book', $book)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return Loan[]
     */
    public function findByUserWithRelations(User $user): array
    {
        return $this->createQueryBuilder('l')
            ->leftJoin('l.book', 'b')->addSelect('b')
            ->andWhere('l.user = :user')
            ->setParameter('user', $user)
            ->orderBy('l.dateEmprunt', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function countActiveNotOverdueByUser(User $user, ?\DateTimeInterface $today = null): int
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->andWhere('l.user = :user')
            ->andWhere('l.dateRetourEffective IS NULL')
            ->andWhere('l.dateRetourPrevue >= :today')
            ->setParameter('user', $user)
            ->setParameter('today', $today ?? new \DateTimeImmutable('today'))
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countOverdueByUser(User $user, ?\DateTimeInterface $today = null): int
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->andWhere('l.user = :user')
            ->andWhere('l.dateRetourEffective IS NULL')
            ->andWhere('l.dateRetourPrevue < :today')
            ->setParameter('user', $user)
            ->setParameter('today', $today ?? new \DateTimeImmutable('today'))
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countUnreturned(): int
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->andWhere('l.dateRetourEffective IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countOverdue(?\DateTimeInterface $today = null): int
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->andWhere('l.dateRetourEffective IS NULL')
            ->andWhere('l.dateRetourPrevue < :today')
            ->setParameter('today', $today ?? new \DateTimeImmutable('today'))
            ->getQuery()
            ->getSingleScalarResult();
    }
}
