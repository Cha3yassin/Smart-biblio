<?php

namespace App\Entity;

use App\Repository\NotificationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Notification pour le bibliothécaire (cloche de la barre du haut).
 * Créée par l'agent IA quand il signale un retard grave ; lue par n'importe quel bibliothécaire.
 */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Index(fields: ['lueLe'])]
class Notification
{
    public const ESCALADE = 'escalade';
    /** Un adhérent a demandé un emprunt en ligne. */
    public const DEMANDE = 'demande';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20)]
    private string $type;

    #[ORM\Column(length: 150)]
    private string $titre;

    #[ORM\Column(type: Types::TEXT)]
    private string $texte;

    /** L'emprunt concerné : la notification y mène. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Emprunt $emprunt = null;

    /** La décision de l'agent qui a créé la notification. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?AgentDecision $decision = null;

    /** La demande d'emprunt concernée (notification de type « demande »). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?DemandeEmprunt $demande = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lueLe = null;

    public function __construct(string $type, string $titre, string $texte, \DateTimeImmutable $creeLe)
    {
        $this->type = $type;
        $this->titre = mb_substr($titre, 0, 150);
        $this->texte = $texte;
        $this->creeLe = $creeLe;
    }

    /** L'IA a signalé un retard grave : « Yassin Test 4 n'a pas rendu « … » (9 jours de retard) ». */
    public static function pourEscalade(AgentDecision $decision, \DateTimeImmutable $maintenant): self
    {
        $emprunt = $decision->getEmprunt();
        $notification = new self(
            self::ESCALADE,
            'Retard grave signalé par l\'IA',
            sprintf('%s n\'a pas rendu « %s » (%d jours de retard).', $emprunt->getAdherent()->getNomComplet(), $emprunt->getLivre()->getTitre(), $decision->getJoursDeRetard()),
            $maintenant,
        );
        $notification->emprunt = $emprunt;
        $notification->decision = $decision;

        return $notification;
    }

    /** Un adhérent demande un emprunt : « Amir Jaziri demande « … » ». */
    public static function pourDemande(DemandeEmprunt $demande, \DateTimeImmutable $maintenant): self
    {
        $notification = new self(
            self::DEMANDE,
            'Nouvelle demande d\'emprunt',
            sprintf('%s demande « %s ».', $demande->getAdherent()->getNomComplet(), $demande->getLivre()->getTitre()),
            $maintenant,
        );
        $notification->demande = $demande;

        return $notification;
    }

    public function getDemande(): ?DemandeEmprunt
    {
        return $this->demande;
    }

    public function marquerLue(\DateTimeImmutable $maintenant): void
    {
        $this->lueLe ??= $maintenant;
    }

    public function isLue(): bool
    {
        return null !== $this->lueLe;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function getTexte(): string
    {
        return $this->texte;
    }

    public function getEmprunt(): ?Emprunt
    {
        return $this->emprunt;
    }

    public function getDecision(): ?AgentDecision
    {
        return $this->decision;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getLueLe(): ?\DateTimeImmutable
    {
        return $this->lueLe;
    }
}
