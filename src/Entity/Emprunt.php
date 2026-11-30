<?php

namespace App\Entity;

use App\Enum\StatutEmprunt;
use App\Repository\EmpruntRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EmpruntRepository::class)]
class Emprunt
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'emprunts')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Livre $livre = null;

    #[ORM\ManyToOne(inversedBy: 'emprunts')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?User $adherent = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $dateEmprunt = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    #[Assert\GreaterThanOrEqual(propertyPath: 'dateEmprunt', message: 'Le retour prévu doit être après la date d\'emprunt.')]
    private ?\DateTimeImmutable $dateRetourPrevue = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Assert\GreaterThanOrEqual(propertyPath: 'dateEmprunt', message: 'La date de retour doit être après la date d\'emprunt.')]
    private ?\DateTimeImmutable $dateRetourReelle = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLivre(): ?Livre
    {
        return $this->livre;
    }

    public function setLivre(?Livre $livre): static
    {
        $this->livre = $livre;

        return $this;
    }

    public function getAdherent(): ?User
    {
        return $this->adherent;
    }

    public function setAdherent(?User $adherent): static
    {
        $this->adherent = $adherent;

        return $this;
    }

    public function getDateEmprunt(): ?\DateTimeImmutable
    {
        return $this->dateEmprunt;
    }

    public function setDateEmprunt(\DateTimeImmutable $dateEmprunt): static
    {
        $this->dateEmprunt = $dateEmprunt;

        return $this;
    }

    public function getDateRetourPrevue(): ?\DateTimeImmutable
    {
        return $this->dateRetourPrevue;
    }

    public function setDateRetourPrevue(\DateTimeImmutable $dateRetourPrevue): static
    {
        $this->dateRetourPrevue = $dateRetourPrevue;

        return $this;
    }

    public function getDateRetourReelle(): ?\DateTimeImmutable
    {
        return $this->dateRetourReelle;
    }

    public function setDateRetourReelle(?\DateTimeImmutable $dateRetourReelle): static
    {
        $this->dateRetourReelle = $dateRetourReelle;

        return $this;
    }

    public function isEnCours(): bool
    {
        return null === $this->dateRetourReelle;
    }

    public function isEnRetard(?\DateTimeImmutable $aujourdhui = null): bool
    {
        return $this->isEnCours() && $this->dateRetourPrevue < self::jour($aujourdhui);
    }

    /** Statut calculé à la date donnée (aujourd'hui par défaut). */
    public function getStatut(?\DateTimeImmutable $aujourdhui = null): StatutEmprunt
    {
        if (!$this->isEnCours()) {
            return $this->dateRetourReelle > $this->dateRetourPrevue ? StatutEmprunt::RenduEnRetard : StatutEmprunt::Rendu;
        }

        return $this->isEnRetard($aujourdhui) ? StatutEmprunt::EnRetard : StatutEmprunt::EnCours;
    }

    /**
     * Nombre de jours de retard : jusqu'à aujourd'hui si le livre n'est pas rendu,
     * jusqu'à la date de retour sinon. 0 si le livre est (ou a été) rendu à temps.
     */
    public function getJoursDeRetard(?\DateTimeImmutable $aujourdhui = null): int
    {
        $fin = $this->dateRetourReelle ?? self::jour($aujourdhui);

        return $fin > $this->dateRetourPrevue ? (int) $this->dateRetourPrevue->diff($fin)->days : 0;
    }

    /** Jours restants avant l'échéance (négatif si dépassée). Null si déjà rendu. */
    public function getJoursRestants(?\DateTimeImmutable $aujourdhui = null): ?int
    {
        if (!$this->isEnCours()) {
            return null;
        }
        $diff = self::jour($aujourdhui)->diff($this->dateRetourPrevue);

        return $diff->invert ? -$diff->days : $diff->days;
    }

    private static function jour(?\DateTimeImmutable $date): \DateTimeImmutable
    {
        return ($date ?? new \DateTimeImmutable())->setTime(0, 0);
    }
}
