<?php

namespace App\Entity;

use App\Repository\AgentSuiviRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un suivi planifié : « revoir cet emprunt à partir de telle date ».
 * Tant que la date n'est pas atteinte, l'agent ne retraite pas l'emprunt ; ensuite il le reprend tout seul.
 */
#[ORM\Entity(repositoryClass: AgentSuiviRepository::class)]
#[ORM\Index(fields: ['emprunt', 'traite'])]
class AgentSuivi
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Emprunt $emprunt;

    /** Décision qui a créé ce suivi. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?AgentDecision $decision;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $prevuLe;

    #[ORM\Column(length: 255)]
    private string $raison;

    /** llm : proposé par le modèle ; regle : posé automatiquement par les règles PHP. */
    #[ORM\Column(length: 10)]
    private string $source;

    #[ORM\Column]
    private bool $traite = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    public function __construct(Emprunt $emprunt, ?AgentDecision $decision, \DateTimeImmutable $prevuLe, string $raison, string $source, \DateTimeImmutable $creeLe)
    {
        $this->emprunt = $emprunt;
        $this->decision = $decision;
        $this->prevuLe = $prevuLe->setTime(0, 0);
        $this->raison = $raison;
        $this->source = $source;
        $this->creeLe = $creeLe;
    }

    public function marquerTraite(): void
    {
        $this->traite = true;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmprunt(): Emprunt
    {
        return $this->emprunt;
    }

    public function getDecision(): ?AgentDecision
    {
        return $this->decision;
    }

    public function getPrevuLe(): \DateTimeImmutable
    {
        return $this->prevuLe;
    }

    public function getRaison(): string
    {
        return $this->raison;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function isTraite(): bool
    {
        return $this->traite;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
