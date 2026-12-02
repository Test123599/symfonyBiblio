<?php

namespace App\Form;

use App\Entity\Book;
use App\Entity\Reservation;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ReservationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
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
            ])
            ->add('dateReservation', DateType::class, [
                'widget' => 'single_text',
                'label' => 'Date de la réservation',
                'required' => true,
            ])
            ->add('dateExpiration', DateType::class, [
                'widget' => 'single_text',
                'label' => 'Date d\'expiration',
                'required' => true,
            ])
            ->add('statut', ChoiceType::class, [
                'label' => 'Statut',
                'choices' => [
                    'En attente' => Reservation::STATUS_PENDING,
                    'Confirmée' => Reservation::STATUS_CONFIRMED,
                    'Honorée' => Reservation::STATUS_FULFILLED,
                    'Annulée' => Reservation::STATUS_CANCELLED,
                    'Expirée' => Reservation::STATUS_EXPIRED,
                ],
                'required' => true,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Reservation::class,
        ]);
    }
}
