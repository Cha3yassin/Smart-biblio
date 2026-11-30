<?php

namespace App\Repository;

use App\Entity\AgentSuivi;
use App\Entity\Emprunt;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AgentSuivi>
 */
class AgentSuiviRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AgentSuivi::class);
    }

    /** Suivi non traité le plus récent pour cet emprunt (s'il y en a un). */
    public function enAttentePour(Emprunt $emprunt): ?AgentSuivi
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.emprunt = :e')
            ->andWhere('s.traite = false')
            ->setParameter('e', $emprunt)
            ->orderBy('s.prevuLe', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Suivis à venir (non traités), pour l'affichage.
     *
     * @return AgentSuivi[]
     */
    public function findAVenir(?User $adherent = null, int $limite = 20): array
    {
        $qb = $this->createQueryBuilder('s')
            ->addSelect('e', 'l', 'a')
            ->join('s.emprunt', 'e')
            ->join('e.livre', 'l')
            ->join('e.adherent', 'a')
            ->andWhere('s.traite = false')
            ->andWhere('e.dateRetourReelle IS NULL')
            ->orderBy('s.prevuLe', 'ASC')
            ->setMaxResults($limite);
        if ($adherent) {
            $qb->andWhere('e.adherent = :a')->setParameter('a', $adherent);
        }

        return $qb->getQuery()->getResult();
    }
}
