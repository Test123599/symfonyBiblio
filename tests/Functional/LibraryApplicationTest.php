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

final class LibraryApplicationTest extends WebTestCase
{
    private const PASSWORD = 'test-password-123';

    private KernelBrowser $client;
    private string $librarianEmail;
    private string $studentEmail;
    private User $student;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $suffix = bin2hex(random_bytes(4));
        $this->librarianEmail = 'librarian_'.$suffix.'@example.test';
        $this->studentEmail = 'student_'.$suffix.'@example.test';

        $this->createUser($this->librarianEmail, ['ROLE_LIBRARIAN']);
        $this->student = $this->createUser($this->studentEmail, ['ROLE_STUDENT']);
    }

    public function testUnauthenticatedUsersAreRedirectedToLogin(): void
    {
        $this->client->request('GET', '/admin/book');

        $this->assertResponseRedirects('/login');
    }

    public function testLibrarianIsRedirectedToAdminAndCanAccessAdminPages(): void
    {
        $this->login($this->librarianEmail);

        $this->assertResponseRedirects('/admin');
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Tableau de bord bibliothécaire');

        foreach ([
            '/admin/book',
            '/admin/author',
            '/admin/category',
            '/admin/publisher',
            '/admin/loan',
            '/admin/loan/unreturned',
            '/admin/reservation',
            '/admin/user',
        ] as $path) {
            $this->client->request('GET', $path);
            $this->assertResponseIsSuccessful();
        }
    }

    public function testStudentCannotAccessLibrarianPages(): void
    {
        $this->login($this->studentEmail);

        $this->assertResponseRedirects('/student');

        $this->client->request('GET', '/admin/book');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testRegistrationCreatesStudentAccountAndLogsIn(): void
    {
        $email = 'registered_'.bin2hex(random_bytes(4)).'@example.test';

        $this->client->request('GET', '/register');
        $this->client->submitForm('Register', [
            'registration_form[email]' => $email,
            'registration_form[plainPassword]' => self::PASSWORD,
            'registration_form[agreeTerms]' => '1',
        ]);

        $this->assertResponseRedirects('/student');

        $entityManager = $this->entityManager();
        $user = $entityManager->getRepository(User::class)->findOneBy(['email' => $email]);

        self::assertNotNull($user);
        self::assertContains('ROLE_STUDENT', $user->getRoles());
        self::assertNotSame(self::PASSWORD, $user->getPassword());

        $this->client->request('GET', '/admin/book');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testLogoutRedirectsToLoginAndClearsTheSession(): void
    {
        $this->login($this->librarianEmail);
        $this->client->followRedirect();

        $this->client->request('GET', '/logout');
        $this->assertResponseRedirects('/login');

        $this->client->request('GET', '/admin/book');
        $this->assertResponseRedirects('/login');
    }

    public function testLibrarianCanCreateEditDisplayAndDeleteBookWithRelations(): void
    {
        $this->login($this->librarianEmail);
        $this->client->followRedirect();

        $author = $this->createAuthor('Hugo', 'Victor');
        $secondAuthor = $this->createAuthor('Camus', 'Albert');
        $category = $this->createCategory('Roman');
        $publisher = $this->createPublisher('Éditions Test');
        $isbn = '978'.random_int(1000000000, 9999999999);

        $crawler = $this->client->request('GET', '/admin/book/new');
        $this->assertResponseIsSuccessful();

        foreach (['author', 'category', 'publisher'] as $relation) {
            self::assertCount(1, $crawler->filter(sprintf('select[name="book[%s]"]', $relation)));
        }

        $form = $crawler->selectButton('Save')->form();
        $form['book[titre]'] = 'Les Misérables';
        $form['book[isbn]'] = $isbn;
        $form['book[annee]'] = '1862-01-01';
        $form['book[resume]'] = 'Un classique de la littérature française';
        $form['book[quantite]'] = '3';
        $form['book[statut]'] = 'Dispo';
        $form['book[image]'] = 'les-miserables.jpg';
        $form['book[author]']->select((string) $author->getId());
        $form['book[category]']->select((string) $category->getId());
        $form['book[publisher]']->select((string) $publisher->getId());

        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/book');

        $book = $this->entityManager()->getRepository(Book::class)->findOneBy(['isbn' => $isbn]);
        self::assertNotNull($book);
        self::assertSame($author->getId(), $book->getAuthor()?->getId());
        self::assertSame($category->getId(), $book->getCategory()?->getId());
        self::assertSame($publisher->getId(), $book->getPublisher()?->getId());

        $crawler = $this->client->request('GET', '/admin/book/'.$book->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('table', 'Victor Hugo');
        $this->assertSelectorTextContains('table', 'Roman');
        $this->assertSelectorTextContains('table', 'Éditions Test');

        $crawler = $this->client->request('GET', '/admin/book/'.$book->getId().'/edit');
        $this->assertResponseIsSuccessful();

        $form = $crawler->selectButton('Update')->form();
        self::assertSame((string) $author->getId(), $form['book[author]']->getValue());
        self::assertSame((string) $category->getId(), $form['book[category]']->getValue());
        self::assertSame((string) $publisher->getId(), $form['book[publisher]']->getValue());

        $form['book[author]']->select((string) $secondAuthor->getId());

        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/book');

        $entityManager = $this->entityManager();
        $entityManager->clear();
        $book = $entityManager->find(Book::class, $book->getId());
        self::assertNotNull($book);
        self::assertSame($secondAuthor->getId(), $book->getAuthor()?->getId());

        $crawler = $this->client->request('GET', '/admin/book/'.$book->getId());
        $form = $crawler->selectButton('Delete')->form();

        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/book');

        $entityManager->clear();
        self::assertNull($entityManager->find(Book::class, $book->getId()));
        self::assertNotNull($entityManager->find(Author::class, $author->getId()));
        self::assertNotNull($entityManager->find(Author::class, $secondAuthor->getId()));
        self::assertNotNull($entityManager->find(Category::class, $category->getId()));
        self::assertNotNull($entityManager->find(Publisher::class, $publisher->getId()));
    }

    public function testBookRelationsCanBeLeftEmpty(): void
    {
        $this->login($this->librarianEmail);
        $this->client->followRedirect();

        $isbn = '978'.random_int(1000000000, 9999999999);

        $crawler = $this->client->request('GET', '/admin/book/new');
        $form = $crawler->selectButton('Save')->form();
        $form['book[titre]'] = 'Livre sans relations';
        $form['book[isbn]'] = $isbn;
        $form['book[annee]'] = '2024-01-01';
        $form['book[resume]'] = '';
        $form['book[quantite]'] = '1';
        $form['book[statut]'] = 'Dispo';
        $form['book[image]'] = '';

        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/book');

        $book = $this->entityManager()->getRepository(Book::class)->findOneBy(['isbn' => $isbn]);
        self::assertNotNull($book);
        self::assertNull($book->getAuthor());
        self::assertNull($book->getCategory());
        self::assertNull($book->getPublisher());

        $this->client->request('GET', '/admin/book/'.$book->getId());
        $this->assertResponseIsSuccessful();
    }

    public function testLoginRedirectsBackToTheOriginallyRequestedPage(): void
    {
        $this->client->request('GET', '/admin/author');
        $this->assertResponseRedirects('/login');

        $this->login($this->librarianEmail);
        $this->assertResponseRedirects('/admin/author');
    }

    public function testAuthorCrud(): void
    {
        $this->login($this->librarianEmail);
        $this->client->followRedirect();

        $nom = 'Auteur'.bin2hex(random_bytes(3));

        $crawler = $this->client->request('GET', '/admin/author/new');
        $form = $crawler->selectButton('Save')->form();
        $form['author[nom]'] = $nom;
        $form['author[prenom]'] = 'Jean';
        $form['author[biographie]'] = 'Biographie de test';

        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/author');

        $entityManager = $this->entityManager();
        $author = $entityManager->getRepository(Author::class)->findOneBy(['nom' => $nom]);
        self::assertNotNull($author);

        $crawler = $this->client->request('GET', '/admin/author/'.$author->getId().'/edit');
        $this->assertResponseIsSuccessful();

        $form = $crawler->selectButton('Update')->form();
        $form['author[nom]'] = $nom.'-modifie';
        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/author');

        $entityManager->clear();
        $author = $entityManager->find(Author::class, $author->getId());
        self::assertNotNull($author);
        self::assertSame($nom.'-modifie', $author->getNom());

        $crawler = $this->client->request('GET', '/admin/author/'.$author->getId());
        $this->client->submit($crawler->selectButton('Delete')->form());
        $this->assertResponseRedirects('/admin/author');

        $entityManager->clear();
        self::assertNull($entityManager->find(Author::class, $author->getId()));
    }

    public function testCategoryCrud(): void
    {
        $this->login($this->librarianEmail);
        $this->client->followRedirect();

        $nom = 'Categorie'.bin2hex(random_bytes(3));

        $crawler = $this->client->request('GET', '/admin/category/new');
        $form = $crawler->selectButton('Save')->form();
        $form['category[nom]'] = $nom;
        $form['category[description]'] = 'Description de test';

        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/category');

        $entityManager = $this->entityManager();
        $category = $entityManager->getRepository(Category::class)->findOneBy(['nom' => $nom]);
        self::assertNotNull($category);

        $crawler = $this->client->request('GET', '/admin/category/'.$category->getId().'/edit');
        $form = $crawler->selectButton('Update')->form();
        $form['category[nom]'] = $nom.'-modifie';
        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/category');

        $entityManager->clear();
        $category = $entityManager->find(Category::class, $category->getId());
        self::assertNotNull($category);
        self::assertSame($nom.'-modifie', $category->getNom());

        $crawler = $this->client->request('GET', '/admin/category/'.$category->getId());
        $this->client->submit($crawler->selectButton('Delete')->form());
        $this->assertResponseRedirects('/admin/category');

        $entityManager->clear();
        self::assertNull($entityManager->find(Category::class, $category->getId()));
    }

    public function testPublisherCrud(): void
    {
        $this->login($this->librarianEmail);
        $this->client->followRedirect();

        $nom = 'Editeur'.bin2hex(random_bytes(3));

        $crawler = $this->client->request('GET', '/admin/publisher/new');
        $form = $crawler->selectButton('Save')->form();
        $form['publisher[nom]'] = $nom;
        $form['publisher[adresse]'] = 'Adresse de test';

        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/publisher');

        $entityManager = $this->entityManager();
        $publisher = $entityManager->getRepository(Publisher::class)->findOneBy(['nom' => $nom]);
        self::assertNotNull($publisher);

        $crawler = $this->client->request('GET', '/admin/publisher/'.$publisher->getId().'/edit');
        $form = $crawler->selectButton('Update')->form();
        $form['publisher[nom]'] = $nom.'-modifie';
        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/publisher');

        $entityManager->clear();
        $publisher = $entityManager->find(Publisher::class, $publisher->getId());
        self::assertNotNull($publisher);
        self::assertSame($nom.'-modifie', $publisher->getNom());

        $crawler = $this->client->request('GET', '/admin/publisher/'.$publisher->getId());
        $this->client->submit($crawler->selectButton('Delete')->form());
        $this->assertResponseRedirects('/admin/publisher');

        $entityManager->clear();
        self::assertNull($entityManager->find(Publisher::class, $publisher->getId()));
    }

    public function testLoanCrud(): void
    {
        $this->login($this->librarianEmail);
        $this->client->followRedirect();

        $entityManager = $this->entityManager();
        $student = $entityManager->find(User::class, $this->student->getId());
        $book = $this->createBook('Livre pour CRUD emprunt');
        $loan = (new Loan())
            ->setUser($student)
            ->setBook($entityManager->find(Book::class, $book->getId()))
            ->setDateEmprunt(new \DateTimeImmutable('2026-01-10'))
            ->setDateRetourPrevue(new \DateTimeImmutable('2026-01-24'))
            ->setDateRetourEffective(new \DateTimeImmutable('2026-01-20'));

        $entityManager->persist($loan);
        $entityManager->flush();

        $this->client->request('GET', '/admin/loan');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('table', 'Livre pour CRUD emprunt');

        $crawler = $this->client->request('GET', '/admin/loan/'.$loan->getId().'/edit');
        $form = $crawler->selectButton('Mettre à jour')->form();
        $form['loan[dateRetourPrevue]'] = '2026-01-25';
        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/loan');

        $entityManager->clear();
        $loan = $entityManager->find(Loan::class, $loan->getId());
        self::assertNotNull($loan);
        self::assertSame('2026-01-25', $loan->getDateRetourPrevue()?->format('Y-m-d'));

        $crawler = $this->client->request('GET', '/admin/loan/'.$loan->getId());
        $this->client->submit($crawler->selectButton('Supprimer')->form());
        $this->assertResponseRedirects('/admin/loan');

        $entityManager->clear();
        self::assertNull($entityManager->find(Loan::class, $loan->getId()));
    }

    public function testReservationCrud(): void
    {
        $this->login($this->librarianEmail);
        $this->client->followRedirect();

        $book = $this->createBook('Livre pour CRUD réservation');

        $crawler = $this->client->request('GET', '/admin/reservation/new');
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['reservation[user]']->select((string) $this->student->getId());
        $form['reservation[book]']->select((string) $book->getId());
        $form['reservation[dateReservation]'] = '2026-02-01';
        $form['reservation[dateExpiration]'] = '2026-02-08';
        $form['reservation[statut]']->select('Confirmée');

        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/reservation');

        $entityManager = $this->entityManager();
        $reservation = $entityManager->getRepository(Reservation::class)->findOneBy([
            'user' => $this->student,
            'book' => $book,
        ]);
        self::assertNotNull($reservation);
        self::assertSame('2026-02-01', $reservation->getDateReservation()?->format('Y-m-d'));

        $crawler = $this->client->request('GET', '/admin/reservation/'.$reservation->getId().'/edit');
        $form = $crawler->selectButton('Mettre à jour')->form();
        $form['reservation[statut]']->select('Annulée');
        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/reservation');

        $entityManager->clear();
        $reservation = $entityManager->find(Reservation::class, $reservation->getId());
        self::assertNotNull($reservation);
        self::assertSame('Annulée', $reservation->getStatut());

        $crawler = $this->client->request('GET', '/admin/reservation/'.$reservation->getId());
        $this->client->submit($crawler->selectButton('Supprimer')->form());
        $this->assertResponseRedirects('/admin/reservation');

        $entityManager->clear();
        self::assertNull($entityManager->find(Reservation::class, $reservation->getId()));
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
            ->setRésumé('Livre de test')
            ->setQuantité($quantité)
            ->setStatut('Dispo')
            ->setImage(null);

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

    private function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);

        return $entityManager;
    }
}
