<?php

namespace App\Repository;

use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Emprunt>
 */
class EmpruntRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Emprunt::class);
    }

    /** Nombre d'exemplaires de ce livre actuellement sortis (pas encore rendus). */
    public function countEnCoursPourLivre(Livre $livre): int
    {
        return (int) $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->andWhere('e.livre = :livre')
            ->andWhere('e.dateRetourReelle IS NULL')
            ->setParameter('livre', $livre)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Nombre d'emprunts en cours pour cet adhérent. */
    public function countEnCoursPourAdherent(User $adherent): int
    {
        return (int) $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->andWhere('e.adherent = :adherent')
            ->andWhere('e.dateRetourReelle IS NULL')
            ->setParameter('adherent', $adherent)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countEnCours(): int
    {
        return (int) $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->andWhere('e.dateRetourReelle IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Emprunts non rendus dont la date de retour prévue est passée.
     *
     * @return Emprunt[]
     */
    public function findEnRetard(\DateTimeImmutable $aujourdhui): array
    {
        return $this->createQueryBuilder('e')
            ->addSelect('l', 'a')
            ->join('e.livre', 'l')
            ->join('e.adherent', 'a')
            ->andWhere('e.dateRetourReelle IS NULL')
            ->andWhere('e.dateRetourPrevue < :aujourdhui')
            ->setParameter('aujourdhui', $aujourdhui->setTime(0, 0))
            ->orderBy('e.dateRetourPrevue', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Emprunts non rendus dont l'échéance tombe entre aujourd'hui et aujourd'hui + $jours (inclus).
     * Sert aux rappels « votre livre est à rendre bientôt ».
     *
     * @return Emprunt[]
     */
    public function findEcheancesProches(\DateTimeImmutable $aujourdhui, int $jours): array
    {
        $debut = $aujourdhui->setTime(0, 0);

        return $this->createQueryBuilder('e')
            ->addSelect('l', 'a')
            ->join('e.livre', 'l')
            ->join('e.adherent', 'a')
            ->andWhere('e.dateRetourReelle IS NULL')
            ->andWhere('e.dateRetourPrevue BETWEEN :debut AND :fin')
            ->setParameter('debut', $debut)
            ->setParameter('fin', $debut->modify(sprintf('+%d days', $jours)))
            ->orderBy('e.dateRetourPrevue', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Historique complet d'un adhérent, du plus récent au plus ancien.
     *
     * @return Emprunt[]
     */
    public function findHistoriqueAdherent(User $adherent): array
    {
        return $this->createQueryBuilder('e')
            ->addSelect('l')
            ->join('e.livre', 'l')
            ->andWhere('e.adherent = :adherent')
            ->setParameter('adherent', $adherent)
            ->orderBy('e.dateEmprunt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Emprunt[]
     */
    public function findAllAvecDetails(): array
    {
        return $this->createQueryBuilder('e')
            ->addSelect('l', 'a')
            ->join('e.livre', 'l')
            ->join('e.adherent', 'a')
            ->orderBy('e.dateEmprunt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Emprunts d'un onglet (tous, en-cours, en-retard, rendus), avec une recherche sur le livre ou l'adhérent.
     * Les emprunts à suivre d'abord : retour prévu le plus ancien en premier ; les rendus, les plus récents d'abord.
     *
     * @return Emprunt[]
     */
    public function findPourListe(string $onglet, ?string $recherche, \DateTimeImmutable $aujourdhui): array
    {
        $qb = $this->createQueryBuilder('e')
            ->addSelect('l', 'a')
            ->join('e.livre', 'l')
            ->join('e.adherent', 'a');

        match ($onglet) {
            'en-cours' => $qb->andWhere('e.dateRetourReelle IS NULL')->orderBy('e.dateRetourPrevue', 'ASC'),
            'en-retard' => $qb->andWhere('e.dateRetourReelle IS NULL')->andWhere('e.dateRetourPrevue < :aujourdhui')
                ->setParameter('aujourdhui', $aujourdhui->setTime(0, 0))->orderBy('e.dateRetourPrevue', 'ASC'),
            'rendus' => $qb->andWhere('e.dateRetourReelle IS NOT NULL')->orderBy('e.dateRetourReelle', 'DESC'),
            default => $qb->orderBy('e.dateEmprunt', 'DESC'),
        };
        $qb->addOrderBy('e.id', 'DESC');

        if ($recherche = trim((string) $recherche)) {
            $qb->andWhere("LOWER(l.titre) LIKE :q OR LOWER(CONCAT(a.prenom, ' ', a.nom)) LIKE :q OR LOWER(a.email) LIKE :q")
                ->setParameter('q', '%'.mb_strtolower(addcslashes($recherche, '%_')).'%');
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Nombre d'emprunts par onglet, pour les compteurs.
     *
     * @return array{tous: int, en-cours: int, en-retard: int, rendus: int}
     */
    public function compterParOnglet(\DateTimeImmutable $aujourdhui): array
    {
        $r = $this->createQueryBuilder('e')
            ->select('COUNT(e.id) AS tous')
            ->addSelect('SUM(CASE WHEN e.dateRetourReelle IS NULL THEN 1 ELSE 0 END) AS enCours')
            ->addSelect('SUM(CASE WHEN e.dateRetourReelle IS NULL AND e.dateRetourPrevue < :aujourdhui THEN 1 ELSE 0 END) AS enRetard')
            ->setParameter('aujourdhui', $aujourdhui->setTime(0, 0))
            ->getQuery()
            ->getSingleResult();

        return [
            'tous' => (int) $r['tous'],
            'en-cours' => (int) $r['enCours'],
            'en-retard' => (int) $r['enRetard'],
            'rendus' => (int) $r['tous'] - (int) $r['enCours'],
        ];
    }
}
