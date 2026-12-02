<?php

namespace App\AI\Tools;

use App\AI\Agent\AgentContext;
use App\Entity\DemandeEmprunt;
use App\Entity\Emprunt;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Bibliothécaire seulement : l'activité de la bibliothèque en un appel —
 * chiffres clés, demandes en attente, livres les plus empruntés, ou qui détient un livre donné.
 */
final class ActiviteBibliothequeTool implements AgentToolInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private ClockInterface $clock,
    ) {
    }

    public function nom(): string
    {
        return 'activite_bibliotheque';
    }

    public function description(): string
    {
        return 'Activité de la bibliothèque. sujet « chiffres » : nombres d\'adhérents, d\'emprunts en cours et en retard, de demandes en attente ; « demandes » : les demandes d\'emprunt en attente ; « plus_empruntes » : les 10 livres les plus empruntés ; « detenteurs » (avec titre) : qui a emprunté ce livre en ce moment.';
    }

    public function parametres(): array
    {
        return [
            'sujet' => ['type' => 'string', 'enum' => ['chiffres', 'demandes', 'plus_empruntes', 'detenteurs']],
            'titre' => ['type' => 'string', 'description' => 'Titre du livre (seulement pour « detenteurs »)'],
        ];
    }

    public function taches(): array
    {
        return [AgentContext::BIBLIOTHECAIRE];
    }

    public function executer(AgentContext $contexte, array $arguments): array
    {
        $aujourdhui = $this->clock->now()->setTime(0, 0);

        return match ($arguments['sujet'] ?? 'chiffres') {
            'demandes' => [
                'demandes_en_attente' => array_map(fn (DemandeEmprunt $d) => [
                    'adherent' => $d->getAdherent()->getNomComplet(),
                    'livre' => $d->getLivre()->getTitre(),
                    'demande_le' => $d->getCreeLe()->format('d/m/Y H:i'),
                    'message' => $d->getMessage(),
                ], $this->em->getRepository(DemandeEmprunt::class)->findBy(['statut' => DemandeEmprunt::EN_ATTENTE], ['creeLe' => 'ASC'], 30)),
            ],
            'plus_empruntes' => [
                'livres' => array_map(fn ($r) => ['titre' => $r['titre'], 'emprunts' => (int) $r['n']], $this->em->createQuery(
                    'SELECT l.titre AS titre, COUNT(e.id) AS n FROM App\Entity\Emprunt e JOIN e.livre l GROUP BY l.id ORDER BY n DESC, l.titre ASC'
                )->setMaxResults(10)->getArrayResult()),
            ],
            'detenteurs' => $this->detenteurs(mb_substr(trim((string) ($arguments['titre'] ?? '')), 0, 100), $aujourdhui),
            default => [
                'adherents' => (int) $this->em->createQuery("SELECT COUNT(u.id) FROM App\Entity\User u WHERE u.roles NOT LIKE '%ROLE_ADMIN%'")->getSingleScalarResult(),
                'emprunts_en_cours' => (int) $this->em->createQuery('SELECT COUNT(e.id) FROM App\Entity\Emprunt e WHERE e.dateRetourReelle IS NULL')->getSingleScalarResult(),
                'emprunts_en_retard' => (int) $this->em->createQuery('SELECT COUNT(e.id) FROM App\Entity\Emprunt e WHERE e.dateRetourReelle IS NULL AND e.dateRetourPrevue < :a')->setParameter('a', $aujourdhui)->getSingleScalarResult(),
                'demandes_en_attente' => (int) $this->em->createQuery('SELECT COUNT(d.id) FROM App\Entity\DemandeEmprunt d WHERE d.statut = :s')->setParameter('s', DemandeEmprunt::EN_ATTENTE)->getSingleScalarResult(),
            ],
        };
    }

    private function detenteurs(string $titre, \DateTimeImmutable $aujourdhui): array
    {
        if (mb_strlen($titre) < 2) {
            throw new \InvalidArgumentException('Donne au moins 2 caractères du titre.');
        }
        $emprunts = $this->em->createQueryBuilder()
            ->select('e', 'l', 'a')
            ->from(Emprunt::class, 'e')
            ->join('e.livre', 'l')
            ->join('e.adherent', 'a')
            ->andWhere('e.dateRetourReelle IS NULL')
            ->andWhere('LOWER(l.titre) LIKE :t')
            ->setParameter('t', '%'.mb_strtolower(addcslashes($titre, '%_')).'%')
            ->getQuery()
            ->getResult();

        return [
            'titre_recherche' => $titre,
            'emprunts_en_cours' => array_map(fn (Emprunt $e) => [
                'livre' => $e->getLivre()->getTitre(),
                'adherent' => $e->getAdherent()->getNomComplet(),
                'email' => $e->getAdherent()->getEmail(),
                'retour_prevu' => $e->getDateRetourPrevue()->format('d/m/Y'),
                'jours_de_retard' => max(0, $e->getJoursDeRetard($aujourdhui)),
            ], $emprunts),
        ];
    }
}
