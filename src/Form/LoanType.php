<?php

namespace App\Form;

use App\Entity\Book;
use App\Entity\Loan;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class LoanType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['include_relations']) {
            $builder
                ->add('user', EntityType::class, [
                    'class' => User::class,
                    'choice_label' => static fn (User $user): string => (string) $user->getEmail(),
                    'placeholder' => 'Sélectionner un étudiant',
                    'label' => 'Étudiant',
                    'required' => true,
                ])
                ->add('book', EntityType::class, [
                    'class' => Book::class,
                    'choice_label' => static fn (Book $book): string => sprintf('%s (ISBN : %s)', $book->getTitre(), $book->getIsbn()),
                    'placeholder' => 'Sélectionner un livre',
                    'label' => 'Livre',
                    'required' => true,
                ]);
        }

        $builder
            ->add('dateEmprunt', DateType::class, [
                'widget' => 'single_text',
                'label' => 'Date de l\'emprunt',
                'required' => true,
            ])
            ->add('dateRetourPrevue', DateType::class, [
                'widget' => 'single_text',
                'label' => 'Date de retour prévue',
                'required' => true,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Loan::class,
            'include_relations' => true,
        ]);

        $resolver->setAllowedTypes('include_relations', 'bool');
    }
}
