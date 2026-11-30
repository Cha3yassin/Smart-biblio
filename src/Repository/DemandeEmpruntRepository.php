<?php

namespace App\Repository;

use App\Entity\DemandeEmprunt;
use App\Entity\Livre;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DemandeEmprunt>
 */
class DemandeEmpruntRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DemandeEmprunt::class);
    }

    /**
     * Les demandes d'un statut (ou toutes), avec l'adhérent et le livre.
     * En attente : les plus anciennes d'abord (premier arrivé, premier servi) ; sinon les plus récentes d'abord.
     *
     * @return DemandeEmprunt[]
     */
    public function findPourBibliothecaire(?string $statut): array
    {
        $qb = $this->createQueryBuilder('d')
            ->addSelect('a', 'l')
            ->join('d.adherent', 'a')
            ->join('d.livre', 'l');
        if ($statut) {
            $qb->andWhere('d.statut = :statut')->setParameter('statut', $statut);
        }
        $qb->orderBy('d.creeLe', DemandeEmprunt::EN_ATTENTE === $statut ? 'ASC' : 'DESC')->addOrderBy('d.id', 'DESC');

        return $qb->getQuery()->getResult();
    }

    /** @return array<string, int> nombre de demandes par statut */
    public function compterParStatut(): array
    {
        $compte = [DemandeEmprunt::EN_ATTENTE => 0, DemandeEmprunt::ACCEPTEE => 0, DemandeEmprunt::REFUSEE => 0, DemandeEmprunt::ANNULEE => 0];
        foreach ($this->createQueryBuilder('d')->select('d.statut, COUNT(d.id) AS n')->groupBy('d.statut')->getQuery()->getArrayResult() as $ligne) {
            $compte[$ligne['statut']] = (int) $ligne['n'];
        }

        return $compte;
    }

    public function compterEnAttente(): int
    {
        return $this->count(['statut' => DemandeEmprunt::EN_ATTENTE]);
    }

    /** @return DemandeEmprunt[] les demandes de l'adhérent, les plus récentes d'abord */
    public function findPourAdherent(User $adherent): array
    {
        return $this->createQueryBuilder('d')
            ->addSelect('l')
            ->join('d.livre', 'l')
            ->andWhere('d.adherent = :a')
            ->setParameter('a', $adherent)
            ->orderBy('d.creeLe', 'DESC')
            ->addOrderBy('d.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function compterEnAttentePourAdherent(User $adherent): int
    {
        return $this->count(['adherent' => $adherent, 'statut' => DemandeEmprunt::EN_ATTENTE]);
    }

    public function findEnAttente(User $adherent, Livre $livre): ?DemandeEmprunt
    {
        return $this->findOneBy(['adherent' => $adherent, 'livre' => $livre, 'statut' => DemandeEmprunt::EN_ATTENTE]);
    }

    /** @return list<int> ids des livres pour lesquels l'adhérent a une demande en attente */
    public function livresEnAttente(User $adherent): array
    {
        return array_map('intval', array_column($this->createQueryBuilder('d')
            ->select('IDENTITY(d.livre) AS livre')
            ->andWhere('d.adherent = :a')
            ->andWhere('d.statut = :s')
            ->setParameter('a', $adherent)
            ->setParameter('s', DemandeEmprunt::EN_ATTENTE)
            ->getQuery()
            ->getArrayResult(), 'livre'));
    }

    /** Réponses (acceptées ou refusées) que l'adhérent n'a pas encore vues : sa pastille. */
    public function compterReponsesNonVues(User $adherent): int
    {
        return $this->count(['adherent' => $adherent, 'reponseVue' => false]);
    }

    public function marquerReponsesVues(User $adherent): void
    {
        $this->createQueryBuilder('d')
            ->update()
            ->set('d.reponseVue', 'true')
            ->andWhere('d.adherent = :a')
            ->andWhere('d.reponseVue = false')
            ->setParameter('a', $adherent)
            ->getQuery()
            ->execute();
    }
}
