<?php

namespace App\Service;

use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Applique l'expiration automatique des réservations confirmées.
 *
 * Toute la logique est centralisée ici afin de pouvoir être appelée aussi bien
 * par la commande console que par les tests, avec une horloge contrôlable.
 */
final class ReservationExpirationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReservationRepository $reservationRepository,
    ) {
    }

    /**
     * Passe au statut "Expirée" toutes les réservations confirmées arrivées
     * à échéance. Les réservations honorées, annulées ou déjà expirées ne sont
     * jamais touchées, ce qui rend l'opération idempotente.
     *
     * @return int Nombre de réservations expirées par cet appel
     */
    public function expireDueReservations(?\DateTimeInterface $now = null): int
    {
        $now = $now === null
            ? new \DateTimeImmutable()
            : \DateTimeImmutable::createFromInterface($now);

        return $this->entityManager->wrapInTransaction(
            fn (): int => $this->reservationRepository->expireConfirmedDue($now)
        );
    }
}
