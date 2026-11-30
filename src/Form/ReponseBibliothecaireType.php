<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/** Réponse du bibliothécaire à un adhérent, dans le fil de l'assistant. */
class ReponseBibliothecaireType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('message', TextareaType::class, [
            'label' => false,
            'attr' => ['rows' => 1, 'maxlength' => 1000],
            'constraints' => [
                new NotBlank(message: 'Écrivez une réponse.'),
                new Length(max: 1000, maxMessage: 'Réponse trop longue ({{ limit }} caractères maximum).'),
            ],
        ]);
    }
}
