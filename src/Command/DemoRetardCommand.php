<?php

namespace App\Command;

use App\Entity\Emprunt;
use App\Repository\LivreRepository;
use App\Repository\UserRepository;
use App\Service\EmpruntService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Outil de démonstration : crée un emprunt antidaté pour tester l'agent sans attendre 15 jours.
 * Il ne contourne pas la disponibilité : il choisit un livre qui a un exemplaire libre.
 */
#[AsCommand(name: 'app:demo:retard', description: 'Crée un emprunt de test en retard (ou proche de l\'échéance) pour un adhérent.')]
final class DemoRetardCommand
{
    public function __construct(
        private UserRepository $users,
        private LivreRepository $livres,
        private EmpruntService $empruntService,
        private EntityManagerInterface $em,
        private ClockInterface $clock,
        #[Autowire(param: 'app.emprunt.duree_jours')]
        private int $dureeJours,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Email de l\'adhérent')] string $email,
        #[Option('Jours de retard (négatif = jours avant l\'échéance, ex. -1)')] int $jours = 5,
    ): int {
        $adherent = $this->users->findOneBy(['email' => $email]);
        if (null === $adherent) {
            $io->error(sprintf('Aucun compte avec l\'email %s.', $email));

            return Command::FAILURE;
        }

        $livre = null;
        foreach ($this->livres->findBy([], ['titre' => 'ASC']) as $candidat) {
            if ($this->empruntService->estDisponible($candidat)) {
                $livre = $candidat;
                break;
            }
        }
        if (null === $livre) {
            $io->error('Aucun livre disponible.');

            return Command::FAILURE;
        }

        $aujourdhui = $this->clock->now()->setTime(0, 0);
        $prevu = $aujourdhui->modify(sprintf('%+d days', -$jours));
        $emprunt = (new Emprunt())
            ->setLivre($livre)
            ->setAdherent($adherent)
            ->setDateEmprunt($prevu->modify(sprintf('-%d days', $this->dureeJours)))
            ->setDateRetourPrevue($prevu);
        $this->em->persist($emprunt);
        $this->em->flush();

        $io->success(sprintf(
            'Emprunt créé : « %s » pour %s, emprunté le %s, retour prévu le %s (%s).',
            $livre->getTitre(),
            $adherent->getNomComplet(),
            $emprunt->getDateEmprunt()->format('d/m/Y'),
            $prevu->format('d/m/Y'),
            $jours > 0 ? $jours.' jour(s) de retard' : (0 === $jours ? 'échéance aujourd\'hui' : -$jours.' jour(s) avant l\'échéance'),
        ));
        if (!$adherent->hasConsentementRelances()) {
            $io->note('Cet adhérent n\'a pas accepté les relances : l\'agent n\'aura pas le droit de le contacter (il pourra seulement attendre ou signaler le cas).');
        }

        return Command::SUCCESS;
    }
}
