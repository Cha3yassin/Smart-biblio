<?php

namespace App\AI\Tools;

use App\AI\Agent\AgentContext;
use App\Repository\EmpruntRepository;
use Symfony\Component\Clock\ClockInterface;

/** Pour l'assistant : les emprunts EN COURS de l'adhérent connecté, avec leurs échéances. */
final class MesEmpruntsTool implements AgentToolInterface
{
    public function __construct(
        private EmpruntRepository $emprunts,
        private ClockInterface $clock,
    ) {
    }

    public function nom(): string
    {
        return 'mes_emprunts';
    }

    public function description(): string
    {
        return 'Livres actuellement empruntés par l\'adhérent, avec la date de retour prévue, les jours restants ou le retard.';
    }

    public function parametres(): array
    {
        return [];
    }

    public function taches(): array
    {
        return [AgentContext::ASSISTANT];
    }

    public function executer(AgentContext $contexte, array $arguments): array
    {
        $maintenant = $this->clock->now();
        $enCours = array_filter($this->emprunts->findHistoriqueAdherent($contexte->adherent), fn ($e) => $e->isEnCours());

        return [
            'aujourd_hui' => $maintenant->format('d/m/Y'),
            'nombre' => \count($enCours),
            'emprunts' => array_values(array_map(fn ($e) => [
                'titre' => $e->getLivre()->getTitre(),
                'emprunte_le' => $e->getDateEmprunt()->format('d/m/Y'),
                'a_rendre_le' => $e->getDateRetourPrevue()->format('d/m/Y'),
                'jours_restants' => max(0, $e->getJoursRestants($maintenant) ?? 0),
                'jours_de_retard' => $e->getJoursDeRetard($maintenant),
                'statut' => $e->getStatut($maintenant)->libelle(),
            ], $enCours)),
        ];
    }
}
