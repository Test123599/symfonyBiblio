<?php

namespace App\Tests\Service;

use App\Entity\Book;
use App\Entity\Reservation;
use App\Entity\User;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ReservationServiceTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private ReservationService $reservationService;

    protected function setUp(): void
    {
        self::bootKernel();

        $container = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->reservationService = $container->get(ReservationService::class);
    }

    public function testStudentCanCancelOwnActiveReservationWithoutChangingStock(): void
    {
        $student = $this->createUser('cancel_owner_'.bin2hex(random_bytes(4)).'@example.test');
        $book = $this->createBook(3);
        $reservation = $this->createReservation(
            $student,
            $book,
            Reservation::STATUS_CONFIRMED,
            (new \DateTimeImmutable())->modify('+2 hours'),
        );

        $this->reservationService->cancelForStudent($student, $reservation);

        $this->entityManager->clear();
        $freshReservation = $this->entityManager->find(Reservation::class, $reservation->getId());
        $freshBook = $this->entityManager->find(Book::class, $book->getId());

        self::assertNotNull($freshReservation);
        self::assertSame(Reservation::STATUS_CANCELLED, $freshReservation->getStatut());
        self::assertNotNull($freshBook);
        self::assertSame(3, $freshBook->getQuantité());
        self::assertSame(Book::STATUS_AVAILABLE, $freshBook->getStatut());
    }

    public function testStudentCannotCancelAnotherStudentsReservation(): void
    {
        $owner = $this->createUser('cancel_owner_'.bin2hex(random_bytes(4)).'@example.test');
        $otherStudent = $this->createUser('cancel_other_'.bin2hex(random_bytes(4)).'@example.test');
        $book = $this->createBook(2);
        $reservation = $this->createReservation(
            $owner,
            $book,
            Reservation::STATUS_CONFIRMED,
            (new \DateTimeImmutable())->modify('+2 hours'),
        );

        $this->assertCancellationFailsWith(
            'Vous ne pouvez annuler que vos propres réservations.',
            $otherStudent,
            $reservation,
        );

        $this->assertReservationStatus($reservation, Reservation::STATUS_CONFIRMED);
    }

    public function testHonoredReservationCannotBeCancelled(): void
    {
        $student = $this->createUser('cancel_honored_'.bin2hex(random_bytes(4)).'@example.test');
        $book = $this->createBook(2);
        $reservation = $this->createReservation(
            $student,
            $book,
            Reservation::STATUS_FULFILLED,
            (new \DateTimeImmutable())->modify('+2 hours'),
        );

        $this->assertCancellationFailsWith(
            'Une réservation honorée ne peut pas être annulée.',
            $student,
            $reservation,
        );

        $this->assertReservationStatus($reservation, Reservation::STATUS_FULFILLED);
    }

    public function testExpiredReservationCannotBeCancelled(): void
    {
        $student = $this->createUser('cancel_expired_'.bin2hex(random_bytes(4)).'@example.test');
        $book = $this->createBook(2);
        $reservation = $this->createReservation(
            $student,
            $book,
            Reservation::STATUS_CONFIRMED,
            (new \DateTimeImmutable())->modify('-1 hour'),
        );

        $this->assertCancellationFailsWith(
            'Une réservation expirée ne peut pas être annulée.',
            $student,
            $reservation,
        );

        $this->assertReservationStatus($reservation, Reservation::STATUS_CONFIRMED);
    }

    public function testAlreadyCancelledReservationCannotBeCancelled(): void
    {
        $student = $this->createUser('cancel_cancelled_'.bin2hex(random_bytes(4)).'@example.test');
        $book = $this->createBook(2);
        $reservation = $this->createReservation(
            $student,
            $book,
            Reservation::STATUS_CANCELLED,
            (new \DateTimeImmutable())->modify('+2 hours'),
        );

        $this->assertCancellationFailsWith(
            'Cette réservation a déjà été annulée.',
            $student,
            $reservation,
        );

        $this->assertReservationStatus($reservation, Reservation::STATUS_CANCELLED);
    }

    public function testPendingReservationCannotBeCancelled(): void
    {
        $student = $this->createUser('cancel_pending_'.bin2hex(random_bytes(4)).'@example.test');
        $book = $this->createBook(2);
        $reservation = $this->createReservation(
            $student,
            $book,
            Reservation::STATUS_PENDING,
            (new \DateTimeImmutable())->modify('+2 hours'),
        );

        $this->assertCancellationFailsWith(
            'Seule une réservation confirmée et active peut être annulée.',
            $student,
            $reservation,
        );

        $this->assertReservationStatus($reservation, Reservation::STATUS_PENDING);
    }

    private function assertCancellationFailsWith(
        string $expectedMessage,
        User $student,
        Reservation $reservation,
    ): void {
        try {
            $this->reservationService->cancelForStudent($student, $reservation);
            self::fail('Une exception aurait dû être levée pour cette annulation.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString($expectedMessage, $exception->getMessage());
        }
    }

    private function assertReservationStatus(Reservation $reservation, string $expectedStatus): void
    {
        $this->entityManager->clear();
        $freshReservation = $this->entityManager->find(Reservation::class, $reservation->getId());

        self::assertNotNull($freshReservation);
        self::assertSame($expectedStatus, $freshReservation->getStatut());
    }

    private function createUser(string $email): User
    {
        $user = (new User())
            ->setEmail($email)
            ->setRoles(['ROLE_STUDENT'])
            ->setPassword('hashed-password');

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function createBook(int $quantité): Book
    {
        $book = (new Book())
            ->setTitre('Livre annulation '.bin2hex(random_bytes(4)))
            ->setIsbn('978'.random_int(1000000000, 9999999999))
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setQuantité($quantité);

        $this->entityManager->persist($book);
        $this->entityManager->flush();

        return $book;
    }

    private function createReservation(
        User $user,
        Book $book,
        string $statut,
        \DateTimeInterface $expiration,
    ): Reservation {
        $reservation = (new Reservation())
            ->setUser($user)
            ->setBook($book)
            ->setDateReservation((new \DateTimeImmutable())->modify('-1 hour'))
            ->setDateExpiration($expiration)
            ->setStatut($statut);

        $this->entityManager->persist($reservation);
        $this->entityManager->flush();

        return $reservation;
    }
}
