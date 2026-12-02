<?php

namespace App\Service;

use App\Entity\Book;
use App\Entity\Reservation;
use App\Entity\User;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class ReservationService
{
    public const RESERVATION_TTL_HOURS = 24;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReservationRepository $reservationRepository,
        private readonly LoanRepository $loanRepository,
    ) {
    }

    /**
     * Crée une réservation pour l'étudiant authentifié.
     *
     * Toutes les données sensibles (utilisateur, statut, dates) sont définies ici,
     * côté serveur, et jamais à partir des données envoyées par le client.
     */
    public function reserveForStudent(User $student, Book $book, ?\DateTimeInterface $now = null): Reservation
    {
        return $this->entityManager->wrapInTransaction(function () use ($student, $book, $now): Reservation {
            $managedUser = $student->getId() === null
                ? null
                : $this->entityManager->find(User::class, $student->getId());

            if (!$managedUser instanceof User || !\in_array('ROLE_STUDENT', $managedUser->getRoles(), true)) {
                throw new \DomainException('Seuls les comptes étudiants peuvent effectuer une réservation.');
            }

            $managedBook = $this->entityManager->find(Book::class, $book->getId(), LockMode::PESSIMISTIC_WRITE);

            if (!$managedBook instanceof Book) {
                throw new \DomainException('Le livre sélectionné est introuvable.');
            }

            if (!$managedBook->isAvailable()) {
                throw new \DomainException('Ce livre n’est pas disponible : tous les exemplaires sont actuellement empruntés.');
            }

            $now = $now === null ? new \DateTimeImmutable() : \DateTimeImmutable::createFromInterface($now);

            if ($this->reservationRepository->findActiveForUserAndBook($managedUser, $managedBook, $now) !== null) {
                throw new \DomainException('Vous avez déjà une réservation active pour ce livre.');
            }

            if ($this->loanRepository->findActiveByUserAndBook($managedUser, $managedBook) !== null) {
                throw new \DomainException('Vous empruntez déjà ce livre.');
            }

            $reservation = (new Reservation())
                ->setUser($managedUser)
                ->setBook($managedBook)
                ->setDateReservation($now)
                ->setDateExpiration($now->modify(sprintf('+%d hours', self::RESERVATION_TTL_HOURS)))
                ->setStatut(Reservation::STATUS_CONFIRMED);

            $this->entityManager->persist($reservation);
            $this->entityManager->flush();

            return $reservation;
        });
    }

    /**
     * Annule une réservation active appartenant à l'étudiant authentifié.
     *
     * L'utilisateur, le statut et les dates ne proviennent jamais du client :
     * seul l'identifiant de la réservation est transmis par la route.
     */
    public function cancelForStudent(User $student, Reservation $reservation, ?\DateTimeInterface $now = null): void
    {
        $this->entityManager->wrapInTransaction(function () use ($student, $reservation, $now): void {
            $managedReservation = $reservation->getId() === null
                ? null
                : $this->entityManager->find(Reservation::class, $reservation->getId(), LockMode::PESSIMISTIC_WRITE);

            if (!$managedReservation instanceof Reservation) {
                throw new \DomainException('Cette réservation est introuvable.');
            }

            $owner = $managedReservation->getUser();

            if ($owner === null || $student->getId() === null || $owner->getId() !== $student->getId()) {
                throw new \DomainException('Vous ne pouvez annuler que vos propres réservations.');
            }

            $statut = $managedReservation->getStatut();

            if (Reservation::STATUS_CANCELLED === $statut) {
                throw new \DomainException('Cette réservation a déjà été annulée.');
            }

            if (Reservation::STATUS_FULFILLED === $statut) {
                throw new \DomainException('Une réservation honorée ne peut pas être annulée.');
            }

            $now = $now === null ? new \DateTimeImmutable() : \DateTimeImmutable::createFromInterface($now);
            $expiration = $managedReservation->getDateExpiration() === null
                ? null
                : \DateTimeImmutable::createFromInterface($managedReservation->getDateExpiration());

            if (Reservation::STATUS_EXPIRED === $statut || $expiration === null || $expiration < $now) {
                throw new \DomainException('Une réservation expirée ne peut pas être annulée.');
            }

            if (Reservation::STATUS_CONFIRMED !== $statut) {
                throw new \DomainException('Seule une réservation confirmée et active peut être annulée.');
            }

            $managedReservation->setStatut(Reservation::STATUS_CANCELLED);
            $this->entityManager->flush();
        });
    }
}
