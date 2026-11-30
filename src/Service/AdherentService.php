<?php

namespace App\Service;

use App\Entity\User;
use App\Exception\AdherentException;
use App\Repository\EmpruntRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Opérations du bibliothécaire sur les comptes adhérents. */
class AdherentService
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $hasher,
        private EmpruntRepository $emprunts,
    ) {
    }

    /** Crée un compte adhérent (ROLE_USER) avec un mot de passe initial choisi au comptoir. */
    public function creer(User $adherent, string $motDePasse): void
    {
        $adherent->setRoles([]);
        $adherent->setPassword($this->hasher->hashPassword($adherent, $motDePasse));

        $this->em->persist($adherent);
        $this->em->flush();
    }

    /**
     * Supprime un adhérent qui n'a jamais emprunté.
     * Avec un historique, on refuse : les emprunts passés doivent rester traçables.
     *
     * @throws AdherentException
     */
    public function supprimer(User $adherent): void
    {
        if (\in_array('ROLE_ADMIN', $adherent->getRoles(), true)) {
            throw new AdherentException('Un compte bibliothécaire ne peut pas être supprimé ici.');
        }

        // On interroge la base plutôt que la collection en mémoire, qui peut ne pas être à jour.
        if ($this->emprunts->count(['adherent' => $adherent]) > 0) {
            throw new AdherentException(sprintf('%s a un historique d\'emprunts : son compte ne peut pas être supprimé.', $adherent->getNomComplet()));
        }

        $this->em->remove($adherent);
        $this->em->flush();
    }
}
