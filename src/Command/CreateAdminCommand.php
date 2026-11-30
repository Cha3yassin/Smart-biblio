<?php

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(name: 'app:create-admin', description: 'Crée un compte bibliothécaire (ROLE_ADMIN), ou promeut un compte existant.')]
final class CreateAdminCommand
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserRepository $users,
        private UserPasswordHasherInterface $hasher,
        private ValidatorInterface $validator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Email de connexion')] string $email,
        #[Argument('Mot de passe (6 caractères minimum)')] string $password,
        #[Argument('Prénom')] string $prenom = 'Admin',
        #[Argument('Nom')] string $nom = 'Bibliothèque',
    ): int {
        if (\strlen($password) < 6) {
            $io->error('Le mot de passe doit contenir au moins 6 caractères.');

            return Command::FAILURE;
        }

        $user = $this->users->findOneBy(['email' => $email]);
        $existe = null !== $user;
        $user ??= (new User())->setEmail($email)->setPrenom($prenom)->setNom($nom);

        $user->setRoles(['ROLE_ADMIN']);
        $user->setPassword($this->hasher->hashPassword($user, $password));

        $erreurs = $this->validator->validate($user);
        if (\count($erreurs) > 0) {
            foreach ($erreurs as $erreur) {
                $io->error($erreur->getPropertyPath().' : '.$erreur->getMessage());
            }

            return Command::FAILURE;
        }

        $this->em->persist($user);
        $this->em->flush();

        $io->success(sprintf('%s est maintenant bibliothécaire (%s).', $email, $existe ? 'compte existant promu' : 'nouveau compte'));

        return Command::SUCCESS;
    }
}
