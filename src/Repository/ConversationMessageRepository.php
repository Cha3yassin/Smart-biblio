<?php

namespace App\Repository;

use App\Entity\Conversation;
use App\Entity\ConversationMessage;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ConversationMessage>
 */
class ConversationMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ConversationMessage::class);
    }

    /**
     * Les derniers messages de l'adhérent, dans l'ordre chronologique.
     *
     * @return ConversationMessage[]
     */
    public function findDerniers(User $adherent, int $limite = 20): array
    {
        return array_reverse($this->findBy(['adherent' => $adherent], ['creeLe' => 'DESC', 'id' => 'DESC'], $limite));
    }

    /**
     * Les derniers messages d'une discussion, dans l'ordre chronologique.
     *
     * @return ConversationMessage[]
     */
    public function findDeLaConversation(Conversation $conversation, int $limite = 200): array
    {
        return array_reverse($this->findBy(['conversation' => $conversation], ['creeLe' => 'DESC', 'id' => 'DESC'], $limite));
    }

    /** Id du dernier message d'une discussion : la page compare cette valeur pour savoir s'il y a du nouveau. */
    public function dernierId(Conversation $conversation): int
    {
        return (int) $this->createQueryBuilder('m')
            ->select('MAX(m.id)')
            ->andWhere('m.conversation = :c')
            ->setParameter('c', $conversation)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Nombre de questions posées depuis une date (limite d'usage). */
    public function compterQuestionsDepuis(User $adherent, \DateTimeImmutable $depuis): int
    {
        return (int) $this->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->andWhere('m.adherent = :a')
            ->andWhere('m.auteur = :auteur')
            ->andWhere('m.creeLe >= :depuis')
            ->setParameter('a', $adherent)
            ->setParameter('auteur', ConversationMessage::ADHERENT)
            ->setParameter('depuis', $depuis)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
