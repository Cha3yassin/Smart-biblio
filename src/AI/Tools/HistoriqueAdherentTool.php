<?php

namespace App\AI\Tools;

use App\AI\Agent\AgentContext;
use App\Repository\EmpruntRepository;

/** Comportement passé de l'adhérent : rend-il habituellement à l'heure ? */
final class HistoriqueAdherentTool implements AgentToolInterface
{
    public function __construct(private EmpruntRepository $emprunts)
    {
    }

    public function nom(): string
    {
        return 'historique_adherent';
    }

    public function description(): string
    {
        return 'Historique des emprunts de cet adhérent : nombre d\'emprunts, retards passés, derniers livres empruntés.';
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
        $historique = $this->emprunts->findHistoriqueAdherent($contexte->adherent);
        $passes = array_filter($historique, fn ($e) => !$e->isEnCours());
        $rendusEnRetard = array_filter($passes, fn ($e) => $e->getJoursDeRetard() > 0);

        return [
            'nombre_emprunts_total' => \count($historique),
            'emprunts_en_cours' => \count($historique) - \count($passes),
            'emprunts_rendus' => \count($passes),
            'rendus_en_retard' => \count($rendusEnRetard),
            'retard_moyen_jours' => $rendusEnRetard ? round(array_sum(array_map(fn ($e) => $e->getJoursDeRetard(), $rendusEnRetard)) / \count($rendusEnRetard), 1) : 0,
            'derniers_emprunts' => array_map(fn ($e) => [
                'titre' => $e->getLivre()->getTitre(),
                'emprunte_le' => $e->getDateEmprunt()->format('d/m/Y'),
                'statut' => $e->getStatut()->libelle(),
                'jours_de_retard' => $e->getJoursDeRetard(),
            ], \array_slice($historique, 0, 5)),
        ];
    }
}
