<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/student')]
#[IsGranted('ROLE_STUDENT')]
final class StudentDashboardController extends AbstractController
{
    #[Route(name: 'app_student_dashboard', methods: ['GET'])]
    #[Route('/dashboard', name: 'app_student_dashboard_alias', methods: ['GET'])]
    public function index(
        ReservationRepository $reservationRepository,
        LoanRepository $loanRepository,
    ): Response {
        $student = $this->getUser();

        if (!$student instanceof User) {
            throw $this->createAccessDeniedException('Seuls les étudiants peuvent accéder à cet espace.');
        }

        return $this->render('student/dashboard.html.twig', [
            'stats' => [
                'activeReservations' => $reservationRepository->countActiveForUser($student),
                'pendingReservations' => $reservationRepository->countPendingForUser($student),
                'activeLoans' => $loanRepository->countActiveNotOverdueByUser($student),
                'overdueLoans' => $loanRepository->countOverdueByUser($student),
            ],
        ]);
    }
}
