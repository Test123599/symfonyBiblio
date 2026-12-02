<?php

namespace App\Tests\Functional;

use App\Entity\Author;
use App\Entity\Book;
use App\Entity\Category;
use App\Entity\Loan;
use App\Entity\Publisher;
use App\Entity\Reservation;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class StudentModuleTest extends WebTestCase
{
    private const PASSWORD = 'student-test-password';

    private KernelBrowser $client;
    private User $librarian;
    private User $student;
    private User $otherStudent;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $suffix = bin2hex(random_bytes(5));
        $this->librarian = $this->createUser('librarian_student_'.$suffix.'@example.test', ['ROLE_LIBRARIAN']);
        $this->student = $this->createUser('student_student_'.$suffix.'@example.test', ['ROLE_STUDENT']);
        $this->otherStudent = $this->createUser('other_student_'.$suffix.'@example.test', ['ROLE_STUDENT']);
    }

    public function testUnauthenticatedUsersAreRedirectedFromStudentPages(): void
    {
        $book = $this->createBook('Livre accès '.bin2hex(random_bytes(4)));

        foreach ([
            '/student',
            '/student/dashboard',
            '/student/reservations',
            '/student/loans',
            '/catalogue',
            '/catalogue/book/'.$book->getId(),
        ] as $path) {
            $this->client->request('GET', $path);
            $this->assertResponseRedirects('/login');
        }
    }

    public function testStudentCanAccessStudentPages(): void
    {
        $book = $this->createBook('Livre espace étudiant '.bin2hex(random_bytes(4)));
        $this->loginAsStudent();

        foreach ([
            '/student',
            '/student/dashboard',
            '/student/reservations',
            '/student/loans',
            '/catalogue',
            '/catalogue/book/'.$book->getId(),
        ] as $path) {
            $this->client->request('GET', $path);
            $this->assertResponseIsSuccessful();
        }
    }

    public function testLibrarianCannotAccessStudentPages(): void
    {
        $book = $this->createBook('Livre accès bibliothécaire '.bin2hex(random_bytes(4)));
        $this->loginAsLibrarian();

        foreach ([
            '/student',
            '/student/dashboard',
            '/student/reservations',
            '/student/loans',
            '/catalogue',
            '/catalogue/book/'.$book->getId(),
        ] as $path) {
            $this->client->request('GET', $path);
            $this->assertResponseStatusCodeSame(403);
        }
    }

    public function testStudentCannotAccessLibrarianPages(): void
    {
        $this->loginAsStudent();

        foreach (['/admin', '/admin/book', '/admin/loan', '/admin/reservation'] as $path) {
            $this->client->request('GET', $path);
            $this->assertResponseStatusCodeSame(403);
        }
    }

    public function testCatalogueDisplaysBookInformation(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $author = $this->createAuthor('Hugo'.$suffix, 'Victor');
        $category = $this->createCategory('Roman'.$suffix);
        $publisher = $this->createPublisher('Éditeur'.$suffix);
        $book = $this->createBook('Les Misérables '.$suffix, 4, $author, $category, $publisher);

        $this->loginAsStudent();
        $this->client->request('GET', '/catalogue');
        $this->assertResponseIsSuccessful();

        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString($book->getTitre(), $content);
        self::assertStringContainsString('Victor Hugo'.$suffix, $content);
        self::assertStringContainsString('Roman'.$suffix, $content);
        self::assertStringContainsString('Éditeur'.$suffix, $content);
        self::assertStringContainsString('DISPONIBLE', $content);
        self::assertStringContainsString('4', $content);

        $this->client->request('GET', '/catalogue/book/'.$book->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', $book->getTitre());
        self::assertStringContainsString($book->getIsbn(), (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('Livre de test étudiant', (string) $this->client->getResponse()->getContent());
    }

    public function testCatalogueSearchByTitleIsCaseInsensitiveAndPartial(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $target = $this->createBook('Recherche Titre '.$suffix);
        $other = $this->createBook('Autre Ouvrage '.$suffix);

        $this->loginAsStudent();
        $this->client->request('GET', '/catalogue?'.http_build_query([
            'titre' => 'recherche titre '.strtolower($suffix),
        ]));

        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString($target->getTitre(), $content);
        self::assertStringNotContainsString($other->getTitre(), $content);
    }

    public function testCatalogueSearchByAuthorIsCaseInsensitiveAndPartial(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $author = $this->createAuthor('AuteurUnique'.$suffix, 'Jean');
        $target = $this->createBook('Livre auteur '.$suffix, 2, $author);

        $this->loginAsStudent();
        $this->client->request('GET', '/catalogue?'.http_build_query([
            'auteur' => 'auteurunique'.strtolower($suffix),
        ]));

        $this->assertResponseIsSuccessful();
        self::assertStringContainsString($target->getTitre(), (string) $this->client->getResponse()->getContent());
    }

    public function testCatalogueSearchByCategoryIsCaseInsensitiveAndPartial(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $category = $this->createCategory('CategorieUnique'.$suffix);
        $target = $this->createBook('Livre catégorie '.$suffix, 2, null, $category);

        $this->loginAsStudent();
        $this->client->request('GET', '/catalogue?'.http_build_query([
            'categorie' => 'categorieunique'.strtolower($suffix),
        ]));

        $this->assertResponseIsSuccessful();
        self::assertStringContainsString($target->getTitre(), (string) $this->client->getResponse()->getContent());
    }

    public function testCatalogueSearchByPublisherIsCaseInsensitiveAndPartial(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $publisher = $this->createPublisher('EditeurUnique'.$suffix);
        $target = $this->createBook('Livre éditeur '.$suffix, 2, null, null, $publisher);

        $this->loginAsStudent();
        $this->client->request('GET', '/catalogue?'.http_build_query([
            'editeur' => 'editeurunique'.strtolower($suffix),
        ]));

        $this->assertResponseIsSuccessful();
        self::assertStringContainsString($target->getTitre(), (string) $this->client->getResponse()->getContent());
    }

    public function testCatalogueCombinedFiltersWorkTogether(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $author = $this->createAuthor('AuteurCombine'.$suffix, 'Marie');
        $publisher = $this->createPublisher('EditeurCombine'.$suffix);
        $categoryA = $this->createCategory('CategorieA'.$suffix);
        $categoryB = $this->createCategory('CategorieB'.$suffix);

        $target = $this->createBook('Livre Cible '.$suffix, 2, $author, $categoryA, $publisher);
        $other = $this->createBook('Livre Autre '.$suffix, 2, $author, $categoryB, $publisher);

        $this->loginAsStudent();
        $this->client->request('GET', '/catalogue?'.http_build_query([
            'titre' => 'livre cible '.strtolower($suffix),
            'auteur' => 'auteurcombine'.strtolower($suffix),
            'categorie' => 'categoriea'.strtolower($suffix),
            'editeur' => 'editeurcombine'.strtolower($suffix),
        ]));

        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString($target->getTitre(), $content);
        self::assertStringNotContainsString($other->getTitre(), $content);
    }

    public function testCatalogueEmptyResultsAreHandled(): void
    {
        $this->loginAsStudent();
        $this->client->request('GET', '/catalogue?'.http_build_query([
            'titre' => 'AucunResultatPossible_'.bin2hex(random_bytes(8)),
        ]));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Aucun livre ne correspond');
    }

    public function testCatalogueRejectsInvalidSearchInput(): void
    {
        $this->loginAsStudent();

        $this->client->request('GET', '/catalogue?'.http_build_query([
            'titre' => str_repeat('a', 101),
        ]));
        $this->assertResponseStatusCodeSame(400);

        $this->client->request('GET', '/catalogue?titre[]=tableau');
        $this->assertResponseStatusCodeSame(400);
    }

    public function testInvalidBookDetailsReturn404(): void
    {
        $this->loginAsStudent();

        $this->client->request('GET', '/catalogue/book/999999999');
        $this->assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/catalogue/book/not-a-number');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testStudentCanReserveAvailableBook(): void
    {
        $book = $this->createBook('Livre réservable '.bin2hex(random_bytes(4)), 3);
        $this->loginAsStudent();

        $crawler = $this->client->request('GET', '/catalogue/book/'.$book->getId());
        $this->assertResponseIsSuccessful();
        self::assertCount(1, $crawler->selectButton('Réserver ce livre'));

        $this->client->submit($crawler->selectButton('Réserver ce livre')->form());
        $this->assertResponseRedirects('/catalogue/book/'.$book->getId());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'a été enregistrée');

        $entityManager = $this->entityManager();
        $managedStudent = $entityManager->find(User::class, $this->student->getId());
        $managedBook = $entityManager->find(Book::class, $book->getId());
        $reservation = $entityManager->getRepository(Reservation::class)->findOneBy([
            'user' => $managedStudent,
            'book' => $managedBook,
        ]);

        self::assertNotNull($reservation);
        self::assertSame(Reservation::STATUS_CONFIRMED, $reservation->getStatut());
        self::assertNotNull($reservation->getDateReservation());
        self::assertNotNull($reservation->getDateExpiration());
        self::assertSame(
            $reservation->getDateReservation()->getTimestamp() + 86400,
            $reservation->getDateExpiration()->getTimestamp()
        );
        self::assertLessThanOrEqual(10, abs(time() - $reservation->getDateReservation()->getTimestamp()));
        self::assertSame(3, $managedBook->getQuantité());
    }

    public function testReservationCannotBeManipulatedThroughSubmittedFields(): void
    {
        $book = $this->createBook('Livre protection '.bin2hex(random_bytes(4)), 2);
        $this->loginAsStudent();

        $crawler = $this->client->request('GET', '/catalogue/book/'.$book->getId());
        $token = $crawler->filter('input[name="_token"]')->attr('value');

        $this->client->request('POST', '/student/reservations/book/'.$book->getId(), [
            '_token' => $token,
            'user' => (string) $this->otherStudent->getId(),
            'statut' => Reservation::STATUS_FULFILLED,
            'dateReservation' => '2000-01-01',
            'dateExpiration' => '2000-01-02',
        ]);

        $this->assertResponseRedirects('/catalogue/book/'.$book->getId());

        $entityManager = $this->entityManager();
        $managedStudent = $entityManager->find(User::class, $this->student->getId());
        $managedOtherStudent = $entityManager->find(User::class, $this->otherStudent->getId());
        $managedBook = $entityManager->find(Book::class, $book->getId());

        $reservation = $entityManager->getRepository(Reservation::class)->findOneBy([
            'user' => $managedStudent,
            'book' => $managedBook,
        ]);

        self::assertNotNull($reservation);
        self::assertSame($managedStudent->getId(), $reservation->getUser()?->getId());
        self::assertNotSame($managedOtherStudent->getId(), $reservation->getUser()?->getId());
        self::assertSame(Reservation::STATUS_CONFIRMED, $reservation->getStatut());
        self::assertGreaterThan((new \DateTimeImmutable())->getTimestamp(), $reservation->getDateExpiration()->getTimestamp());
        self::assertSame(2, $managedBook->getQuantité());
    }

    public function testStudentCannotReserveUnavailableBook(): void
    {
        $book = $this->createBook('Livre indisponible '.bin2hex(random_bytes(4)), 1);
        $this->loginAsStudent();

        $crawler = $this->client->request('GET', '/catalogue/book/'.$book->getId());
        $token = (string) $crawler->filter('input[name="_token"]')->attr('value');

        $entityManager = $this->entityManager();
        $managedBook = $entityManager->find(Book::class, $book->getId());
        $managedBook->setQuantité(0);
        $entityManager->flush();

        $crawler = $this->client->request('GET', '/catalogue/book/'.$book->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Réservation impossible');
        self::assertCount(0, $crawler->selectButton('Réserver ce livre'));

        $this->client->request('POST', '/student/reservations/book/'.$book->getId(), ['_token' => $token]);
        $this->assertResponseRedirects('/catalogue/book/'.$book->getId());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'n’est pas disponible');

        $managedStudent = $entityManager->find(User::class, $this->student->getId());
        self::assertNull($entityManager->getRepository(Reservation::class)->findOneBy([
            'user' => $managedStudent,
            'book' => $entityManager->find(Book::class, $book->getId()),
        ]));
        self::assertSame(0, $entityManager->find(Book::class, $book->getId())->getQuantité());
    }

    public function testDuplicateActiveReservationIsRejected(): void
    {
        $book = $this->createBook('Livre doublon '.bin2hex(random_bytes(4)), 2);
        $this->loginAsStudent();

        $crawler = $this->client->request('GET', '/catalogue/book/'.$book->getId());
        $form = $crawler->selectButton('Réserver ce livre')->form();
        $token = (string) $form['_token']->getValue();
        $this->client->submit($form);
        $this->assertResponseRedirects('/catalogue/book/'.$book->getId());

        $this->client->request('POST', '/student/reservations/book/'.$book->getId(), ['_token' => $token]);
        $this->assertResponseRedirects('/catalogue/book/'.$book->getId());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'déjà une réservation active');

        $entityManager = $this->entityManager();
        $managedStudent = $entityManager->find(User::class, $this->student->getId());
        $managedBook = $entityManager->find(Book::class, $book->getId());
        self::assertSame(1, $entityManager->getRepository(Reservation::class)->count([
            'user' => $managedStudent,
            'book' => $managedBook,
        ]));
        self::assertSame(2, $managedBook->getQuantité());
    }

    public function testReservationRequiresValidCsrfToken(): void
    {
        $book = $this->createBook('Livre CSRF '.bin2hex(random_bytes(4)), 2);
        $this->loginAsStudent();

        $this->client->request('POST', '/student/reservations/book/'.$book->getId(), ['_token' => 'invalid-token']);
        $this->assertResponseStatusCodeSame(403);

        $entityManager = $this->entityManager();
        $managedStudent = $entityManager->find(User::class, $this->student->getId());
        $managedBook = $entityManager->find(Book::class, $book->getId());
        self::assertSame(0, $entityManager->getRepository(Reservation::class)->count([
            'user' => $managedStudent,
            'book' => $managedBook,
        ]));
        self::assertSame(2, $managedBook->getQuantité());
    }

    public function testStudentReservationsAreScopedToTheAuthenticatedStudent(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $ownBook = $this->createBook('Réservation personnelle '.$suffix);
        $otherBook = $this->createBook('Réservation autre étudiant '.$suffix);

        $this->createReservation($this->student, $ownBook, Reservation::STATUS_CONFIRMED, new \DateTimeImmutable('+12 hours'));
        $this->createReservation($this->otherStudent, $otherBook, Reservation::STATUS_CONFIRMED, new \DateTimeImmutable('+12 hours'));

        $this->loginAsStudent();
        $this->client->request('GET', '/student/reservations');
        $this->assertResponseIsSuccessful();

        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString($ownBook->getTitre(), $content);
        self::assertStringNotContainsString($otherBook->getTitre(), $content);
    }

    public function testExpiredConfirmedReservationIsDisplayedAsExpired(): void
    {
        $book = $this->createBook('Réservation expirée '.bin2hex(random_bytes(4)));
        $reservation = $this->createReservation(
            $this->student,
            $book,
            Reservation::STATUS_CONFIRMED,
            new \DateTimeImmutable('-1 day'),
            new \DateTimeImmutable('-8 days'),
        );

        $this->loginAsStudent();
        $this->client->request('GET', '/student/reservations');
        $this->assertResponseIsSuccessful();

        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString($book->getTitre(), $content);
        self::assertStringContainsString('Expirée', $content);
        self::assertSame(Reservation::STATUS_CONFIRMED, $this->entityManager()->find(Reservation::class, $reservation->getId())?->getStatut());
    }

    public function testStudentCanCancelOwnActiveReservationFromReservationsPage(): void
    {
        $book = $this->createBook('Réservation annulable '.bin2hex(random_bytes(4)), 3);
        $reservation = $this->createReservation(
            $this->student,
            $book,
            Reservation::STATUS_CONFIRMED,
            new \DateTimeImmutable('+12 hours'),
        );

        $this->loginAsStudent();
        $crawler = $this->client->request('GET', '/student/reservations');
        $this->assertResponseIsSuccessful();
        self::assertCount(1, $crawler->selectButton('Annuler ma réservation'));

        $this->client->submit($crawler->selectButton('Annuler ma réservation')->form());
        $this->assertResponseRedirects('/student/reservations');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'Votre réservation a été annulée.');

        $entityManager = $this->entityManager();
        $entityManager->clear();
        $freshReservation = $entityManager->find(Reservation::class, $reservation->getId());
        $freshBook = $entityManager->find(Book::class, $book->getId());

        self::assertNotNull($freshReservation);
        self::assertSame(Reservation::STATUS_CANCELLED, $freshReservation->getStatut());
        self::assertNotNull($freshBook);
        self::assertSame(3, $freshBook->getQuantité());
        self::assertSame(Book::STATUS_AVAILABLE, $freshBook->getStatut());
    }

    public function testStudentCannotCancelAnotherStudentsReservation(): void
    {
        $book = $this->createBook('Réservation protégée '.bin2hex(random_bytes(4)), 2);
        $reservation = $this->createReservation(
            $this->otherStudent,
            $book,
            Reservation::STATUS_CONFIRMED,
            new \DateTimeImmutable('+12 hours'),
        );

        // Ouvre la session de l'autre étudiant pour obtenir un jeton CSRF valide,
        // puis bascule sur l'étudiant courant sans invalider cette session.
        $this->client->loginUser($this->otherStudent);
        $crawler = $this->client->request('GET', '/student/reservations');
        $this->assertResponseIsSuccessful();
        $token = (string) $crawler->selectButton('Annuler ma réservation')->form()['_token']->getValue();

        $this->client->loginUser($this->student);
        $this->client->request('POST', '/student/reservations/'.$reservation->getId().'/cancel', ['_token' => $token]);
        $this->assertResponseRedirects('/student/reservations');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'Vous ne pouvez annuler que vos propres réservations.');

        $entityManager = $this->entityManager();
        $entityManager->clear();
        self::assertSame(
            Reservation::STATUS_CONFIRMED,
            $entityManager->find(Reservation::class, $reservation->getId())?->getStatut(),
        );
        self::assertSame(2, $entityManager->find(Book::class, $book->getId())?->getQuantité());
    }

    public function testCancellationButtonIsOnlyShownForActiveReservations(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $expiredBook = $this->createBook('Annulation expirée '.$suffix);
        $cancelledBook = $this->createBook('Annulation déjà annulée '.$suffix);
        $honoredBook = $this->createBook('Annulation honorée '.$suffix);

        $this->createReservation(
            $this->student,
            $expiredBook,
            Reservation::STATUS_CONFIRMED,
            new \DateTimeImmutable('-1 day'),
            new \DateTimeImmutable('-8 days'),
        );
        $this->createReservation($this->student, $cancelledBook, Reservation::STATUS_CANCELLED, new \DateTimeImmutable('+12 hours'));
        $this->createReservation($this->student, $honoredBook, Reservation::STATUS_FULFILLED, new \DateTimeImmutable('+12 hours'));

        $this->loginAsStudent();
        $crawler = $this->client->request('GET', '/student/reservations');
        $this->assertResponseIsSuccessful();

        self::assertCount(0, $crawler->selectButton('Annuler ma réservation'));
        self::assertStringContainsString('Expirée', (string) $this->client->getResponse()->getContent());
    }

    public function testCancellationRequiresPostAndValidCsrfToken(): void
    {
        $book = $this->createBook('Annulation CSRF '.bin2hex(random_bytes(4)), 2);
        $reservation = $this->createReservation(
            $this->student,
            $book,
            Reservation::STATUS_CONFIRMED,
            new \DateTimeImmutable('+12 hours'),
        );

        $this->loginAsStudent();

        $this->client->request('GET', '/student/reservations/'.$reservation->getId().'/cancel');
        $this->assertResponseStatusCodeSame(405);

        $this->client->request('POST', '/student/reservations/'.$reservation->getId().'/cancel', ['_token' => 'invalid-token']);
        $this->assertResponseStatusCodeSame(403);

        $entityManager = $this->entityManager();
        $entityManager->clear();
        self::assertSame(
            Reservation::STATUS_CONFIRMED,
            $entityManager->find(Reservation::class, $reservation->getId())?->getStatut(),
        );
        self::assertSame(2, $entityManager->find(Book::class, $book->getId())?->getQuantité());
    }

    public function testAvailabilityStatusIsDerivedFromStockInCatalogue(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $availableBook = $this->createBook('Disponible stock '.$suffix, 1);
        $unavailableBook = $this->createBook('Indisponible stock '.$suffix, 0);

        $this->loginAsStudent();

        $this->client->request('GET', '/catalogue');
        $this->assertResponseIsSuccessful();
        $cards = $this->client->getCrawler()->filter('.book-card');

        $availableCard = $cards->reduce(
            static fn ($node): bool => str_contains($node->text(), $availableBook->getTitre())
        );
        self::assertCount(1, $availableCard);
        self::assertStringContainsString(Book::STATUS_AVAILABLE, $availableCard->text());

        $unavailableCard = $cards->reduce(
            static fn ($node): bool => str_contains($node->text(), $unavailableBook->getTitre())
        );
        self::assertCount(1, $unavailableCard);
        self::assertStringContainsString(Book::STATUS_UNAVAILABLE, $unavailableCard->text());

        $this->client->request('GET', '/catalogue/book/'.$unavailableBook->getId());
        $this->assertResponseIsSuccessful();
        self::assertStringContainsString(Book::STATUS_UNAVAILABLE, (string) $this->client->getResponse()->getContent());
        self::assertCount(0, $this->client->getCrawler()->selectButton('Réserver ce livre'));
    }

    public function testStudentLoansAreScopedAndCategorized(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $today = new \DateTimeImmutable('today');

        $returnedBook = $this->createBook('Emprunt rendu '.$suffix);
        $activeBook = $this->createBook('Emprunt en cours '.$suffix);
        $overdueBook = $this->createBook('Emprunt en retard '.$suffix);
        $otherBook = $this->createBook('Emprunt autre étudiant '.$suffix);

        $this->createLoan($this->student, $returnedBook, $today->modify('-20 days'), $today->modify('-6 days'), $today->modify('-7 days'));
        $this->createLoan($this->student, $activeBook, $today->modify('-2 days'), $today->modify('+12 days'));
        $this->createLoan($this->student, $overdueBook, $today->modify('-16 days'), $today->modify('-2 days'));
        $this->createLoan($this->otherStudent, $otherBook, $today->modify('-2 days'), $today->modify('+12 days'));

        $this->loginAsStudent();
        $this->client->request('GET', '/student/loans');
        $this->assertResponseIsSuccessful();

        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString($returnedBook->getTitre(), $content);
        self::assertStringContainsString($activeBook->getTitre(), $content);
        self::assertStringContainsString($overdueBook->getTitre(), $content);
        self::assertStringNotContainsString($otherBook->getTitre(), $content);
        self::assertStringContainsString(Loan::STATUS_RETURNED, $content);
        self::assertStringContainsString(Loan::STATUS_ACTIVE, $content);
        self::assertStringContainsString(Loan::STATUS_OVERDUE, $content);
        self::assertStringContainsString('2 jour(s)', $content);
    }

    public function testStudentDashboardShowsOnlyCurrentStudentStatistics(): void
    {
        $now = new \DateTimeImmutable();
        $today = new \DateTimeImmutable('today');

        $book = $this->createBook('Tableau de bord '.bin2hex(random_bytes(4)));
        $this->createReservation($this->student, $book, Reservation::STATUS_CONFIRMED, $now->modify('+12 hours'));
        $this->createLoan($this->student, $book, $today->modify('-2 days'), $today->modify('+12 days'));

        $otherBook = $this->createBook('Tableau de bord autre '.bin2hex(random_bytes(4)));
        $this->createReservation($this->otherStudent, $otherBook, Reservation::STATUS_CONFIRMED, $now->modify('+12 hours'));

        $this->loginAsStudent();
        $this->assertSelectorTextContains('h1', 'Bonjour '.$this->student->getEmail());
        $this->assertSelectorTextContains('body', 'Réservations actives');
        $this->assertSelectorTextContains('body', 'Emprunts en cours');

        $stats = $this->client->getCrawler()
            ->filter('.stat-card strong')
            ->each(static fn ($node): string => trim($node->text()));

        self::assertSame(['1', '0', '1', '0'], $stats);
    }

    public function testLibrarianCanRegisterLoanFromStudentReservation(): void
    {
        $book = $this->createBook('Réservation vers emprunt '.bin2hex(random_bytes(4)), 2);
        $this->loginAsStudent();

        $crawler = $this->client->request('GET', '/catalogue/book/'.$book->getId());
        $this->client->submit($crawler->selectButton('Réserver ce livre')->form());
        $this->assertResponseRedirects('/catalogue/book/'.$book->getId());

        $entityManager = $this->entityManager();
        $managedBook = $entityManager->find(Book::class, $book->getId());
        $managedStudent = $entityManager->find(User::class, $this->student->getId());
        $reservation = $entityManager->getRepository(Reservation::class)->findOneBy([
            'user' => $managedStudent,
            'book' => $managedBook,
        ]);
        self::assertNotNull($reservation);
        self::assertSame(Reservation::STATUS_CONFIRMED, $reservation->getStatut());

        $this->client->request('GET', '/logout');
        $this->loginAsLibrarian();

        $crawler = $this->client->request('GET', '/admin/loan/new');
        $this->assertResponseIsSuccessful();
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['loan[user]']->select((string) $managedStudent->getId());
        $form['loan[book]']->select((string) $managedBook->getId());

        $this->client->submit($form);

        $this->assertResponseRedirects('/admin/loan');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'L’emprunt a été enregistré avec succès.');

        $entityManager->clear();
        $managedBook = $entityManager->find(Book::class, $book->getId());
        $reservation = $entityManager->find(Reservation::class, $reservation->getId());

        self::assertSame(1, $managedBook->getQuantité());
        self::assertSame(Reservation::STATUS_FULFILLED, $reservation->getStatut());
        self::assertNotNull($entityManager->getRepository(Loan::class)->findOneBy([
            'user' => $entityManager->find(User::class, $this->student->getId()),
            'book' => $managedBook,
        ]));
    }

    private function loginAsStudent(): void
    {
        $this->login($this->student->getEmail());
        $this->assertResponseRedirects('/student');
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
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

    private function createBook(
        string $titre,
        int $quantité = 2,
        ?Author $author = null,
        ?Category $category = null,
        ?Publisher $publisher = null,
    ): Book {
        $book = (new Book())
            ->setTitre($titre)
            ->setIsbn('978'.random_int(1000000000, 9999999999))
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setRésumé('Livre de test étudiant')
            ->setQuantité($quantité)
            ->setStatut('Dispo')
            ->setImage(null)
            ->setAuthor($author)
            ->setCategory($category)
            ->setPublisher($publisher);

        $entityManager = $this->entityManager();
        $entityManager->persist($book);
        $entityManager->flush();

        return $book;
    }

    private function createAuthor(string $nom, string $prenom): Author
    {
        $author = (new Author())
            ->setNom($nom)
            ->setPrénom($prenom)
            ->setBiographie('Biographie de test');

        $entityManager = $this->entityManager();
        $entityManager->persist($author);
        $entityManager->flush();

        return $author;
    }

    private function createCategory(string $nom): Category
    {
        $category = (new Category())
            ->setNom($nom)
            ->setDescription('Catégorie de test');

        $entityManager = $this->entityManager();
        $entityManager->persist($category);
        $entityManager->flush();

        return $category;
    }

    private function createPublisher(string $nom): Publisher
    {
        $publisher = (new Publisher())
            ->setNom($nom)
            ->setAdresse('Adresse de test');

        $entityManager = $this->entityManager();
        $entityManager->persist($publisher);
        $entityManager->flush();

        return $publisher;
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

    private function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);

        return $entityManager;
    }
}
