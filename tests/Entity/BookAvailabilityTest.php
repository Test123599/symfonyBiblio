<?php

namespace App\Tests\Entity;

use App\Entity\Book;
use PHPUnit\Framework\TestCase;

final class BookAvailabilityTest extends TestCase
{
    public function testStatusIsDerivedFromQuantity(): void
    {
        self::assertSame(Book::STATUS_AVAILABLE, $this->createBook(4)->getStatut());
        self::assertSame(Book::STATUS_AVAILABLE, $this->createBook(1)->getStatut());
        self::assertSame(Book::STATUS_UNAVAILABLE, $this->createBook(0)->getStatut());
    }

    public function testManualStatusCannotContradictQuantity(): void
    {
        $book = $this->createBook(3);
        $book->setStatut(Book::STATUS_UNAVAILABLE);
        self::assertSame(Book::STATUS_AVAILABLE, $book->getStatut());
        self::assertTrue($book->isAvailable());

        $book->setQuantité(0);
        $book->setStatut(Book::STATUS_AVAILABLE);
        self::assertSame(Book::STATUS_UNAVAILABLE, $book->getStatut());
        self::assertFalse($book->isAvailable());
    }

    public function testQuantityCannotBecomeNegative(): void
    {
        $book = $this->createBook(2);

        $book->setQuantité(-5);

        self::assertSame(0, $book->getQuantité());
        self::assertSame(Book::STATUS_UNAVAILABLE, $book->getStatut());
    }

    private function createBook(int $quantité): Book
    {
        return (new Book())
            ->setTitre('Livre de test')
            ->setIsbn('9780000000000')
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setQuantité($quantité);
    }
}
