<?php

namespace App\AI\Tools;

use App\AI\Agent\AgentContext;
use App\Repository\EmpruntRepository;
use Symfony\Component\Clock\ClockInterface;

/** Tous les emprunts en retard de CET adhérent (jamais ceux des autres). */
final class EmpruntsEnRetardTool implements AgentToolInterface
{
    public function __construct(
        private EmpruntRepository $emprunts,
        private ClockInterface $clock,
    ) {
    }

    public function nom(): string
    {
        return 'emprunts_en_retard';
    }

    public function description(): string
    {
        return 'Liste des emprunts en retard de cet adhérent (titre, date de retour prévue, jours de retard). Utile pour savoir s\'il a plusieurs livres en retard.';
    }

    public function parametres(): array
    {
        return [];
    }

    public function taches(): array
    {
        return [AgentContext::RELANCE, AgentContext::ASSISTANT];
    }

    public function executer(AgentContext $contexte, array $arguments): array
    {
        $maintenant = $this->clock->now();
        $enRetard = array_filter(
            $this->emprunts->findHistoriqueAdherent($contexte->adherent),
            fn ($e) => $e->isEnRetard($maintenant),
        );

        return [
            'nombre' => \count($enRetard),
            'emprunts' => array_values(array_map(fn ($e) => [
                'titre' => $e->getLivre()->getTitre(),
                'retour_prevu' => $e->getDateRetourPrevue()->format('d/m/Y'),
                'jours_de_retard' => $e->getJoursDeRetard($maintenant),
            ], $enRetard)),
        ];
    }
}
