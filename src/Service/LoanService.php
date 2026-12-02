<?php

namespace App\Service;

use App\Entity\Book;
use App\Entity\Loan;
use App\Entity\Reservation;
use App\Entity\User;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

class LoanService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoanRepository $loanRepository,
        private readonly ReservationRepository $reservationRepository,
    ) {
    }

    public function registerLoan(
        ?User $user,
        ?Book $book,
        ?\DateTimeInterface $dateEmprunt,
        ?\DateTimeInterface $dateRetourPrevue,
    ): Loan {
        return $this->entityManager->wrapInTransaction(function () use ($user, $book, $dateEmprunt, $dateRetourPrevue): Loan {
            if ($user === null) {
                throw new \DomainException('Veuillez sélectionner l’étudiant qui emprunte le livre.');
            }

            if ($book === null) {
                throw new \DomainException('Veuillez sélectionner le livre à emprunter.');
            }

            if ($dateEmprunt === null || $dateRetourPrevue === null) {
                throw new \DomainException('Les dates de l’emprunt sont obligatoires.');
            }

            if ($dateRetourPrevue < $dateEmprunt) {
                throw new \DomainException('La date de retour prévue ne peut pas précéder la date de l’emprunt.');
            }

            $managedBook = $this->entityManager->find(Book::class, $book->getId(), LockMode::PESSIMISTIC_WRITE);

            if ($managedBook === null) {
                throw new \DomainException('Le livre sélectionné est introuvable.');
            }

            $managedUser = $this->entityManager->find(User::class, $user->getId());

            if ($managedUser === null) {
                throw new \DomainException('L’étudiant sélectionné est introuvable.');
            }

            if (!\in_array('ROLE_STUDENT', $managedUser->getRoles(), true)) {
                throw new \DomainException('Seuls les comptes étudiants peuvent emprunter un livre.');
            }

            if (!$managedBook->isAvailable()) {
                throw new \DomainException('Ce livre n’est plus disponible en stock.');
            }

            if ($this->loanRepository->findActiveByUserAndBook($managedUser, $managedBook) !== null) {
                throw new \DomainException('Cet étudiant a déjà un emprunt en cours pour ce livre.');
            }

            $now = new \DateTimeImmutable();
            $reservation = $this->reservationRepository->findValidConfirmedForUserAndBook($managedUser, $managedBook, $now);

            if ($reservation === null) {
                if ($this->reservationRepository->findExpiredConfirmedForUserAndBook($managedUser, $managedBook, $now) !== null) {
                    throw new \DomainException('La réservation de ce livre a expiré.');
                }

                if ($this->reservationRepository->findFulfilledForUserAndBook($managedUser, $managedBook) !== null) {
                    throw new \DomainException('La réservation de ce livre a déjà été utilisée pour un emprunt.');
                }

                throw new \DomainException('Aucune réservation confirmée n’existe pour cet étudiant et ce livre.');
            }

            $loan = (new Loan())
                ->setUser($managedUser)
                ->setBook($managedBook)
                ->setDateEmprunt($dateEmprunt)
                ->setDateRetourPrevue($dateRetourPrevue);

            $managedBook->setQuantité(max(0, ($managedBook->getQuantité() ?? 0) - 1));
            $reservation->setStatut(Reservation::STATUS_FULFILLED);

            $this->entityManager->persist($loan);
            $this->entityManager->flush();

            return $loan;
        });
    }

    public function returnLoan(Loan $loan, ?\DateTimeInterface $dateRetour = null): void
    {
        $this->entityManager->wrapInTransaction(function () use ($loan, $dateRetour): void {
            $managedLoan = $this->entityManager->find(Loan::class, $loan->getId(), LockMode::PESSIMISTIC_WRITE);

            if ($managedLoan === null) {
                throw new \DomainException('Cet emprunt est introuvable.');
            }

            if ($managedLoan->isReturned()) {
                throw new \DomainException('Ce retour a déjà été enregistré.');
            }

            $managedLoan->setDateRetourEffective($dateRetour ?? new \DateTimeImmutable('today'));

            $book = $managedLoan->getBook();

            if ($book !== null) {
                $lockedBook = $this->entityManager->find(Book::class, $book->getId(), LockMode::PESSIMISTIC_WRITE);

                if ($lockedBook !== null) {
                    $lockedBook->setQuantité(($lockedBook->getQuantité() ?? 0) + 1);
                }
            }

            $this->entityManager->flush();
        });
    }

    public function deleteLoan(Loan $loan): void
    {
        $this->entityManager->wrapInTransaction(function () use ($loan): void {
            $managedLoan = $this->entityManager->find(Loan::class, $loan->getId(), LockMode::PESSIMISTIC_WRITE);

            if ($managedLoan === null) {
                return;
            }

            if (!$managedLoan->isReturned() && $managedLoan->getBook() !== null) {
                $book = $managedLoan->getBook();
                $book->setQuantité(max(0, ($book->getQuantité() ?? 0) + 1));
            }

            $this->entityManager->remove($managedLoan);
            $this->entityManager->flush();
        });
    }
}
