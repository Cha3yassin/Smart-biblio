<?php

namespace App\Form;

use App\Entity\Livre;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/** Formulaire de création d'un emprunt : les dates sont calculées par EmpruntService. */
class NouvelEmpruntType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('livre', EntityType::class, [
                'class' => Livre::class,
                'choice_label' => 'titre',
                'placeholder' => 'Choisir un livre',
                'constraints' => [new Assert\NotNull(message: 'Choisissez un livre.')],
            ])
            ->add('adherent', EntityType::class, [
                'class' => User::class,
                'label' => 'Adhérent',
                'choice_label' => fn (User $u) => $u->getPrenom().' '.$u->getNom(),
                'placeholder' => 'Choisir un adhérent',
                'constraints' => [new Assert\NotNull(message: 'Choisissez un adhérent.')],
            ])
        ;
    }
}
