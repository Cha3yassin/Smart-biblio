<?php

namespace App\AI\Tools;

use App\AI\Agent\AgentContext;
use App\Entity\Emprunt;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/** Bibliothécaire seulement : les emprunts de toute la bibliothèque (en cours, en retard, ou à rendre bientôt). */
final class EmpruntsBibliothequeTool implements AgentToolInterface
{
    private const MAX = 40;

    public function __construct(
        private EntityManagerInterface $em,
        private ClockInterface $clock,
    ) {
    }

    public function nom(): string
    {
        return 'emprunts_bibliotheque';
    }

    public function description(): string
    {
        return 'Emprunts de TOUS les adhérents : filtre « en_retard » (livres en retard), « echeance_proche » (à rendre sous 2 jours) ou « en_cours » (tous les emprunts non rendus). Donne l\'adhérent, son e-mail, le livre, la date de retour et le retard.';
    }

    public function parametres(): array
    {
        return ['filtre' => ['type' => 'string', 'enum' => ['en_retard', 'echeance_proche', 'en_cours'], 'description' => 'Quels emprunts lister']];
    }

    public function taches(): array
    {
        return [AgentContext::BIBLIOTHECAIRE];
    }

    public function executer(AgentContext $contexte, array $arguments): array
    {
        $filtre = \in_array($arguments['filtre'] ?? null, ['en_retard', 'echeance_proche', 'en_cours'], true) ? $arguments['filtre'] : 'en_cours';
        $aujourdhui = $this->clock->now()->setTime(0, 0);

        $qb = $this->em->createQueryBuilder()
            ->select('e', 'l', 'a')
            ->from(Emprunt::class, 'e')
            ->join('e.livre', 'l')
            ->join('e.adherent', 'a')
            ->andWhere('e.dateRetourReelle IS NULL')
            ->orderBy('e.dateRetourPrevue', 'ASC');
        if ('en_retard' === $filtre) {
            $qb->andWhere('e.dateRetourPrevue < :auj')->setParameter('auj', $aujourdhui);
        } elseif ('echeance_proche' === $filtre) {
            $qb->andWhere('e.dateRetourPrevue BETWEEN :auj AND :fin')->setParameter('auj', $aujourdhui)->setParameter('fin', $aujourdhui->modify('+2 days'));
        }
        $emprunts = $qb->getQuery()->getResult();

        return [
            'filtre' => $filtre,
            'nombre' => \count($emprunts),
            'emprunts' => array_map(fn (Emprunt $e) => [
                'adherent' => $e->getAdherent()->getNomComplet(),
                'email' => $e->getAdherent()->getEmail(),
                'livre' => $e->getLivre()->getTitre(),
                'retour_prevu' => $e->getDateRetourPrevue()->format('d/m/Y'),
                'jours_de_retard' => max(0, $e->getJoursDeRetard($aujourdhui)),
            ], \array_slice($emprunts, 0, self::MAX)),
        ];
    }
}
