<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /** Nombre d'adhérents (comptes qui ne sont pas bibliothécaires). */
    public function countAdherents(): int
    {
        return (int) $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->andWhere('u.roles NOT LIKE :admin')
            ->setParameter('admin', '%ROLE_ADMIN%')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Adhérents (hors bibliothécaires) avec leurs compteurs d'emprunts, en une seule requête.
     * Recherche facultative sur le nom, le prénom ou l'email.
     *
     * @return list<array{adherent: User, enCours: int, enRetard: int, total: int}>
     */
    public function findAdherentsAvecStats(\DateTimeImmutable $aujourdhui, ?string $recherche = null): array
    {
        $qb = $this->createQueryBuilder('u')
            ->select('u AS adherent')
            ->addSelect('COUNT(e.id) AS total')
            ->addSelect('SUM(CASE WHEN e.id IS NOT NULL AND e.dateRetourReelle IS NULL THEN 1 ELSE 0 END) AS enCours')
            ->addSelect('SUM(CASE WHEN e.dateRetourReelle IS NULL AND e.dateRetourPrevue < :aujourdhui THEN 1 ELSE 0 END) AS enRetard')
            ->leftJoin('u.emprunts', 'e')
            ->andWhere('u.roles NOT LIKE :admin')
            ->setParameter('admin', '%ROLE_ADMIN%')
            ->setParameter('aujourdhui', $aujourdhui->setTime(0, 0))
            ->groupBy('u.id')
            ->orderBy('u.nom', 'ASC')
            ->addOrderBy('u.prenom', 'ASC');

        if ($recherche = trim((string) $recherche)) {
            $qb->andWhere('LOWER(u.nom) LIKE :q OR LOWER(u.prenom) LIKE :q OR LOWER(u.email) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower(addcslashes($recherche, '%_')).'%');
        }

        return array_map(static fn (array $ligne) => [
            'adherent' => $ligne['adherent'],
            'enCours' => (int) $ligne['enCours'],
            'enRetard' => (int) $ligne['enRetard'],
            'total' => (int) $ligne['total'],
        ], $qb->getQuery()->getResult());
    }
}
