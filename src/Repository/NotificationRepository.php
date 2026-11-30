<?php

namespace App\Repository;

use App\Entity\Notification;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    public function compterNonLues(): int
    {
        return $this->count(['lueLe' => null]);
    }

    /**
     * Les plus récentes d'abord (menu de la cloche, page des notifications).
     *
     * @return Notification[]
     */
    public function findRecentes(?int $limite = null): array
    {
        return $this->createQueryBuilder('n')
            ->addSelect('e', 'l', 'a')
            ->leftJoin('n.emprunt', 'e')
            ->leftJoin('e.livre', 'l')
            ->leftJoin('e.adherent', 'a')
            ->orderBy('n.creeLe', 'DESC')
            ->addOrderBy('n.id', 'DESC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getResult();
    }

    public function marquerToutesLues(\DateTimeImmutable $maintenant): int
    {
        return $this->createQueryBuilder('n')
            ->update()
            ->set('n.lueLe', ':maintenant')
            ->andWhere('n.lueLe IS NULL')
            ->setParameter('maintenant', $maintenant)
            ->getQuery()
            ->execute();
    }
}
