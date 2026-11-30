<?php

namespace App\Repository;

use App\Entity\AgentRun;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AgentRun>
 */
class AgentRunRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AgentRun::class);
    }

    /**
     * @return AgentRun[]
     */
    public function findDerniers(int $nombre = 10): array
    {
        return $this->createQueryBuilder('r')
            ->orderBy('r.id', 'DESC')
            ->setMaxResults($nombre)
            ->getQuery()
            ->getResult();
    }

    /**
     * Une exécution peut rester bloquée si le worker s'arrête brutalement (crash, cache vidé...).
     * Au-delà de ces délais, on la considère abandonnée pour qu'elle ne bloque plus l'agent.
     *
     * @return int nombre d'exécutions marquées abandonnées
     */
    public function abandonnerLesRunsBloques(\DateTimeImmutable $maintenant, int $attenteMaxMinutes = 10, int $executionMaxMinutes = 30): int
    {
        $bloques = $this->createQueryBuilder('r')
            ->andWhere('(r.statut = :attente AND r.creeLe < :limiteAttente) OR (r.statut = :cours AND r.debut < :limiteCours)')
            ->setParameter('attente', AgentRun::EN_ATTENTE)
            ->setParameter('cours', AgentRun::EN_COURS)
            ->setParameter('limiteAttente', $maintenant->modify(sprintf('-%d minutes', $attenteMaxMinutes)))
            ->setParameter('limiteCours', $maintenant->modify(sprintf('-%d minutes', $executionMaxMinutes)))
            ->getQuery()
            ->getResult();

        foreach ($bloques as $run) {
            $run->echouer($maintenant, AgentRun::EN_ATTENTE === $run->getStatut()
                ? sprintf('Abandonnée : pas prise en charge en %d minutes (worker arrêté ?).', $attenteMaxMinutes)
                : sprintf('Abandonnée : pas terminée en %d minutes (worker interrompu ?).', $executionMaxMinutes));
        }
        $this->getEntityManager()->flush();

        return \count($bloques);
    }

    public function existeUnRunActif(): bool
    {
        return null !== $this->createQueryBuilder('r')
            ->select('r.id')
            ->andWhere('r.statut IN (:actifs)')
            ->setParameter('actifs', [AgentRun::EN_ATTENTE, AgentRun::EN_COURS])
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
