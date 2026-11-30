<?php

namespace App\Entity;

use App\Repository\AgentRunRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Une exécution de l'agent : quand, déclenchée par qui, avec quel résultat. */
#[ORM\Entity(repositoryClass: AgentRunRepository::class)]
class AgentRun
{
    public const EN_ATTENTE = 'en_attente';
    public const EN_COURS = 'en_cours';
    public const TERMINE = 'termine';
    public const ECHOUE = 'echoue';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** manuel (bouton), cli (commande) ou scheduler (automatique). */
    #[ORM\Column(length: 20)]
    private string $declencheur;

    /** En simulation, rien n'est envoyé : les messages sont seulement enregistrés. */
    #[ORM\Column]
    private bool $simulation;

    #[ORM\Column(length: 20)]
    private string $statut = self::EN_ATTENTE;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $modele = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $debut = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $fin = null;

    #[ORM\Column]
    private int $nbCandidats = 0;

    /** Plan d'action établi avant d'agir : quels emprunts, dans quel ordre, quelles actions permises. */
    #[ORM\Column(type: Types::JSON)]
    private array $plan = [];

    /** Journal des étapes (observation, appels d'outils, décisions...) en JSON. */
    #[ORM\Column(type: Types::JSON)]
    private array $journal = [];

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $erreur = null;

    /**
     * @var Collection<int, AgentDecision>
     */
    #[ORM\OneToMany(targetEntity: AgentDecision::class, mappedBy: 'run', cascade: ['persist'], orphanRemoval: true)]
    private Collection $decisions;

    public function __construct(string $declencheur, bool $simulation, \DateTimeImmutable $creeLe)
    {
        $this->declencheur = $declencheur;
        $this->simulation = $simulation;
        $this->creeLe = $creeLe;
        $this->decisions = new ArrayCollection();
    }

    public function demarrer(\DateTimeImmutable $maintenant, string $modele): void
    {
        $this->statut = self::EN_COURS;
        $this->debut = $maintenant;
        $this->modele = $modele;
    }

    public function terminer(\DateTimeImmutable $maintenant): void
    {
        $this->statut = self::TERMINE;
        $this->fin = $maintenant;
    }

    public function echouer(\DateTimeImmutable $maintenant, string $erreur): void
    {
        $this->statut = self::ECHOUE;
        $this->fin = $maintenant;
        $this->erreur = $erreur;
    }

    /** Ajoute une ligne au journal (étape de l'agent). */
    public function journaliser(string $type, string $texte, array $donnees = []): void
    {
        $this->journal[] = ['t' => (new \DateTimeImmutable())->format('H:i:s'), 'type' => $type, 'texte' => $texte] + ($donnees ? ['donnees' => $donnees] : []);
    }

    public function ajouterDecision(AgentDecision $decision): void
    {
        $this->decisions->add($decision);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDeclencheur(): string
    {
        return $this->declencheur;
    }

    public function isSimulation(): bool
    {
        return $this->simulation;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function isActif(): bool
    {
        return \in_array($this->statut, [self::EN_ATTENTE, self::EN_COURS], true);
    }

    public function getModele(): ?string
    {
        return $this->modele;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getDebut(): ?\DateTimeImmutable
    {
        return $this->debut;
    }

    public function getFin(): ?\DateTimeImmutable
    {
        return $this->fin;
    }

    public function getDureeSecondes(): ?int
    {
        return $this->debut && $this->fin ? $this->fin->getTimestamp() - $this->debut->getTimestamp() : null;
    }

    public function getNbCandidats(): int
    {
        return $this->nbCandidats;
    }

    public function setNbCandidats(int $nbCandidats): void
    {
        $this->nbCandidats = $nbCandidats;
    }

    public function getPlan(): array
    {
        return $this->plan;
    }

    public function setPlan(array $plan): void
    {
        $this->plan = $plan;
    }

    public function getJournal(): array
    {
        return $this->journal;
    }

    public function getErreur(): ?string
    {
        return $this->erreur;
    }

    /**
     * @return Collection<int, AgentDecision>
     */
    public function getDecisions(): Collection
    {
        return $this->decisions;
    }
}
