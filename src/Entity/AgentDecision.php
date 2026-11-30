<?php

namespace App\Entity;

use App\Enum\ActionAgent;
use App\Enum\NiveauRelance;
use App\Repository\AgentDecisionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une décision de l'agent pour un emprunt : ce que le LLM a proposé, ce que PHP a validé,
 * pourquoi, et le message rédigé. C'est aussi la mémoire des relances déjà faites.
 */
#[ORM\Entity(repositoryClass: AgentDecisionRepository::class)]
#[ORM\Index(fields: ['emprunt', 'niveau'])]
class AgentDecision
{
    public const ENVOI_SIMULE = 'simule';
    public const ENVOI_FAIT = 'envoye';
    public const ENVOI_AUCUN = 'aucun';
    /** Le serveur d'e-mail a refusé l'envoi (ou était injoignable). */
    public const ENVOI_ECHEC = 'echec';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'decisions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private AgentRun $run;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Emprunt $emprunt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $adherent;

    #[ORM\Column(length: 20, enumType: NiveauRelance::class)]
    private NiveauRelance $niveau;

    #[ORM\Column]
    private int $joursDeRetard;

    /** Ce que le LLM a proposé (null s'il n'a pas répondu). */
    #[ORM\Column(length: 20, nullable: true, enumType: ActionAgent::class)]
    private ?ActionAgent $actionProposee = null;

    /** Ce qui a été retenu après validation par les règles PHP. */
    #[ORM\Column(length: 20, enumType: ActionAgent::class)]
    private ActionAgent $action;

    #[ORM\Column(type: Types::TEXT)]
    private string $justification;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $message = null;

    /** llm : décision et message du modèle ; repli : règles et modèle de message PHP. */
    #[ORM\Column(length: 10)]
    private string $source;

    /** Corrections apportées par la validation (action refusée, message remplacé...). */
    #[ORM\Column(type: Types::JSON)]
    private array $corrections = [];

    #[ORM\Column(length: 10)]
    private string $envoi = self::ENVOI_AUCUN;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $canal = null;

    #[ORM\Column]
    private int $dureeMs = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    public function __construct(AgentRun $run, Emprunt $emprunt, NiveauRelance $niveau, int $joursDeRetard, \DateTimeImmutable $creeLe)
    {
        $this->run = $run;
        $this->emprunt = $emprunt;
        $this->adherent = $emprunt->getAdherent();
        $this->niveau = $niveau;
        $this->joursDeRetard = $joursDeRetard;
        $this->creeLe = $creeLe;
    }

    public function decider(?ActionAgent $proposee, ActionAgent $retenue, string $justification, ?string $message, string $source, array $corrections, int $dureeMs): void
    {
        $this->actionProposee = $proposee;
        $this->action = $retenue;
        $this->justification = $justification;
        $this->message = $message;
        $this->source = $source;
        $this->corrections = $corrections;
        $this->dureeMs = $dureeMs;
    }

    public function marquerEnvoi(string $envoi, ?string $canal): void
    {
        $this->envoi = $envoi;
        $this->canal = $canal;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRun(): AgentRun
    {
        return $this->run;
    }

    public function getEmprunt(): Emprunt
    {
        return $this->emprunt;
    }

    public function getAdherent(): User
    {
        return $this->adherent;
    }

    public function getNiveau(): NiveauRelance
    {
        return $this->niveau;
    }

    public function getJoursDeRetard(): int
    {
        return $this->joursDeRetard;
    }

    public function getActionProposee(): ?ActionAgent
    {
        return $this->actionProposee;
    }

    public function getAction(): ActionAgent
    {
        return $this->action;
    }

    public function getJustification(): string
    {
        return $this->justification;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getCorrections(): array
    {
        return $this->corrections;
    }

    public function getEnvoi(): string
    {
        return $this->envoi;
    }

    public function getCanal(): ?string
    {
        return $this->canal;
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
