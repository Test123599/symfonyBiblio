<?php

namespace App\Controller;

use App\Entity\Loan;
use App\Form\LoanType;
use App\Repository\LoanRepository;
use App\Service\LoanService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/loan')]
#[IsGranted('ROLE_LIBRARIAN')]
final class LoanController extends AbstractController
{
    public const DEFAULT_LOAN_DAYS = 14;

    #[Route(name: 'app_loan_index', methods: ['GET'])]
    public function index(LoanRepository $loanRepository): Response
    {
        return $this->render('loan/index.html.twig', [
            'loans' => $loanRepository->findAllWithRelations(),
        ]);
    }

    #[Route('/unreturned', name: 'app_loan_unreturned', methods: ['GET'])]
    public function unreturned(LoanRepository $loanRepository): Response
    {
        return $this->render('loan/unreturned.html.twig', [
            'overdueLoans' => $loanRepository->findOverdue(),
            'activeLoans' => $loanRepository->findActiveNotOverdue(),
        ]);
    }

    #[Route('/new', name: 'app_loan_new', methods: ['GET', 'POST'])]
    public function new(Request $request, LoanService $loanService): Response
    {
        $loan = new Loan();
        $loan->setDateEmprunt(new \DateTimeImmutable('today'));
        $loan->setDateRetourPrevue((new \DateTimeImmutable('today'))->modify(sprintf('+%d days', self::DEFAULT_LOAN_DAYS)));

        $form = $this->createForm(LoanType::class, $loan);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $loanService->registerLoan(
                    $loan->getUser(),
                    $loan->getBook(),
                    $loan->getDateEmprunt(),
                    $loan->getDateRetourPrevue(),
                );

                $this->addFlash('success', 'L’emprunt a été enregistré avec succès.');

                return $this->redirectToRoute('app_loan_index', [], Response::HTTP_SEE_OTHER);
            } catch (\DomainException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('loan/new.html.twig', [
            'loan' => $loan,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_loan_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(Loan $loan): Response
    {
        return $this->render('loan/show.html.twig', [
            'loan' => $loan,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_loan_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(Request $request, Loan $loan, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(LoanType::class, $loan, ['include_relations' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($loan->getDateRetourPrevue() !== null
                && $loan->getDateEmprunt() !== null
                && $loan->getDateRetourPrevue() < $loan->getDateEmprunt()
            ) {
                $form->addError(new FormError('La date de retour prévue ne peut pas précéder la date de l’emprunt.'));
            } else {
                $entityManager->flush();
                $this->addFlash('success', 'L’emprunt a été mis à jour.');

                return $this->redirectToRoute('app_loan_index', [], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('loan/edit.html.twig', [
            'loan' => $loan,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/return', name: 'app_loan_return', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function registerReturn(Request $request, Loan $loan, LoanService $loanService): Response
    {
        if (!$this->isCsrfTokenValid('return'.$loan->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $loanService->returnLoan($loan);
            $this->addFlash('success', 'Le retour du livre a été enregistré.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_loan_show', ['id' => $loan->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}', name: 'app_loan_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, Loan $loan, LoanService $loanService): Response
    {
        if ($this->isCsrfTokenValid('delete'.$loan->getId(), $request->getPayload()->getString('_token'))) {
            $loanService->deleteLoan($loan);
            $this->addFlash('success', 'L’emprunt a été supprimé.');
        }

        return $this->redirectToRoute('app_loan_index', [], Response::HTTP_SEE_OTHER);
    }
}
