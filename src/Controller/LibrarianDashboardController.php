<?php

namespace App\Controller;

use App\Entity\Reservation;
use App\Repository\AuthorRepository;
use App\Repository\BookRepository;
use App\Repository\CategoryRepository;
use App\Repository\LoanRepository;
use App\Repository\PublisherRepository;
use App\Repository\ReservationRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_LIBRARIAN')]
final class LibrarianDashboardController extends AbstractController
{
    #[Route('/admin', name: 'app_librarian_dashboard', methods: ['GET'])]
    public function index(
        BookRepository $bookRepository,
        AuthorRepository $authorRepository,
        CategoryRepository $categoryRepository,
        PublisherRepository $publisherRepository,
        LoanRepository $loanRepository,
        ReservationRepository $reservationRepository,
        UserRepository $userRepository,
    ): Response {
        return $this->render('librarian/dashboard.html.twig', [
            'stats' => [
                'books' => $bookRepository->count([]),
                'authors' => $authorRepository->count([]),
                'categories' => $categoryRepository->count([]),
                'publishers' => $publisherRepository->count([]),
                'students' => \count($userRepository->findStudents()),
                'activeLoans' => $loanRepository->countUnreturned(),
                'overdueLoans' => $loanRepository->countOverdue(),
                'confirmedReservations' => $reservationRepository->count([
                    'statut' => Reservation::STATUS_CONFIRMED,
                ]),
            ],
        ]);
    }
}
