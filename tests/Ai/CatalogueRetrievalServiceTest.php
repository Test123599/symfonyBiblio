<?php

namespace App\Tests\Ai;

use App\Ai\Service\CatalogueRetrievalService;
use App\Entity\Author;
use App\Entity\Book;
use App\Entity\Category;
use App\Entity\Publisher;
use App\Repository\BookRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CatalogueRetrievalServiceTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private CatalogueRetrievalService $service;
    private Book $book;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

        /** @var BookRepository $bookRepository */
        $bookRepository = $this->entityManager->getRepository(Book::class);
        $this->service = new CatalogueRetrievalService($bookRepository);

        $suffix = bin2hex(random_bytes(4));
        $author = (new Author())->setPrénom('Rasmus')->setNom('Lerdorf'.$suffix)->setBiographie('');
        $category = (new Category())->setNom('Programmation'.$suffix);
        $publisher = (new Publisher())->setNom('OReilly'.$suffix);
        $this->book = (new Book())
            ->setTitre('Python '.$suffix)
            ->setIsbn('978'.random_int(1000000000, 9999999999))
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setRésumé('Apprendre Python et les algorithmes '.$suffix)
            ->setQuantité(2)
            ->setAuthor($author)
            ->setCategory($category)
            ->setPublisher($publisher);

        $this->entityManager->persist($author);
        $this->entityManager->persist($category);
        $this->entityManager->persist($publisher);
        $this->entityManager->persist($this->book);
        $this->entityManager->flush();
    }

    public function testRetrievalSupportsTitleAuthorCategoryPublisherAndKeywords(): void
    {
        $title = (string) $this->book->getTitre();
        $suffix = substr($title, strlen('Python '));

        foreach ([
            $title,
            'Lerdorf'.$suffix,
            'Programmation'.$suffix,
            'OReilly'.$suffix,
            'algorithmes '.$suffix,
        ] as $query) {
            $books = $this->service->findRelevantBooks($query);
            self::assertNotSame([], $books, 'Aucune correspondance pour : '.$query);

            $matchingBooks = array_values(array_filter(
                $books,
                fn ($book): bool => $book->id === $this->book->getId(),
            ));
            self::assertNotSame([], $matchingBooks, 'Le livre créé n’est pas retourné pour : '.$query);
            $matchingBook = $matchingBooks[0];
            self::assertSame($this->book->getTitre(), $matchingBook->title);
            self::assertSame('Rasmus Lerdorf'.$suffix, $matchingBook->author);
            self::assertSame($this->book->getIsbn(), $matchingBook->isbn);
            self::assertTrue($matchingBook->available);
        }
    }

    public function testFindBookByIdUsesRealDatabaseOnly(): void
    {
        $book = $this->service->findBookById((int) $this->book->getId());
        self::assertNotNull($book);
        self::assertSame($this->book->getTitre(), $book->title);

        self::assertNull($this->service->findBookById(99999999));
    }

    public function testNoMatchingBooksReturnsEmptyList(): void
    {
        self::assertSame([], $this->service->findRelevantBooks('xyzzy_no_match_'.bin2hex(random_bytes(5))));
    }

    public function testGenericAvailableBooksQuestionReturnsRealCatalogueInsteadOfEmptyList(): void
    {
        $suffix = bin2hex(random_bytes(4));

        // Titres volontairement placés en tête du tri pour rester dans la limite 50.
        $available = (new Book())
            ->setTitre('000-disponible-'.$suffix)
            ->setIsbn('978'.random_int(1000000000, 9999999999))
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setRésumé('Livre réellement disponible '.$suffix)
            ->setQuantité(2);

        $unavailable = (new Book())
            ->setTitre('001-indisponible-'.$suffix)
            ->setIsbn('979'.random_int(1000000000, 9999999999))
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setRésumé('Livre réellement indisponible '.$suffix)
            ->setQuantité(0);

        $this->entityManager->persist($available);
        $this->entityManager->persist($unavailable);
        $this->entityManager->flush();

        $books = $this->service->findRelevantBooks(
            'Bonjour, peux-tu me présenter les livres disponibles dans notre bibliothèque ?',
            50,
        );
        $ids = array_map(static fn ($book): int => $book->id, $books);

        self::assertContains((int) $available->getId(), $ids);
        self::assertNotContains((int) $unavailable->getId(), $ids);
    }

    public function testGenericReadingRequestReturnsRealCatalogue(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $book = (new Book())
            ->setTitre('000-lecture-'.$suffix)
            ->setIsbn('978'.random_int(1000000000, 9999999999))
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setRésumé('Lecture réelle '.$suffix)
            ->setQuantité(1);

        $this->entityManager->persist($book);
        $this->entityManager->flush();

        $books = $this->service->findRelevantBooks('Je cherche des livres disponibles à lire.', 50);
        $ids = array_map(static fn ($item): int => $item->id, $books);

        self::assertContains((int) $book->getId(), $ids);
    }

    public function testCatalogueOverviewReturnsExactlyTheRealDatabaseTitlesAndAvailability(): void
    {
        $suffix = bin2hex(random_bytes(4));

        $available = (new Book())
            ->setTitre('000-vue-disponible-'.$suffix)
            ->setIsbn('978'.random_int(1000000000, 9999999999))
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setRésumé('Disponible réel '.$suffix)
            ->setQuantité(3);

        $unavailable = (new Book())
            ->setTitre('001-vue-indisponible-'.$suffix)
            ->setIsbn('979'.random_int(1000000000, 9999999999))
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setRésumé('Indisponible réel '.$suffix)
            ->setQuantité(0);

        $this->entityManager->persist($available);
        $this->entityManager->persist($unavailable);
        $this->entityManager->flush();

        // La source de vérité est la même requête Doctrine en lecture seule.
        /** @var BookRepository $repository */
        $repository = $this->entityManager->getRepository(Book::class);
        $expected = array_map(
            static fn (Book $book): array => [(int) $book->getId(), (string) $book->getTitre()],
            $repository->findCatalogueOverview(false, 50),
        );

        $overview = $this->service->findCatalogueOverview(false, 50);
        $actual = array_map(
            static fn ($book): array => [$book->id, $book->title],
            $overview,
        );

        // Les titres renvoyés sont exactement ceux de la base, sans ajout ni remplacement.
        self::assertSame($expected, $actual);

        // La disponibilité de chaque ligne correspond strictement à la logique métier (quantité > 0).
        foreach ($overview as $book) {
            self::assertSame($book->quantity > 0, $book->available);
            self::assertSame(
                $book->quantity > 0 ? Book::STATUS_AVAILABLE : Book::STATUS_UNAVAILABLE,
                $book->availability,
            );
        }

        // Les deux livres créés sont mappés depuis la base avec leur quantité et leur statut réels.
        $availableDto = $this->service->findBookById((int) $available->getId());
        self::assertNotNull($availableDto);
        self::assertSame('000-vue-disponible-'.$suffix, $availableDto->title);
        self::assertSame(3, $availableDto->quantity);
        self::assertTrue($availableDto->available);
        self::assertSame(Book::STATUS_AVAILABLE, $availableDto->availability);

        $unavailableDto = $this->service->findBookById((int) $unavailable->getId());
        self::assertNotNull($unavailableDto);
        self::assertSame('001-vue-indisponible-'.$suffix, $unavailableDto->title);
        self::assertSame(0, $unavailableDto->quantity);
        self::assertFalse($unavailableDto->available);
        self::assertSame(Book::STATUS_UNAVAILABLE, $unavailableDto->availability);
    }

    public function testSpecificQueryWithoutMatchDoesNotFallBackToWholeCatalogue(): void
    {
        // « livre » déclenche l'intention catalogue, mais le terme de contenu ne correspond à rien :
        // on doit répondre « aucune correspondance », pas renvoyer tout le catalogue.
        self::assertSame([], $this->service->findRelevantBooks(
            'livre xyzzy_no_match_'.bin2hex(random_bytes(5)),
            50,
        ));
    }

    public function testExtractKeywordsRemovesStopwordsAndBoundsCount(): void
    {
        $question = 'Bonjour, je voudrais un livre sur Python et sur les algorithmes et sur la base de données et sur Symfony et sur les tests et sur la sécurité';

        $keywords = $this->service->extractKeywords($question);

        // Pas une recherche SQL par mot de la question entière : mots vides retirés + nombre borné.
        self::assertLessThanOrEqual(5, \count($keywords));
        self::assertNotContains('un', $keywords);
        self::assertNotContains('le', $keywords);
        self::assertNotContains('les', $keywords);
        self::assertNotContains('et', $keywords);
        self::assertNotContains('sur', $keywords);
        self::assertContains('python', $keywords);
    }
}
