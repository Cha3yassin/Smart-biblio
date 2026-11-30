<?php

namespace App\Entity;

use App\Repository\ConversationMessageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Un message de la conversation entre un adhérent et l'assistant. */
#[ORM\Entity(repositoryClass: ConversationMessageRepository::class)]
#[ORM\Index(fields: ['adherent', 'creeLe'])]
class ConversationMessage
{
    public const ADHERENT = 'adherent';
    public const ASSISTANT = 'assistant';
    /** Réponse écrite par un bibliothécaire (mode « Parler au bibliothécaire »). */
    public const BIBLIOTHECAIRE = 'bibliothecaire';
    /** Note de service dans le fil (« Demande transmise au bibliothécaire »…). */
    public const SYSTEME = 'systeme';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $adherent;

    #[ORM\ManyToOne(inversedBy: 'messages')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Conversation $conversation;

    #[ORM\Column(length: 20)]
    private string $auteur;

    /** Le bibliothécaire qui a écrit ce message (null pour l'adhérent, l'assistant ou une note de service). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $ecritPar = null;

    #[ORM\Column(type: Types::TEXT)]
    private string $contenu;

    /** Outils consultés par l'assistant pour répondre. */
    #[ORM\Column(type: Types::JSON)]
    private array $outils = [];

    /** llm, ou repli si le modèle n'a pas répondu. */
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $source = null;

    #[ORM\Column]
    private int $dureeMs = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    public function __construct(Conversation $conversation, string $auteur, string $contenu, \DateTimeImmutable $creeLe)
    {
        $this->conversation = $conversation;
        $this->adherent = $conversation->getAdherent();
        $this->auteur = $auteur;
        $this->contenu = $contenu;
        $this->creeLe = $creeLe;
    }

    public function getConversation(): Conversation
    {
        return $this->conversation;
    }

    /** @param list<string> $outils */
    public function decrireReponse(array $outils, string $source, int $dureeMs): void
    {
        $this->outils = $outils;
        $this->source = $source;
        $this->dureeMs = $dureeMs;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAdherent(): User
    {
        return $this->adherent;
    }

    public function getAuteur(): string
    {
        return $this->auteur;
    }

    public function isDeLAssistant(): bool
    {
        return self::ASSISTANT === $this->auteur;
    }

    public function isDeLAdherent(): bool
    {
        return self::ADHERENT === $this->auteur;
    }

    public function isDuBibliothecaire(): bool
    {
        return self::BIBLIOTHECAIRE === $this->auteur;
    }

    public function isSysteme(): bool
    {
        return self::SYSTEME === $this->auteur;
    }

    public function getEcritPar(): ?User
    {
        return $this->ecritPar;
    }

    public function setEcritPar(?User $ecritPar): static
    {
        $this->ecritPar = $ecritPar;

        return $this;
    }

    public function getContenu(): string
    {
        return $this->contenu;
    }

    public function getOutils(): array
    {
        return $this->outils;
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    public function getDureeMs(): int
    {
        return $this->dureeMs;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
