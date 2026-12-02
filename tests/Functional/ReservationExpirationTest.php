<?php

namespace App\Tests\Functional;

use App\Entity\Book;
use App\Entity\Reservation;
use App\Entity\User;
use App\Service\ReservationExpirationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ReservationExpirationTest extends WebTestCase
{
    private const PASSWORD = 'expiration-test-password';

    private KernelBrowser $client;
    private User $student;
    private User $librarian;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $suffix = bin2hex(random_bytes(5));
        $this->student = $this->createUser('expire_student_'.$suffix.'@example.test', ['ROLE_STUDENT']);
        $this->librarian = $this->createUser('expire_librarian_'.$suffix.'@example.test', ['ROLE_LIBRARIAN']);
    }

    public function testExpiredReservationIsDisplayedWithItsDatabaseStatus(): void
    {
        $book = $this->createBook('Livre expiré '.bin2hex(random_bytes(4)));
        $reservation = $this->createReservation(
            $this->student,
            $book,
            Reservation::STATUS_CONFIRMED,
            new \DateTimeImmutable('-2 minutes'),
        );

        /** @var ReservationExpirationService $expirationService */
        $expirationService = $this->client->getContainer()->get(ReservationExpirationService::class);
        $expirationService->expireDueReservations(new \DateTimeImmutable());

        $entityManager = $this->entityManager();
        $entityManager->clear();
        self::assertSame(
            Reservation::STATUS_EXPIRED,
            $entityManager->find(Reservation::class, $reservation->getId())?->getStatut(),
        );

        $this->login($this->student->getEmail());
        $this->client->followRedirect();
        $this->client->request('GET', '/student/reservations');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', $book->getTitre());
        $this->assertSelectorTextContains('body', Reservation::STATUS_EXPIRED);

        $this->client->request('GET', '/logout');
        $this->login($this->librarian->getEmail());
        $this->client->followRedirect();

        $this->client->request('GET', '/admin/reservation');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', $book->getTitre());
        $this->assertSelectorTextContains('body', Reservation::STATUS_EXPIRED);

        $this->client->request('GET', '/admin/reservation/'.$reservation->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', Reservation::STATUS_EXPIRED);
    }

    private function login(string $email): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Sign in', [
            'email' => $email,
            'password' => self::PASSWORD,
        ]);
    }

    private function createUser(string $email, array $roles): User
    {
        $entityManager = $this->entityManager();

        $user = (new User())
            ->setEmail($email)
            ->setRoles($roles);

        /** @var UserPasswordHasherInterface $hasher */
        $hasher = $this->client->getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPassword($hasher->hashPassword($user, self::PASSWORD));

        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }

    private function createBook(string $titre): Book
    {
        $book = (new Book())
            ->setTitre($titre)
            ->setIsbn('978'.random_int(1000000000, 9999999999))
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setRésumé('Livre de test expiration')
            ->setQuantité(2);

        $entityManager = $this->entityManager();
        $entityManager->persist($book);
        $entityManager->flush();

        return $book;
    }

    private function createReservation(
        User $user,
        Book $book,
        string $statut,
        \DateTimeInterface $expiration,
    ): Reservation {
        $entityManager = $this->entityManager();

        $reservation = (new Reservation())
            ->setUser($entityManager->find(User::class, $user->getId()))
            ->setBook($entityManager->find(Book::class, $book->getId()))
            ->setDateReservation(\DateTimeImmutable::createFromInterface($expiration)->modify('-24 hours'))
            ->setDateExpiration($expiration)
            ->setStatut($statut);

        $entityManager->persist($reservation);
        $entityManager->flush();

        return $reservation;
    }

    private function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);

        return $entityManager;
    }
}
