<?php

namespace App\Controller;

use App\Dto\CatalogueFilter;
use App\Entity\Book;
use App\Entity\User;
use App\Repository\BookRepository;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_STUDENT')]
final class CatalogueController extends AbstractController
{
    #[Route('/catalogue', name: 'app_catalogue', methods: ['GET'])]
    public function index(
        BookRepository $bookRepository,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] ?CatalogueFilter $filter = null,
    ): Response {
        $filter ??= new CatalogueFilter();

        return $this->render('catalogue/index.html.twig', [
            'books' => $bookRepository->searchCatalogue(
                $filter->titre,
                $filter->auteur,
                $filter->categorie,
                $filter->editeur,
            ),
            'filter' => $filter,
            'hasFilters' => !$filter->isEmpty(),
        ]);
    }

    #[Route('/catalogue/book/{id}', name: 'app_catalogue_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(
        Book $book,
        ReservationRepository $reservationRepository,
        LoanRepository $loanRepository,
    ): Response {
        $student = $this->getUser();

        if (!$student instanceof User) {
            throw $this->createAccessDeniedException('Seuls les étudiants peuvent accéder au catalogue.');
        }

        $activeReservation = $reservationRepository->findActiveForUserAndBook($student, $book);
        $activeLoan = $loanRepository->findActiveByUserAndBook($student, $book);

        $unavailabilityReason = null;

        if (!$book->isAvailable()) {
            $unavailabilityReason = 'Ce livre n’est pas disponible : tous les exemplaires sont actuellement empruntés.';
        } elseif ($activeReservation !== null) {
            $unavailabilityReason = 'Vous avez déjà une réservation active pour ce livre.';
        } elseif ($activeLoan !== null) {
            $unavailabilityReason = 'Vous empruntez déjà ce livre.';
        }

        return $this->render('catalogue/show.html.twig', [
            'book' => $book,
            'canReserve' => $unavailabilityReason === null,
            'unavailabilityReason' => $unavailabilityReason,
            'activeReservation' => $activeReservation,
        ]);
    }
}
