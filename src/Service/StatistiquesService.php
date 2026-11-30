<?php

namespace App\Service;

use App\Entity\Categorie;
use App\Entity\Emprunt;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/** Données agrégées pour le tableau de bord. */
class StatistiquesService
{
    private const MOIS = ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'];

    public function __construct(
        private EntityManagerInterface $em,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Emprunts et retours sur les $nbMois derniers mois (mois courant inclus).
     *
     * @return array{labels: string[], emprunts: int[], retours: int[]}
     */
    public function empruntsParMois(int $nbMois = 6): array
    {
        $debut = $this->clock->now()->modify('first day of this month')->setTime(0, 0)->modify(sprintf('-%d months', $nbMois - 1));

        $cles = [];
        for ($i = 0; $i < $nbMois; ++$i) {
            $mois = $debut->modify("+$i months");
            $cles[$mois->format('Y-m')] = self::MOIS[(int) $mois->format('n') - 1];
        }
        $emprunts = array_fill_keys(array_keys($cles), 0);
        $retours = $emprunts;

        /** @var Emprunt[] $liste */
        $liste = $this->em->createQueryBuilder()
            ->select('e')->from(Emprunt::class, 'e')
            ->where('e.dateEmprunt >= :debut OR e.dateRetourReelle >= :debut')
            ->setParameter('debut', $debut)
            ->getQuery()->getResult();

        foreach ($liste as $e) {
            $k = $e->getDateEmprunt()->format('Y-m');
            if (isset($emprunts[$k])) {
                ++$emprunts[$k];
            }
            $k = $e->getDateRetourReelle()?->format('Y-m');
            if (null !== $k && isset($retours[$k])) {
                ++$retours[$k];
            }
        }

        return [
            'labels' => array_values($cles),
            'emprunts' => array_values($emprunts),
            'retours' => array_values($retours),
        ];
    }

    /**
     * Nombre de livres (titres) et d'exemplaires par catégorie.
     *
     * @return array{labels: string[], livres: int[], exemplaires: int[]}
     */
    public function livresParCategorie(): array
    {
        $lignes = $this->em->createQueryBuilder()
            ->select('c.designation AS nom', 'COUNT(l.id) AS livres', 'COALESCE(SUM(l.nbExemplaires), 0) AS exemplaires')
            ->from(Categorie::class, 'c')
            ->leftJoin('c.livres', 'l')
            ->groupBy('c.id')
            ->orderBy('c.designation', 'ASC')
            ->getQuery()->getArrayResult();

        return [
            'labels' => array_column($lignes, 'nom'),
            'livres' => array_map('intval', array_column($lignes, 'livres')),
            'exemplaires' => array_map('intval', array_column($lignes, 'exemplaires')),
        ];
    }
}
