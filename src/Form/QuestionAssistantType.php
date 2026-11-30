<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

class QuestionAssistantType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('question', TextareaType::class, [
            'label' => false,
            'attr' => ['rows' => 2, 'placeholder' => 'Ex. : Qu\'est-ce que je dois rendre ? Le livre « PHP 8 avancé » est-il disponible ?', 'maxlength' => 500],
            'constraints' => [
                new NotBlank(message: 'Écrivez une question.'),
                new Length(max: 500, maxMessage: 'Question trop longue ({{ limit }} caractères maximum).'),
            ],
        ]);
    }
}
