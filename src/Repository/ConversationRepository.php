<?php

namespace App\Repository;

use App\Entity\Conversation;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Conversation>
 */
class ConversationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Conversation::class);
    }

    /**
     * Les discussions de l'adhérent, la plus récemment active en premier.
     *
     * @return Conversation[]
     */
    public function findPourAdherent(User $adherent, int $limite = 40): array
    {
        return $this->findBy(['adherent' => $adherent], ['majLe' => 'DESC', 'id' => 'DESC'], $limite);
    }

    /**
     * Boîte de réception du bibliothécaire : les discussions où un adhérent a demandé à lui parler.
     * Celles qui attendent une réponse d'abord, puis les plus récentes.
     *
     * @return Conversation[]
     */
    public function findPourBibliothecaire(int $limite = 100): array
    {
        return $this->createQueryBuilder('c')
            ->addSelect('a')
            ->join('c.adherent', 'a')
            ->andWhere('c.avecBibliothecaire = true OR c.attenteBibliothecaire = true')
            ->orderBy('c.attenteBibliothecaire', 'DESC')
            ->addOrderBy('c.majLe', 'DESC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getResult();
    }

    /** Nombre de discussions qui attendent une réponse du bibliothécaire (sa notification). */
    public function compterEnAttente(): int
    {
        return $this->count(['attenteBibliothecaire' => true]);
    }

    /** Nombre de discussions où le bibliothécaire a répondu sans que l'adhérent l'ait encore lu. */
    public function compterReponsesNonLues(User $adherent): int
    {
        return $this->count(['adherent' => $adherent, 'reponseNonLue' => true]);
    }
}
