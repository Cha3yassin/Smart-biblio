<?php

namespace App\Tests;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Crée des comptes en base de test. À utiliser après static::createClient() ou bootKernel(). */
trait UtilisateursTrait
{
    public const MOT_DE_PASSE_TEST = 'motdepasse';

    /** @param string[] $roles */
    private function creerUtilisateur(array $roles = []): User
    {
        $container = static::getContainer();
        $user = (new User())
            ->setEmail(uniqid('u', true).'@test.local')
            ->setPrenom('Test')
            ->setNom('Utilisateur')
            ->setRoles($roles);
        $user->setPassword($container->get(UserPasswordHasherInterface::class)->hashPassword($user, self::MOT_DE_PASSE_TEST));

        $em = $container->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }
}
