<?php

namespace App\Service;

use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\User;
use App\Exception\EmpruntImpossibleException;
use App\Repository\EmpruntRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class EmpruntService
{
    public function __construct(
        private EntityManagerInterface $em,
        private EmpruntRepository $emprunts,
        private ClockInterface $clock,
        #[Autowire(param: 'app.emprunt.max_par_adherent')]
        private int $maxParAdherent,
        #[Autowire(param: 'app.emprunt.duree_jours')]
        private int $dureeJours,
    ) {
    }

    /** Nombre d'exemplaires de ce livre encore disponibles en rayon. */
    public function exemplairesDisponibles(Livre $livre): int
    {
        return max(0, $livre->getNbExemplaires() - $this->emprunts->countEnCoursPourLivre($livre));
    }

    public function estDisponible(Livre $livre): bool
    {
        return $this->exemplairesDisponibles($livre) > 0;
    }

    /**
     * Crée et enregistre un emprunt après avoir vérifié les règles.
     *
     * @throws EmpruntImpossibleException
     */
    public function emprunter(Livre $livre, User $adherent): Emprunt
    {
        if (!$this->estDisponible($livre)) {
            throw new EmpruntImpossibleException(sprintf('Aucun exemplaire de « %s » n\'est disponible.', $livre->getTitre()));
        }

        if ($this->emprunts->countEnCoursPourAdherent($adherent) >= $this->maxParAdherent) {
            throw new EmpruntImpossibleException(sprintf('%s %s a déjà %d emprunts en cours (maximum autorisé).', $adherent->getPrenom(), $adherent->getNom(), $this->maxParAdherent));
        }

        $aujourdhui = $this->aujourdhui();
        $emprunt = (new Emprunt())
            ->setLivre($livre)
            ->setAdherent($adherent)
            ->setDateEmprunt($aujourdhui)
            ->setDateRetourPrevue($aujourdhui->modify(sprintf('+%d days', $this->dureeJours)));

        $this->em->persist($emprunt);
        $this->em->flush();

        return $emprunt;
    }

    /**
     * Enregistre le retour du livre à la date du jour.
     *
     * @throws EmpruntImpossibleException
     */
    public function retourner(Emprunt $emprunt): void
    {
        if (!$emprunt->isEnCours()) {
            throw new EmpruntImpossibleException('Ce livre a déjà été rendu.');
        }

        $emprunt->setDateRetourReelle($this->aujourdhui());
        $this->em->flush();
    }

    /**
     * @return Emprunt[]
     */
    public function enRetard(): array
    {
        return $this->emprunts->findEnRetard($this->aujourdhui());
    }

    private function aujourdhui(): \DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }
}
