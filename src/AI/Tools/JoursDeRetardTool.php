<?php

namespace App\AI\Tools;

use App\AI\Agent\AgentContext;
use Symfony\Component\Clock\ClockInterface;

/** Calcul exact du retard, fait en PHP : le LLM ne fait jamais de calcul de dates lui-même. */
final class JoursDeRetardTool implements AgentToolInterface
{
    public function __construct(private ClockInterface $clock)
    {
    }

    public function nom(): string
    {
        return 'jours_de_retard';
    }

    public function description(): string
    {
        return 'Calcule précisément le retard de l\'emprunt traité : jours de retard, jours avant l\'échéance, dates.';
    }

    public function parametres(): array
    {
        return [];
    }

    public function taches(): array
    {
        return [AgentContext::RELANCE];
    }

    public function executer(AgentContext $contexte, array $arguments): array
    {
        $e = $contexte->situation->emprunt;
        $maintenant = $this->clock->now();

        return [
            'aujourd_hui' => $maintenant->format('d/m/Y'),
            'date_emprunt' => $e->getDateEmprunt()->format('d/m/Y'),
            'date_retour_prevue' => $e->getDateRetourPrevue()->format('d/m/Y'),
            'jours_de_retard' => $e->getJoursDeRetard($maintenant),
            'jours_avant_echeance' => $e->getJoursRestants($maintenant),
            'statut' => $e->getStatut($maintenant)->libelle(),
        ];
    }
}
