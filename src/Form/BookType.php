<?php

namespace App\Form;

use App\Entity\Author;
use App\Entity\Book;
use App\Entity\Category;
use App\Entity\Publisher;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;

class BookType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre')
            ->add('isbn')
            ->add('annee', DateType::class, [
                'property_path' => 'année',
                'widget' => 'single_text',
                'required' => true,
            ])
            ->add('resume', TextareaType::class, [
                'property_path' => 'résumé',
                'required' => false,
            ])
            ->add('quantite', IntegerType::class, [
                'property_path' => 'quantité',
            ])
            ->add('statut', HiddenType::class, [
                'required' => false,
            ])
            ->add('image')
            ->add('author', EntityType::class, [
                'class' => Author::class,
                'choice_label' => static fn (Author $author): string => trim($author->getPrénom().' '.$author->getNom()),
                'placeholder' => 'Sélectionner un auteur',
                'label' => 'Auteur',
                'required' => false,
            ])
            ->add('category', EntityType::class, [
                'class' => Category::class,
                'choice_label' => 'nom',
                'placeholder' => 'Sélectionner une catégorie',
                'label' => 'Catégorie',
                'required' => false,
            ])
            ->add('publisher', EntityType::class, [
                'class' => Publisher::class,
                'choice_label' => 'nom',
                'placeholder' => 'Sélectionner un éditeur',
                'label' => 'Éditeur',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Book::class,
        ]);
    }
}