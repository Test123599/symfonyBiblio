<?php

namespace App\Tests\Entity;

use App\Entity\Author;
use App\Entity\Book;
use App\Entity\Category;
use App\Entity\Publisher;
use PHPUnit\Framework\TestCase;

final class BookRelationsTest extends TestCase
{
    public function testBookRelationsAreConsistentOnBothSides(): void
    {
        $author = (new Author())
            ->setNom('Hugo')
            ->setPrénom('Victor')
            ->setBiographie('Écrivain français');
        $category = (new Category())
            ->setNom('Roman')
            ->setDescription('Romans et nouvelles');
        $publisher = (new Publisher())
            ->setNom('Éditions Test')
            ->setAdresse('Paris');

        $book = (new Book())
            ->setTitre('Les Misérables')
            ->setIsbn('9780000000001')
            ->setAnnée(new \DateTime('1862-01-01'))
            ->setRésumé('Un classique')
            ->setQuantité(2)
            ->setStatut('Dispo');

        $author->addBook($book);
        $category->addBook($book);
        $publisher->addBook($book);

        self::assertSame($author, $book->getAuthor());
        self::assertSame($category, $book->getCategory());
        self::assertSame($publisher, $book->getPublisher());
        self::assertTrue($author->getBooks()->contains($book));
        self::assertTrue($category->getBooks()->contains($book));
        self::assertTrue($publisher->getBooks()->contains($book));

        $author->removeBook($book);

        self::assertNull($book->getAuthor());
        self::assertFalse($author->getBooks()->contains($book));
        self::assertSame($category, $book->getCategory());
        self::assertSame($publisher, $book->getPublisher());
    }

    public function testRelationsAreOptional(): void
    {
        $book = (new Book())
            ->setTitre('Sans relations')
            ->setIsbn('9780000000002')
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setQuantité(1)
            ->setStatut('Dispo');

        self::assertNull($book->getAuthor());
        self::assertNull($book->getCategory());
        self::assertNull($book->getPublisher());
    }
}
