<?php

namespace App\AI\Tools;

use App\AI\Agent\AgentContext;
use App\Service\EmpruntService;

/** Le livre en retard manque-t-il aux autres lecteurs ? Plus il est demandé, plus la relance est justifiée. */
final class DisponibiliteLivreTool implements AgentToolInterface
{
    public function __construct(private EmpruntService $empruntService)
    {
    }

    public function nom(): string
    {
        return 'disponibilite_livre';
    }

    public function description(): string
    {
        return 'Nombre d\'exemplaires du livre concerné encore disponibles en rayon. Si aucun n\'est disponible, d\'autres lecteurs attendent ce livre.';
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
        $livre = $contexte->situation->emprunt->getLivre();
        $disponibles = $this->empruntService->exemplairesDisponibles($livre);

        return [
            'titre' => $livre->getTitre(),
            'exemplaires_total' => $livre->getNbExemplaires(),
            'exemplaires_disponibles' => $disponibles,
            'livre_tres_demande' => 0 === $disponibles,
        ];
    }
}
