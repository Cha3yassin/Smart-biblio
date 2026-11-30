<?php

namespace App\Repository;

use App\Entity\AgentMemory;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AgentMemory>
 */
class AgentMemoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AgentMemory::class);
    }

    /**
     * @return AgentMemory[] du plus récent au plus ancien
     */
    public function findRecents(User $adherent, int $limite = 8): array
    {
        return $this->findBy(['adherent' => $adherent], ['creeLe' => 'DESC', 'id' => 'DESC'], $limite);
    }
}
