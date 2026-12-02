<?php

namespace App\Controller;

use App\Entity\Book;
use App\Entity\Reservation;
use App\Entity\User;
use App\Repository\ReservationRepository;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/student/reservations')]
#[IsGranted('ROLE_STUDENT')]
final class StudentReservationController extends AbstractController
{
    #[Route(name: 'app_student_reservations', methods: ['GET'])]
    public function index(ReservationRepository $reservationRepository): Response
    {
        $student = $this->getUser();

        if (!$student instanceof User) {
            throw $this->createAccessDeniedException('Seuls les étudiants peuvent accéder à cet espace.');
        }

        return $this->render('student/reservations.html.twig', [
            'reservations' => $reservationRepository->findByUserWithRelations($student),
        ]);
    }

    #[Route('/book/{id}', name: 'app_student_reservation_create', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function create(Book $book, Request $request, ReservationService $reservationService): Response
    {
        $student = $this->getUser();

        if (!$student instanceof User) {
            throw $this->createAccessDeniedException('Seuls les étudiants peuvent effectuer une réservation.');
        }

        if (!$this->isCsrfTokenValid('reserve'.$book->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $reservation = $reservationService->reserveForStudent($student, $book);

            $this->addFlash('success', sprintf(
                'Votre réservation pour « %s » a été enregistrée. Elle expire le %s à %s.',
                $book->getTitre() ?? 'ce livre',
                $reservation->getDateExpiration()?->format('d/m/Y') ?? '',
                $reservation->getDateExpiration()?->format('H:i') ?? '',
            ));
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_catalogue_show', ['id' => $book->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/cancel', name: 'app_student_reservation_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(Reservation $reservation, Request $request, ReservationService $reservationService): Response
    {
        $student = $this->getUser();

        if (!$student instanceof User) {
            throw $this->createAccessDeniedException('Seuls les étudiants peuvent annuler une réservation.');
        }

        if (!$this->isCsrfTokenValid('cancel_reservation'.$reservation->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $reservationService->cancelForStudent($student, $reservation);
            $this->addFlash('success', 'Votre réservation a été annulée.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_student_reservations', [], Response::HTTP_SEE_OTHER);
    }
}
