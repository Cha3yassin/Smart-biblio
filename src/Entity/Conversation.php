<?php

namespace App\Entity;

use App\Repository\ConversationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une discussion avec l'assistant (comme une conversation dans un chat d'IA classique).
 * Chaque ouverture de l'assistant en démarre une nouvelle ; les précédentes restent dans l'historique.
 */
#[ORM\Entity(repositoryClass: ConversationRepository::class)]
#[ORM\Index(fields: ['adherent', 'majLe'])]
class Conversation
{
    public const TITRE_MAX = 80;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $adherent;

    /** Titre affiché dans l'historique : la première question, raccourcie. */
    #[ORM\Column(length: self::TITRE_MAX)]
    private string $titre;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    /** Date du dernier message : l'historique est trié dessus. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $majLe;

    /** Mode « Parler au bibliothécaire » : les messages de l'adhérent vont au bibliothécaire, pas à l'IA. */
    #[ORM\Column(options: ['default' => false])]
    private bool $avecBibliothecaire = false;

    /** Un message de l'adhérent attend une réponse du bibliothécaire (notification côté bibliothécaire). */
    #[ORM\Column(options: ['default' => false])]
    private bool $attenteBibliothecaire = false;

    /** Le bibliothécaire a répondu et l'adhérent n'a pas encore ouvert la discussion (notification côté adhérent). */
    #[ORM\Column(options: ['default' => false])]
    private bool $reponseNonLue = false;

    /**
     * @var Collection<int, ConversationMessage>
     */
    #[ORM\OneToMany(targetEntity: ConversationMessage::class, mappedBy: 'conversation')]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $messages;

    public function __construct(User $adherent, string $premiereQuestion, \DateTimeImmutable $creeLe)
    {
        $this->adherent = $adherent;
        $this->titre = self::titreDepuis($premiereQuestion);
        $this->creeLe = $creeLe;
        $this->majLe = $creeLe;
        $this->messages = new ArrayCollection();
    }

    public static function titreDepuis(string $question): string
    {
        $titre = trim(preg_replace('/\s+/u', ' ', $question));

        return mb_strlen($titre) > self::TITRE_MAX - 1 ? rtrim(mb_substr($titre, 0, self::TITRE_MAX - 2)).'…' : $titre;
    }

    public function toucher(\DateTimeImmutable $maintenant): void
    {
        $this->majLe = $maintenant;
    }

    public function passerAuBibliothecaire(): void
    {
        $this->avecBibliothecaire = true;
        $this->attenteBibliothecaire = true;
    }

    public function revenirALAssistant(): void
    {
        $this->avecBibliothecaire = false;
        $this->attenteBibliothecaire = false;
    }

    public function marquerEnAttente(): void
    {
        $this->attenteBibliothecaire = true;
    }

    public function marquerRepondue(): void
    {
        $this->attenteBibliothecaire = false;
        $this->reponseNonLue = true;
    }

    public function marquerLueParAdherent(): void
    {
        $this->reponseNonLue = false;
    }

    public function isAvecBibliothecaire(): bool
    {
        return $this->avecBibliothecaire;
    }

    public function isAttenteBibliothecaire(): bool
    {
        return $this->attenteBibliothecaire;
    }

    public function isReponseNonLue(): bool
    {
        return $this->reponseNonLue;
    }

    public function appartientA(User $user): bool
    {
        return $this->adherent->getId() === $user->getId();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAdherent(): User
    {
        return $this->adherent;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getMajLe(): \DateTimeImmutable
    {
        return $this->majLe;
    }

    /**
     * @return Collection<int, ConversationMessage>
     */
    public function getMessages(): Collection
    {
        return $this->messages;
    }
}
