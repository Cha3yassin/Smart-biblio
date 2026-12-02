<?php

namespace App\AI\Agent;

use App\Entity\User;

/**
 * Le contexte de travail de l'agent pour UNE tâche :
 *  - l'adhérent concerné (fixé par l'application, jamais par le LLM) ;
 *  - la situation d'emprunt (pour une relance) ou null (pour une conversation) ;
 *  - ce que l'agent a retenu de l'adhérent (mémoire) ;
 *  - les actions que le LLM PROPOSE via les outils (ex. un suivi), validées ensuite par PHP.
 */
final class AgentContext
{
    public const RELANCE = 'relance';
    public const ASSISTANT = 'assistant';
    /** Assistant du bibliothécaire : il peut voir les données de tous les adhérents (outils réservés). */
    public const BIBLIOTHECAIRE = 'bibliothecaire';

    /** @var array{jours: int, raison: string}|null */
    private ?array $suiviPropose = null;

    /** @var list<string> */
    private array $outilsUtilises = [];

    /**
     * @param list<string> $souvenirs faits mémorisés sur l'adhérent, du plus récent au plus ancien
     */
    public function __construct(
        public readonly string $tache,
        public readonly User $adherent,
        public readonly ?Situation $situation = null,
        public readonly array $souvenirs = [],
    ) {
    }

    public static function pourRelance(Situation $situation, array $souvenirs = []): self
    {
        return new self(self::RELANCE, $situation->emprunt->getAdherent(), $situation, $souvenirs);
    }

    public static function pourAssistant(User $adherent, array $souvenirs = []): self
    {
        return new self(self::ASSISTANT, $adherent, null, $souvenirs);
    }

    public static function pourBibliothecaire(User $bibliothecaire): self
    {
        return new self(self::BIBLIOTHECAIRE, $bibliothecaire);
    }

    public function proposerSuivi(int $jours, string $raison): void
    {
        $this->suiviPropose = ['jours' => $jours, 'raison' => $raison];
    }

    /** @return array{jours: int, raison: string}|null */
    public function getSuiviPropose(): ?array
    {
        return $this->suiviPropose;
    }

    public function noterOutil(string $nom): void
    {
        $this->outilsUtilises[] = $nom;
    }

    /** @return list<string> */
    public function getOutilsUtilises(): array
    {
        return $this->outilsUtilises;
    }
}
