<?php

namespace App\Tests\Command;

use App\Entity\Book;
use App\Entity\Loan;
use App\Entity\Reservation;
use App\Entity\User;
use App\Service\LoanService;
use App\Service\ReservationExpirationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class ReservationsExpireCommandTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private ReservationExpirationService $expirationService;

    protected function setUp(): void
    {
        self::bootKernel();

        $container = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->expirationService = $container->get(ReservationExpirationService::class);
    }

    public function testReservationExpiresExactlyAtExpirationTimestamp(): void
    {
        $now = new \DateTimeImmutable('2026-05-01 10:00:00');
        $reservation = $this->createReservation(Reservation::STATUS_CONFIRMED, $now);

        $this->expirationService->expireDueReservations($now);

        $this->assertReservationStatus($reservation, Reservation::STATUS_EXPIRED);
    }

    public function testReservationDoesNotExpireBeforeExpirationTimestamp(): void
    {
        $now = new \DateTimeImmutable('2026-05-01 10:00:00');
        $reservation = $this->createReservation(
            Reservation::STATUS_CONFIRMED,
            $now->modify('+1 second'),
        );

        $this->expirationService->expireDueReservations($now);

        $this->assertReservationStatus($reservation, Reservation::STATUS_CONFIRMED);
    }

    public function testReservationExpiresAfterTwentyFourHours(): void
    {
        $createdAt = new \DateTimeImmutable('2026-05-01 10:00:00');
        $expiration = $createdAt->modify('+24 hours');
        $reservation = $this->createReservation(Reservation::STATUS_CONFIRMED, $expiration);

        $this->expirationService->expireDueReservations($createdAt->modify('+23 hours 59 minutes 59 seconds'));
        $this->assertReservationStatus($reservation, Reservation::STATUS_CONFIRMED);

        $this->expirationService->expireDueReservations($expiration);
        $this->assertReservationStatus($reservation, Reservation::STATUS_EXPIRED);
    }

    public function testHonoredReservationNeverExpires(): void
    {
        $now = new \DateTimeImmutable('2026-05-01 10:00:00');
        $reservation = $this->createReservation(
            Reservation::STATUS_FULFILLED,
            $now->modify('-3 hours'),
        );

        $this->expirationService->expireDueReservations($now);

        $this->assertReservationStatus($reservation, Reservation::STATUS_FULFILLED);
    }

    public function testCancelledReservationNeverExpires(): void
    {
        $now = new \DateTimeImmutable('2026-05-01 10:00:00');
        $reservation = $this->createReservation(
            Reservation::STATUS_CANCELLED,
            $now->modify('-3 hours'),
        );

        $this->expirationService->expireDueReservations($now);

        $this->assertReservationStatus($reservation, Reservation::STATUS_CANCELLED);
    }

    public function testAlreadyExpiredReservationRemainsExpired(): void
    {
        $now = new \DateTimeImmutable('2026-05-01 10:00:00');
        $reservation = $this->createReservation(
            Reservation::STATUS_EXPIRED,
            $now->modify('-3 hours'),
        );

        $this->expirationService->expireDueReservations($now);

        $this->assertReservationStatus($reservation, Reservation::STATUS_EXPIRED);
    }

    public function testCommandExpiresMultipleReservations(): void
    {
        $now = new \DateTimeImmutable();
        $first = $this->createReservation(Reservation::STATUS_CONFIRMED, $now->modify('-1 hour'));
        $second = $this->createReservation(Reservation::STATUS_CONFIRMED, $now->modify('-2 hours'));
        $third = $this->createReservation(Reservation::STATUS_CONFIRMED, $now->modify('-3 hours'));

        $tester = $this->createCommandTester();
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertMatchesRegularExpression(
            '/\d+ réservation\(s\) confirmée\(s\) expirée\(s\)\./',
            $tester->getDisplay(),
        );
        self::assertSame(
            1,
            preg_match('/(\d+) réservation\(s\) confirmée\(s\) expirée\(s\)\./', $tester->getDisplay(), $matches),
        );
        self::assertGreaterThanOrEqual(3, (int) $matches[1]);

        $this->assertReservationStatus($first, Reservation::STATUS_EXPIRED);
        $this->assertReservationStatus($second, Reservation::STATUS_EXPIRED);
        $this->assertReservationStatus($third, Reservation::STATUS_EXPIRED);
    }

    public function testCommandRunTwiceIsIdempotent(): void
    {
        $now = new \DateTimeImmutable();
        $reservation = $this->createReservation(Reservation::STATUS_CONFIRMED, $now->modify('-1 hour'));

        $tester = $this->createCommandTester();
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        $this->assertReservationStatus($reservation, Reservation::STATUS_EXPIRED);

        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('0 réservation(s) confirmée(s) expirée(s).', $tester->getDisplay());

        $this->assertReservationStatus($reservation, Reservation::STATUS_EXPIRED);
    }

    public function testExpirationDoesNotChangeBookStock(): void
    {
        $now = new \DateTimeImmutable('2026-05-01 10:00:00');
        $book = $this->createBook(4);
        $reservation = $this->createReservation(
            Reservation::STATUS_CONFIRMED,
            $now->modify('-1 hour'),
            $book,
        );

        $this->expirationService->expireDueReservations($now);

        $this->assertReservationStatus($reservation, Reservation::STATUS_EXPIRED);

        $this->entityManager->clear();
        $freshBook = $this->entityManager->find(Book::class, $book->getId());
        self::assertNotNull($freshBook);
        self::assertSame(4, $freshBook->getQuantité());
        self::assertSame(Book::STATUS_AVAILABLE, $freshBook->getStatut());
    }

    public function testExpiredReservationCannotBeUsedForLoan(): void
    {
        $now = new \DateTimeImmutable('2026-05-01 10:00:00');
        $book = $this->createBook(2);
        $reservation = $this->createReservation(
            Reservation::STATUS_CONFIRMED,
            $now->modify('-1 hour'),
            $book,
        );

        $this->expirationService->expireDueReservations($now);
        $this->assertReservationStatus($reservation, Reservation::STATUS_EXPIRED);

        /** @var LoanService $loanService */
        $loanService = static::getContainer()->get(LoanService::class);

        try {
            $loanService->registerLoan(
                $this->entityManager->find(User::class, $reservation->getUser()?->getId()),
                $this->entityManager->find(Book::class, $book->getId()),
                $now->modify('-1 day'),
                $now->modify('+14 days'),
            );
            self::fail('Un emprunt ne doit pas pouvoir être créé à partir d’une réservation expirée.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('a expiré', $exception->getMessage());
        }

        self::assertSame(0, $this->countLoansFor($reservation));
        self::assertSame(2, $this->entityManager->find(Book::class, $book->getId())?->getQuantité());
    }

    public function testCancelledReservationCannotBeUsedForLoan(): void
    {
        $now = new \DateTimeImmutable('2026-05-01 10:00:00');
        $book = $this->createBook(2);
        $reservation = $this->createReservation(
            Reservation::STATUS_CANCELLED,
            $now->modify('+2 hours'),
            $book,
        );

        /** @var LoanService $loanService */
        $loanService = static::getContainer()->get(LoanService::class);

        try {
            $loanService->registerLoan(
                $this->entityManager->find(User::class, $reservation->getUser()?->getId()),
                $this->entityManager->find(Book::class, $book->getId()),
                $now->modify('-1 day'),
                $now->modify('+14 days'),
            );
            self::fail('Un emprunt ne doit pas pouvoir être créé à partir d’une réservation annulée.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('Aucune réservation confirmée', $exception->getMessage());
        }

        self::assertSame(0, $this->countLoansFor($reservation));
        self::assertSame(2, $this->entityManager->find(Book::class, $book->getId())?->getQuantité());
    }

    private function createCommandTester(): CommandTester
    {
        $application = new Application(self::bootKernel());

        return new CommandTester($application->find('app:reservations:expire'));
    }

    private function countLoansFor(Reservation $reservation): int
    {
        return $this->entityManager->getRepository(Loan::class)->count([
            'user' => $this->entityManager->find(User::class, $reservation->getUser()?->getId()),
            'book' => $this->entityManager->find(Book::class, $reservation->getBook()?->getId()),
        ]);
    }

    private function assertReservationStatus(Reservation $reservation, string $expectedStatus): void
    {
        $this->entityManager->clear();
        $freshReservation = $this->entityManager->find(Reservation::class, $reservation->getId());

        self::assertNotNull($freshReservation);
        self::assertSame($expectedStatus, $freshReservation->getStatut());
    }

    private function createReservation(
        string $statut,
        \DateTimeInterface $expiration,
        ?Book $book = null,
    ): Reservation {
        $user = $this->createUser();
        $book ??= $this->createBook(2);

        $reservation = (new Reservation())
            ->setUser($user)
            ->setBook($book)
            ->setDateReservation(\DateTimeImmutable::createFromInterface($expiration)->modify('-24 hours'))
            ->setDateExpiration($expiration)
            ->setStatut($statut);

        $this->entityManager->persist($reservation);
        $this->entityManager->flush();

        return $reservation;
    }

    private function createUser(): User
    {
        $user = (new User())
            ->setEmail('expire_'.bin2hex(random_bytes(5)).'@example.test')
            ->setRoles(['ROLE_STUDENT'])
            ->setPassword('hashed-password');

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function createBook(int $quantité): Book
    {
        $book = (new Book())
            ->setTitre('Livre expiration '.bin2hex(random_bytes(4)))
            ->setIsbn('978'.random_int(1000000000, 9999999999))
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setQuantité($quantité);

        $this->entityManager->persist($book);
        $this->entityManager->flush();

        return $book;
    }
}
