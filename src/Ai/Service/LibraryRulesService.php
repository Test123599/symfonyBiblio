<?php

namespace App\Ai\Service;

use App\Controller\LoanController;
use App\Entity\Book;
use App\Entity\Loan;
use App\Entity\Reservation;
use App\Service\ReservationService;

/**
 * Faits métier fournis au LLM, extraits des règles réellement présentes dans l'application.
 *
 * Cette liste n'est pas un règlement externe : toute règle absente doit être
 * explicitement signalée comme non spécifiée.
 */
final class LibraryRulesService
{
    /** @return list<string> */
    public function rules(): array
    {
        return [
            'Disponibilité : un livre est '.Book::STATUS_AVAILABLE.' si la quantité est strictement supérieure à 0, sinon '.Book::STATUS_UNAVAILABLE.'. Le statut est dérivé du stock.',
            'Catalogue : un étudiant connecté avec ROLE_STUDENT peut rechercher par titre, auteur, catégorie ou éditeur. Une fiche livre montre les informations réellement présentes.',
            'Réservation : seuls les comptes ROLE_STUDENT peuvent réserver. La réservation est refusée si le livre n’a aucun exemplaire disponible, si l’étudiant emprunte déjà ce livre, ou s’il a déjà une réservation active pour ce livre.',
            'Réservation : une réservation confirmée est créée avec statut '.Reservation::STATUS_CONFIRMED.', sans modifier le stock. Sa durée est '.ReservationService::RESERVATION_TTL_HOURS.' heures : dateExpiration = dateReservation + '.ReservationService::RESERVATION_TTL_HOURS.' heures.',
            'Statuts réservation : '.Reservation::STATUS_PENDING.', '.Reservation::STATUS_CONFIRMED.', '.Reservation::STATUS_FULFILLED.', '.Reservation::STATUS_CANCELLED.', '.Reservation::STATUS_EXPIRED.'. Seul '.Reservation::STATUS_CONFIRMED.' peut servir à créer un emprunt.',
            'Expiration réservation : une réservation confirmée passe à '.Reservation::STATUS_EXPIRED.' lorsque dateExpiration est atteinte ou dépassée. Une réservation '.Reservation::STATUS_FULFILLED.' ne change pas ; une réservation '.Reservation::STATUS_CANCELLED.' ne change pas ; une réservation déjà '.Reservation::STATUS_EXPIRED.' reste inchangée. L’expiration ne modifie pas le stock. Une réservation expirée ne peut pas créer d’emprunt.',
            'Annulation réservation : seul le propriétaire peut annuler sa propre réservation. Seule une réservation '.Reservation::STATUS_CONFIRMED.' non expirée peut être annulée. L’annulation passe le statut à '.Reservation::STATUS_CANCELLED.', sans changer le stock. Les réservations '.Reservation::STATUS_FULFILLED.', '.Reservation::STATUS_CANCELLED.' ou '.Reservation::STATUS_EXPIRED.' ne sont pas annulables.',
            'Emprunt : seul un bibliothécaire ROLE_LIBRARIAN enregistre un emprunt ou un retour. Un étudiant doit avoir une réservation confirmée, valide, non encore utilisée pour le livre. Une réservation annulée, expirée, honorée ou en attente ne permet pas un emprunt.',
            'Emprunt : un exemplaire disponible est obligatoire. Un étudiant ne peut pas avoir deux emprunts actifs sur le même livre. Les dates d’emprunt et de retour prévue sont obligatoires ; la date de retour prévue ne peut pas précéder la date d’emprunt.',
            'Emprunt : à la création, le statut est '.Loan::STATUS_ACTIVE.', le stock est décrémenté d’exactement un, sans passer sous zéro, dans une transaction verrouillée, et la réservation devient '.Reservation::STATUS_FULFILLED.'.',
            'Durée emprunt : aucune durée maximale unique n’est imposée par LoanService. La date de retour prévue est fixée par le bibliothécaire et peut être modifiée. L’interface de création propose par défaut '.LoanController::DEFAULT_LOAN_DAYS.' jours, mais ce n’est pas une limite stricte prouvée par le service.',
            'Statuts emprunt : '.Loan::STATUS_ACTIVE.' si non rendu et non en retard, '.Loan::STATUS_OVERDUE.' si non rendu et date de retour prévue dépassée, '.Loan::STATUS_RETURNED.' après retour. Un retard est signalé ; aucune amende ni autre sanction automatique n’est définie dans l’application.',
            'Retour : seul un bibliothécaire enregistre le retour. Un emprunt non rendu passe à '.Loan::STATUS_RETURNED.', la date de retour effective est enregistrée, le stock augmente d’exactement un dans une transaction verrouillée, la disponibilité est recalculée, le double retour est refusé. Le détail reste dans l’historique.',
            'Règles non spécifiées : aucune règle externe, aucune amende, aucun nombre maximal d’emprunts simultanés, aucune prolongation, aucune politique physique de retour ou de restitution supplémentaire n’est définie dans l’application.',
        ];
    }

    public function asPromptText(): string
    {
        return implode("\n", array_map(
            static fn (string $rule, int $index): string => sprintf('%d. %s', $index + 1, $rule),
            $this->rules(),
            array_keys($this->rules()),
        ));
    }
}
