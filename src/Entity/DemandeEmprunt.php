<?php

namespace App\Entity;

use App\Repository\DemandeEmpruntRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Demande d'emprunt faite en ligne par un adhérent, depuis le catalogue.
 * Le bibliothécaire l'accepte (l'emprunt est alors créé avec les règles habituelles) ou la refuse.
 */
#[ORM\Entity(repositoryClass: DemandeEmpruntRepository::class)]
#[ORM\Index(fields: ['statut', 'creeLe'])]
class DemandeEmprunt
{
    public const EN_ATTENTE = 'en_attente';
    public const ACCEPTEE = 'acceptee';
    public const REFUSEE = 'refusee';
    public const ANNULEE = 'annulee';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $adherent;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Livre $livre;

    #[ORM\Column(length: 12)]
    private string $statut = self::EN_ATTENTE;

    /** Mot facultatif de l'adhérent (« Je passerai jeudi matin »). */
    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $message = null;

    /** Raison donnée par le bibliothécaire en cas de refus. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $motifRefus = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $traiteLe = null;

    /** Le bibliothécaire qui a accepté ou refusé. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $traitePar = null;

    /** L'emprunt créé quand la demande est acceptée. */
    #[ORM\OneToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Emprunt $emprunt = null;

    /** L'adhérent a vu la réponse (sinon : pastille « nouveau » sur « Mes emprunts »). */
    #[ORM\Column(options: ['default' => true])]
    private bool $reponseVue = true;

    public function __construct(User $adherent, Livre $livre, ?string $message, \DateTimeImmutable $creeLe)
    {
        $this->adherent = $adherent;
        $this->livre = $livre;
        $this->message = $message ? mb_substr(trim($message), 0, 500) : null;
        $this->creeLe = $creeLe;
    }

    public function accepter(Emprunt $emprunt, User $bibliothecaire, \DateTimeImmutable $maintenant): void
    {
        $this->traiter(self::ACCEPTEE, $bibliothecaire, $maintenant);
        $this->emprunt = $emprunt;
    }

    public function refuser(?string $motif, User $bibliothecaire, \DateTimeImmutable $maintenant): void
    {
        $this->traiter(self::REFUSEE, $bibliothecaire, $maintenant);
        $this->motifRefus = $motif ? mb_substr(trim($motif), 0, 255) : null;
    }

    public function annuler(\DateTimeImmutable $maintenant): void
    {
        $this->statut = self::ANNULEE;
        $this->traiteLe = $maintenant;
    }

    private function traiter(string $statut, User $bibliothecaire, \DateTimeImmutable $maintenant): void
    {
        $this->statut = $statut;
        $this->traitePar = $bibliothecaire;
        $this->traiteLe = $maintenant;
        $this->reponseVue = false;
    }

    public function marquerReponseVue(): void
    {
        $this->reponseVue = true;
    }

    public function isEnAttente(): bool
    {
        return self::EN_ATTENTE === $this->statut;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAdherent(): User
    {
        return $this->adherent;
    }

    public function getLivre(): Livre
    {
        return $this->livre;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function getMotifRefus(): ?string
    {
        return $this->motifRefus;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getTraiteLe(): ?\DateTimeImmutable
    {
        return $this->traiteLe;
    }

    public function getTraitePar(): ?User
    {
        return $this->traitePar;
    }

    public function getEmprunt(): ?Emprunt
    {
        return $this->emprunt;
    }

    public function isReponseVue(): bool
    {
        return $this->reponseVue;
    }
}
