<?php

namespace App\Entity;

use App\Repository\AgentMemoryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un souvenir de l'agent sur un adhérent (« a déjà 2 retards », « a demandé quand rendre son livre »).
 * Relu à chaque décision et à chaque conversation.
 */
#[ORM\Entity(repositoryClass: AgentMemoryRepository::class)]
#[ORM\Index(fields: ['adherent', 'creeLe'])]
class AgentMemory
{
    public const FAIT = 'fait';                // observation retenue par l'agent
    public const DECISION = 'decision';        // résumé d'une décision de l'agent (relance, attente ou signalement)
    public const INTERACTION = 'interaction';  // échange avec l'assistant

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $adherent;

    #[ORM\Column(length: 20)]
    private string $type;

    #[ORM\Column(length: 300)]
    private string $contenu;

    /** llm : formulé par le modèle (après validation) ; systeme : écrit par l'application. */
    #[ORM\Column(length: 10)]
    private string $source;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    public function __construct(User $adherent, string $type, string $contenu, string $source, \DateTimeImmutable $creeLe)
    {
        $this->adherent = $adherent;
        $this->type = $type;
        $this->contenu = mb_substr($contenu, 0, 300);
        $this->source = $source;
        $this->creeLe = $creeLe;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAdherent(): User
    {
        return $this->adherent;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getContenu(): string
    {
        return $this->contenu;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
