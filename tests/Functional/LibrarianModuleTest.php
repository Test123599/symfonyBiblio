<?php

namespace App\Tests\Functional;

use App\Entity\Book;
use App\Entity\Loan;
use App\Entity\Reservation;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class LibrarianModuleTest extends WebTestCase
{
    private const PASSWORD = 'librarian-test-password';

    private KernelBrowser $client;
    private User $librarian;
    private User $student;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $suffix = bin2hex(random_bytes(5));
        $this->librarian = $this->createUser('librarian_'.$suffix.'@example.test', ['ROLE_LIBRARIAN']);
        $this->student = $this->createUser('student_'.$suffix.'@example.test', ['ROLE_STUDENT']);
    }

    public function testUnauthenticatedUsersAreRedirectedFromLibrarianPages(): void
    {
        foreach (['/admin', '/admin/user', '/admin/loan', '/admin/loan/unreturned'] as $path) {
            $this->client->request('GET', $path);
            $this->assertResponseRedirects('/login');
        }
    }

    public function testStudentCannotAccessLibrarianPages(): void
    {
        $this->login($this->student->getEmail());
        $this->assertResponseRedirects('/student');

        foreach (['/admin', '/admin/user', '/admin/loan', '/admin/loan/unreturned'] as $path) {
            $this->client->request('GET', $path);
            $this->assertResponseStatusCodeSame(403);
        }
    }

    public function testLibrarianCanAccessDashboardAndUsersPage(): void
    {
        $this->login($this->librarian->getEmail());
        $this->assertResponseRedirects('/admin');

        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Tableau de bord bibliothécaire');
        $this->assertSelectorTextContains('body', 'Emprunts non rendus');
        $this->assertSelectorTextContains('body', 'Réservations confirmées');

        $this->client->request('GET', '/admin/user');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Utilisateurs inscrits');
        $this->assertSelectorTextContains('table', $this->librarian->getEmail());
        $this->assertSelectorTextContains('table', $this->student->getEmail());

        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString((string) $this->librarian->getPassword(), $content);
        self::assertStringNotContainsString('mot de passe', mb_strtolower($content));
    }

    public function testLoanListingShowsStudentBookAndLoanStates(): void
    {
        $this->loginAsLibrarian();

        $today = new \DateTimeImmutable('today');
        $returnedBook = $this->createBook('Livre rendu '.bin2hex(random_bytes(3)));
        $activeBook = $this->createBook('Livre en cours '.bin2hex(random_bytes(3)));
        $overdueBook = $this->createBook('Livre en retard '.bin2hex(random_bytes(3)));

        $this->createLoan($this->student, $returnedBook, $today->modify('-20 days'), $today->modify('-6 days'), $today->modify('-7 days'));
        $this->createLoan($this->student, $activeBook, $today->modify('-2 days'), $today->modify('+12 days'));
        $overdueLoan = $this->createLoan($this->student, $overdueBook, $today->modify('-16 days'), $today->modify('-2 days'));

        $this->client->request('GET', '/admin/loan');
        $this->assertResponseIsSuccessful();

        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString($this->student->getEmail(), $content);
        self::assertStringContainsString($returnedBook->getTitre(), $content);
        self::assertStringContainsString($activeBook->getTitre(), $content);
        self::assertStringContainsString($overdueBook->getTitre(), $content);
        self::assertStringContainsString(Loan::STATUS_RETURNED, $content);
        self::assertStringContainsString(Loan::STATUS_ACTIVE, $content);
        self::assertStringContainsString(Loan::STATUS_OVERDUE, $content);

        $this->client->request('GET', '/admin/loan/'.$overdueLoan->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('table', $this->student->getEmail());
        $this->assertSelectorTextContains('table', $overdueBook->getTitre());
        $this->assertSelectorTextContains('table', '2 jour(s) de retard');
    }

    public function testUnreturnedPageExcludesReturnedLoansAndShowsOverdueDays(): void
    {
        $this->loginAsLibrarian();

        $today = new \DateTimeImmutable('today');
        $activeBook = $this->createBook('Non rendu actif '.bin2hex(random_bytes(3)));
        $overdueBook = $this->createBook('Non rendu en retard '.bin2hex(random_bytes(3)));
        $returnedBook = $this->createBook('Déjà rendu '.bin2hex(random_bytes(3)));

        $this->createLoan($this->student, $activeBook, $today->modify('-2 days'), $today->modify('+12 days'));
        $this->createLoan($this->student, $overdueBook, $today->modify('-18 days'), $today->modify('-3 days'));
        $this->createLoan($this->student, $returnedBook, $today->modify('-20 days'), $today->modify('-6 days'), $today->modify('-5 days'));

        $this->client->request('GET', '/admin/loan/unreturned');
        $this->assertResponseIsSuccessful();

        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Emprunts en retard', $content);
        self::assertStringContainsString('Emprunts en cours', $content);
        self::assertStringContainsString($activeBook->getTitre(), $content);
        self::assertStringContainsString($overdueBook->getTitre(), $content);
        self::assertStringContainsString('3 jour(s)', $content);
        self::assertStringNotContainsString($returnedBook->getTitre(), $content);
    }

    public function testLoanRegistrationWithoutReservationIsRejected(): void
    {
        $this->loginAsLibrarian();
        $book = $this->createBook('Sans réservation '.bin2hex(random_bytes(3)), 2);

        $this->submitLoanForm($book);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('body', 'Aucune réservation confirmée');
        self::assertSame(0, $this->loanCount($book));
        self::assertSame(2, $this->freshBook($book)->getQuantité());
    }

    public function testLoanRegistrationWithExpiredReservationIsRejected(): void
    {
        $this->loginAsLibrarian();
        $book = $this->createBook('Réservation expirée '.bin2hex(random_bytes(3)), 2);
        $today = new \DateTimeImmutable('today');
        $reservation = $this->createReservation($this->student, $book, Reservation::STATUS_CONFIRMED, $today->modify('-1 day'), $today->modify('-8 days'));

        $this->submitLoanForm($book);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('body', 'a expiré');
        self::assertSame(0, $this->loanCount($book));
        self::assertSame(2, $this->freshBook($book)->getQuantité());
        self::assertSame(Reservation::STATUS_CONFIRMED, $this->freshReservation($reservation)->getStatut());
    }

    public function testLoanRegistrationWithAlreadyUsedReservationIsRejected(): void
    {
        $this->loginAsLibrarian();
        $book = $this->createBook('Réservation utilisée '.bin2hex(random_bytes(3)), 2);
        $today = new \DateTimeImmutable('today');
        $reservation = $this->createReservation($this->student, $book, Reservation::STATUS_FULFILLED, $today->modify('+7 days'));

        $this->submitLoanForm($book);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('body', 'déjà été utilisée');
        self::assertSame(0, $this->loanCount($book));
        self::assertSame(2, $this->freshBook($book)->getQuantité());
        self::assertSame(Reservation::STATUS_FULFILLED, $this->freshReservation($reservation)->getStatut());
    }

    public function testLoanRegistrationRejectsDuplicateActiveLoan(): void
    {
        $this->loginAsLibrarian();
        $book = $this->createBook('Emprunt en double '.bin2hex(random_bytes(3)), 2);
        $today = new \DateTimeImmutable('today');
        $this->createReservation($this->student, $book, Reservation::STATUS_CONFIRMED, $today->modify('+7 days'));
        $this->createLoan($this->student, $book, $today->modify('-1 day'), $today->modify('+13 days'));

        $this->submitLoanForm($book);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('body', 'déjà un emprunt en cours');
        self::assertSame(1, $this->loanCount($book));
        self::assertSame(2, $this->freshBook($book)->getQuantité());
    }

    public function testLoanRegistrationRejectsUnavailableBook(): void
    {
        $this->loginAsLibrarian();
        $book = $this->createBook('Stock épuisé '.bin2hex(random_bytes(3)), 0);
        $today = new \DateTimeImmutable('today');
        $this->createReservation($this->student, $book, Reservation::STATUS_CONFIRMED, $today->modify('+7 days'));

        $this->submitLoanForm($book);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('body', 'plus disponible');
        self::assertSame(0, $this->loanCount($book));
        self::assertSame(0, $this->freshBook($book)->getQuantité());
    }

    public function testLoanRegistrationWithValidReservationUpdatesStockAndReservation(): void
    {
        $this->loginAsLibrarian();
        $book = $this->createBook('Emprunt valide '.bin2hex(random_bytes(3)), 2);
        $today = new \DateTimeImmutable('today');
        $expectedReturn = $today->modify('+14 days');
        $reservation = $this->createReservation($this->student, $book, Reservation::STATUS_CONFIRMED, $today->modify('+7 days'));

        $this->submitLoanForm($book, $today, $expectedReturn);

        $this->assertResponseRedirects('/admin/loan');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'L’emprunt a été enregistré avec succès.');

        $loan = $this->findLoan($book);
        self::assertNotNull($loan);
        self::assertSame($this->student->getId(), $loan->getUser()?->getId());
        self::assertSame($book->getId(), $loan->getBook()?->getId());
        self::assertSame($today->format('Y-m-d'), $loan->getDateEmprunt()?->format('Y-m-d'));
        self::assertSame($expectedReturn->format('Y-m-d'), $loan->getDateRetourPrevue()?->format('Y-m-d'));
        self::assertNull($loan->getDateRetourEffective());
        self::assertSame(1, $this->freshBook($book)->getQuantité());
        self::assertSame(Reservation::STATUS_FULFILLED, $this->freshReservation($reservation)->getStatut());

        $this->client->request('GET', '/admin/loan/unreturned');
        $this->assertResponseIsSuccessful();
        self::assertStringContainsString($book->getTitre(), (string) $this->client->getResponse()->getContent());
    }

    public function testReturnWorkflowUpdatesStockAndPreventsDuplicateReturn(): void
    {
        $this->loginAsLibrarian();
        $book = $this->createBook('Retour test '.bin2hex(random_bytes(3)), 1);
        $today = new \DateTimeImmutable('today');
        $loan = $this->createLoan($this->student, $book, $today->modify('-5 days'), $today->modify('+9 days'));

        $entityManager = $this->entityManager();
        $managedBook = $entityManager->find(Book::class, $book->getId());
        $managedBook->setQuantité(0);
        $entityManager->flush();

        $crawler = $this->client->request('GET', '/admin/loan/'.$loan->getId());
        $this->assertResponseIsSuccessful();
        $returnForm = $crawler->selectButton('Enregistrer le retour')->form();
        $returnToken = (string) $returnForm['_token']->getValue();
        $this->client->submit($returnForm);

        $this->assertResponseRedirects('/admin/loan/'.$loan->getId());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'Le retour du livre a été enregistré.');

        $entityManager->clear();
        $loan = $entityManager->find(Loan::class, $loan->getId());
        self::assertNotNull($loan);
        self::assertSame($today->format('Y-m-d'), $loan->getDateRetourEffective()?->format('Y-m-d'));
        self::assertSame(1, $this->freshBook($book)->getQuantité());

        $this->client->request('GET', '/admin/loan/unreturned');
        self::assertStringNotContainsString($book->getTitre(), (string) $this->client->getResponse()->getContent());

        $token = $returnToken;

        $this->client->request('POST', '/admin/loan/'.$loan->getId().'/return', ['_token' => $token]);
        $this->assertResponseRedirects('/admin/loan/'.$loan->getId());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'Ce retour a déjà été enregistré.');

        $entityManager->clear();
        self::assertSame(1, $this->freshBook($book)->getQuantité());
        $loan = $entityManager->find(Loan::class, $loan->getId());
        self::assertNotNull($loan);
        self::assertSame($today->format('Y-m-d'), $loan->getDateRetourEffective()?->format('Y-m-d'));
    }

    public function testLastCopyBecomesUnavailableOnLoanAndAvailableAgainOnReturn(): void
    {
        $this->loginAsLibrarian();
        $book = $this->createBook('Dernier exemplaire '.bin2hex(random_bytes(3)), 1);
        $today = new \DateTimeImmutable('today');
        $this->createReservation($this->student, $book, Reservation::STATUS_CONFIRMED, $today->modify('+7 days'));

        $this->submitLoanForm($book, $today, $today->modify('+14 days'));
        $this->assertResponseRedirects('/admin/loan');

        $entityManager = $this->entityManager();
        $entityManager->clear();
        $managedBook = $entityManager->find(Book::class, $book->getId());
        self::assertNotNull($managedBook);
        self::assertSame(0, $managedBook->getQuantité());
        self::assertFalse($managedBook->isAvailable());
        self::assertSame(Book::STATUS_UNAVAILABLE, $managedBook->getStatut());

        $this->client->request('GET', '/admin/book/'.$book->getId());
        $this->assertResponseIsSuccessful();
        self::assertStringContainsString(Book::STATUS_UNAVAILABLE, (string) $this->client->getResponse()->getContent());

        $loan = $this->findLoan($book);
        self::assertNotNull($loan);

        $crawler = $this->client->request('GET', '/admin/loan/unreturned');
        $this->assertResponseIsSuccessful();
        $returnForms = $crawler->filter('form[action="/admin/loan/'.$loan->getId().'/return"]');
        self::assertCount(1, $returnForms);

        $this->client->submit($returnForms->form());
        $this->assertResponseRedirects('/admin/loan/'.$loan->getId());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'Le retour du livre a été enregistré.');

        $entityManager->clear();
        $managedBook = $entityManager->find(Book::class, $book->getId());
        $returnedLoan = $entityManager->find(Loan::class, $loan->getId());
        self::assertNotNull($managedBook);
        self::assertSame(1, $managedBook->getQuantité());
        self::assertTrue($managedBook->isAvailable());
        self::assertSame(Book::STATUS_AVAILABLE, $managedBook->getStatut());
        self::assertNotNull($returnedLoan);
        self::assertSame($today->format('Y-m-d'), $returnedLoan->getDateRetourEffective()?->format('Y-m-d'));
        self::assertSame(Loan::STATUS_RETURNED, $returnedLoan->getStatusLabel());

        $this->client->request('GET', '/admin/book/'.$book->getId());
        $this->assertResponseIsSuccessful();
        self::assertStringContainsString(Book::STATUS_AVAILABLE, (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/admin/loan/unreturned');
        self::assertStringNotContainsString($book->getTitre(), (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/admin/loan');
        self::assertStringContainsString($book->getTitre(), (string) $this->client->getResponse()->getContent());
    }

    private function submitLoanForm(Book $book, ?\DateTimeInterface $dateEmprunt = null, ?\DateTimeInterface $dateRetourPrevue = null): void
    {
        $crawler = $this->client->request('GET', '/admin/loan/new');
        $this->assertResponseIsSuccessful();

        $form = $crawler->selectButton('Enregistrer')->form();
        $form['loan[user]']->select((string) $this->student->getId());
        $form['loan[book]']->select((string) $book->getId());

        if ($dateEmprunt !== null) {
            $form['loan[dateEmprunt]'] = $dateEmprunt->format('Y-m-d');
        }

        if ($dateRetourPrevue !== null) {
            $form['loan[dateRetourPrevue]'] = $dateRetourPrevue->format('Y-m-d');
        }

        $this->client->submit($form);
    }

    private function loginAsLibrarian(): void
    {
        $this->login($this->librarian->getEmail());
        $this->assertResponseRedirects('/admin');
        $this->client->followRedirect();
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

    private function createBook(string $titre, int $quantité = 2): Book
    {
        $book = (new Book())
            ->setTitre($titre)
            ->setIsbn('978'.random_int(1000000000, 9999999999))
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setRésumé('Livre de test du module bibliothécaire')
            ->setQuantité($quantité)
            ->setStatut('Dispo')
            ->setImage(null);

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
        ?\DateTimeInterface $dateReservation = null,
    ): Reservation {
        $entityManager = $this->entityManager();
        $managedUser = $entityManager->find(User::class, $user->getId());
        $managedBook = $entityManager->find(Book::class, $book->getId());

        $reservation = (new Reservation())
            ->setUser($managedUser)
            ->setBook($managedBook)
            ->setDateReservation($dateReservation ?? (new \DateTimeImmutable('today'))->modify('-1 day'))
            ->setDateExpiration($expiration)
            ->setStatut($statut);

        $entityManager->persist($reservation);
        $entityManager->flush();

        return $reservation;
    }

    private function createLoan(
        User $user,
        Book $book,
        \DateTimeInterface $dateEmprunt,
        \DateTimeInterface $dateRetourPrevue,
        ?\DateTimeInterface $dateRetourEffective = null,
    ): Loan {
        $entityManager = $this->entityManager();
        $managedUser = $entityManager->find(User::class, $user->getId());
        $managedBook = $entityManager->find(Book::class, $book->getId());

        $loan = (new Loan())
            ->setUser($managedUser)
            ->setBook($managedBook)
            ->setDateEmprunt($dateEmprunt)
            ->setDateRetourPrevue($dateRetourPrevue)
            ->setDateRetourEffective($dateRetourEffective);

        $entityManager->persist($loan);
        $entityManager->flush();

        return $loan;
    }

    private function loanCount(Book $book): int
    {
        $entityManager = $this->entityManager();

        return $entityManager->getRepository(Loan::class)->count([
            'user' => $entityManager->find(User::class, $this->student->getId()),
            'book' => $entityManager->find(Book::class, $book->getId()),
        ]);
    }

    private function findLoan(Book $book): ?Loan
    {
        $entityManager = $this->entityManager();

        return $entityManager->getRepository(Loan::class)->findOneBy([
            'user' => $entityManager->find(User::class, $this->student->getId()),
            'book' => $entityManager->find(Book::class, $book->getId()),
        ], ['id' => 'DESC']);
    }

    private function freshBook(Book $book): Book
    {
        $entityManager = $this->entityManager();
        $entityManager->clear();

        return $entityManager->find(Book::class, $book->getId());
    }

    private function freshReservation(Reservation $reservation): Reservation
    {
        $entityManager = $this->entityManager();
        $entityManager->clear();

        return $entityManager->find(Reservation::class, $reservation->getId());
    }

    private function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);

        return $entityManager;
    }
}
