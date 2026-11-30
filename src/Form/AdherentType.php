<?php

namespace App\Form;

use App\Entity\User;
use App\Enum\CanalNotification;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/** Fiche adhérent gérée par le bibliothécaire. Le mot de passe n'est demandé qu'à la création. */
class AdherentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('prenom', TextType::class, ['label' => 'Prénom'])
            ->add('nom', TextType::class, ['label' => 'Nom'])
            ->add('email', EmailType::class, ['label' => 'Email'])
            ->add('telephone', TelType::class, ['label' => 'Téléphone', 'required' => false])
            ->add('whatsapp', TelType::class, [
                'label' => 'WhatsApp',
                'required' => false,
                'attr' => ['placeholder' => '+21698123456'],
                'help' => 'Format international, avec l\'indicatif du pays.',
            ])
            ->add('adresse', TextType::class, ['label' => 'Adresse', 'required' => false])
            ->add('canalPrefere', EnumType::class, [
                'class' => CanalNotification::class,
                'label' => 'Canal préféré pour les relances',
                'choice_label' => fn (CanalNotification $c) => $c->libelle(),
                // Plus de choix « Aucun » : E-mail est le canal par défaut (c'est la case ci-contre qui autorise ou non les rappels).
                'placeholder' => false,
                'empty_data' => CanalNotification::Email->value,
            ])
            ->add('consentementRelances', CheckboxType::class, [
                'label' => "L'adhérent accepte les rappels automatiques",
                'required' => false,
            ])
        ;

        if ($options['avec_mot_de_passe']) {
            $builder->add('plainPassword', PasswordType::class, [
                'label' => 'Mot de passe initial',
                'mapped' => false,
                'attr' => ['autocomplete' => 'new-password'],
                'help' => 'À communiquer à l\'adhérent, qui pourra se connecter avec son email.',
                'constraints' => [
                    new NotBlank(message: 'Saisissez un mot de passe.'),
                    new Length(min: 6, max: 4096, minMessage: 'Au moins {{ limit }} caractères.'),
                ],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'avec_mot_de_passe' => false,
        ]);
        $resolver->setAllowedTypes('avec_mot_de_passe', 'bool');
    }
}
