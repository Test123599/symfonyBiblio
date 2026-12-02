<?php

namespace App\Controller;

use App\Entity\Loan;
use App\Entity\User;
use App\Repository\LoanRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/student/loans')]
#[IsGranted('ROLE_STUDENT')]
final class StudentLoanController extends AbstractController
{
    #[Route(name: 'app_student_loans', methods: ['GET'])]
    public function index(LoanRepository $loanRepository): Response
    {
        $student = $this->getUser();

        if (!$student instanceof User) {
            throw $this->createAccessDeniedException('Seuls les étudiants peuvent accéder à cet espace.');
        }

        /** @var Loan[] $overdueLoans */
        $overdueLoans = [];
        /** @var Loan[] $activeLoans */
        $activeLoans = [];
        /** @var Loan[] $returnedLoans */
        $returnedLoans = [];

        foreach ($loanRepository->findByUserWithRelations($student) as $loan) {
            if ($loan->isReturned()) {
                $returnedLoans[] = $loan;
            } elseif ($loan->isOverdue()) {
                $overdueLoans[] = $loan;
            } else {
                $activeLoans[] = $loan;
            }
        }

        return $this->render('student/loans.html.twig', [
            'overdueLoans' => $overdueLoans,
            'activeLoans' => $activeLoans,
            'returnedLoans' => $returnedLoans,
        ]);
    }
}
