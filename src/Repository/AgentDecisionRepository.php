<?php

namespace App\Repository;

use App\Entity\AgentDecision;
use App\Entity\Emprunt;
use App\Entity\User;
use App\Enum\ActionAgent;
use App\Enum\NiveauRelance;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Mémoire des relances : sert à l'anti-doublon et à donner au LLM l'historique des échanges.
 *
 * @extends ServiceEntityRepository<AgentDecision>
 */
class AgentDecisionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AgentDecision::class);
    }

    /**
     * Une relance ou un signalement a-t-il déjà été fait pour cet emprunt à ce niveau ?
     * Les simulations comptent aussi, pour qu'un test se comporte comme le vrai fonctionnement.
     */
    public function dejaTraite(Emprunt $emprunt, NiveauRelance $niveau): bool
    {
        return (int) $this->createQueryBuilder('d')
            ->select('COUNT(d.id)')
            ->andWhere('d.emprunt = :emprunt')
            ->andWhere('d.niveau = :niveau')
            ->andWhere('d.action IN (:actions)')
            ->setParameter('emprunt', $emprunt)
            ->setParameter('niveau', $niveau)
            ->setParameter('actions', [ActionAgent::Relancer, ActionAgent::Escalader])
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /** Date de la dernière relance envoyée (ou simulée) à cet adhérent, tous emprunts confondus. */
    public function derniereRelance(User $adherent): ?\DateTimeImmutable
    {
        $d = $this->createQueryBuilder('d')
            ->andWhere('d.adherent = :a')
            ->andWhere('d.action = :relancer')
            ->setParameter('a', $adherent)
            ->setParameter('relancer', ActionAgent::Relancer)
            ->orderBy('d.creeLe', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $d?->getCreeLe();
    }

    /**
     * @return AgentDecision[]
     */
    public function findPourAdherent(User $adherent, int $limite = 10): array
    {
        return $this->createQueryBuilder('d')
            ->addSelect('e', 'l')
            ->join('d.emprunt', 'e')
            ->join('e.livre', 'l')
            ->andWhere('d.adherent = :a')
            ->setParameter('a', $adherent)
            ->orderBy('d.creeLe', 'DESC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getResult();
    }

    /**
     * Décisions prises depuis une date, avec l'emprunt, le livre et l'adhérent (page de l'agent).
     *
     * @return AgentDecision[]
     */
    public function findDepuis(\DateTimeImmutable $depuis, \DateTimeImmutable $jusqua, int $limite = 200): array
    {
        return $this->createQueryBuilder('d')
            ->addSelect('e', 'l', 'a')
            ->join('d.emprunt', 'e')
            ->join('e.livre', 'l')
            ->join('d.adherent', 'a')
            ->andWhere('d.creeLe >= :depuis')
            ->andWhere('d.creeLe <= :jusqua')
            ->setParameter('depuis', $depuis)
            ->setParameter('jusqua', $jusqua)
            ->orderBy('d.creeLe', 'DESC')
            ->addOrderBy('d.id', 'DESC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getResult();
    }

    /**
     * La dernière décision de l'agent pour chacun de ces emprunts.
     *
     * @param Emprunt[] $emprunts
     *
     * @return array<int, AgentDecision> indexé par id d'emprunt (absent si l'agent ne l'a jamais examiné)
     */
    public function dernieresParEmprunt(array $emprunts): array
    {
        if (!$emprunts) {
            return [];
        }

        $parEmprunt = [];
        $decisions = $this->createQueryBuilder('d')
            ->andWhere('d.emprunt IN (:emprunts)')
            ->setParameter('emprunts', $emprunts)
            ->orderBy('d.creeLe', 'DESC')
            ->addOrderBy('d.id', 'DESC')
            ->getQuery()
            ->getResult();
        foreach ($decisions as $d) {
            $parEmprunt[$d->getEmprunt()->getId()] ??= $d;
        }

        return $parEmprunt;
    }

    /**
     * Cas signalés au bibliothécaire dont le livre n'est toujours pas rendu : sa liste « à traiter ».
     * Un seul signalement par emprunt (le plus récent).
     *
     * @return AgentDecision[]
     */
    public function findATraiter(int $limite = 20): array
    {
        $decisions = $this->createQueryBuilder('d')
            ->addSelect('e', 'l', 'a')
            ->join('d.emprunt', 'e')
            ->join('e.livre', 'l')
            ->join('d.adherent', 'a')
            ->andWhere('d.action = :escalader')
            ->andWhere('e.dateRetourReelle IS NULL')
            ->setParameter('escalader', ActionAgent::Escalader)
            ->orderBy('d.creeLe', 'DESC')
            ->addOrderBy('d.id', 'DESC')
            ->getQuery()
            ->getResult();

        $parEmprunt = [];
        foreach ($decisions as $d) {
            $parEmprunt[$d->getEmprunt()->getId()] ??= $d;
        }

        return \array_slice(array_values($parEmprunt), 0, $limite);
    }
}
