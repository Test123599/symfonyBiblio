<?php

namespace App\Tests\Form;

use App\Entity\Author;
use App\Entity\Book;
use App\Entity\Category;
use App\Entity\Publisher;
use App\Form\BookType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;

final class BookTypeTest extends KernelTestCase
{
    public function testBookFormContainsExistingFieldsAndTheThreeRelations(): void
    {
        self::bootKernel();

        /** @var FormFactoryInterface $formFactory */
        $formFactory = static::getContainer()->get(FormFactoryInterface::class);
        $form = $formFactory->create(BookType::class, new Book());

        foreach (['titre', 'isbn', 'annee', 'resume', 'quantite', 'statut', 'image'] as $field) {
            self::assertTrue($form->has($field), sprintf('The form should still contain the "%s" field.', $field));
        }

        $expectedRelations = [
            'author' => Author::class,
            'category' => Category::class,
            'publisher' => Publisher::class,
        ];

        foreach ($expectedRelations as $field => $entityClass) {
            self::assertTrue($form->has($field), sprintf('The form should contain the "%s" field.', $field));

            $child = $form->get($field);
            self::assertInstanceOf(EntityType::class, $child->getConfig()->getType()->getInnerType());
            self::assertSame($entityClass, $child->getConfig()->getOption('class'));
            self::assertFalse($child->getConfig()->getOption('required'));
            self::assertNotEmpty($child->getConfig()->getOption('placeholder'));
        }
    }
}
