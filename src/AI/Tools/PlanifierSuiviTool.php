<?php

namespace App\AI\Tools;

use App\AI\Agent\AgentContext;

/**
 * Le LLM peut PROPOSER de revoir ce cas plus tard (« revérifier dans 3 jours »).
 * Rien n'est écrit ici : la proposition est gardée dans le contexte, validée, puis enregistrée par l'agent.
 */
final class PlanifierSuiviTool implements AgentToolInterface
{
    public const JOURS_MIN = 1;
    public const JOURS_MAX = 14;

    public function nom(): string
    {
        return 'planifier_suivi';
    }

    public function description(): string
    {
        return sprintf('Planifie un nouvel examen de cet emprunt dans quelques jours (entre %d et %d). D\'ici là, l\'agent ne le traitera plus. À utiliser surtout quand tu décides d\'attendre.', self::JOURS_MIN, self::JOURS_MAX);
    }

    public function parametres(): array
    {
        return [
            'dans_jours' => ['type' => 'integer', 'description' => sprintf('Nombre de jours avant de revoir le cas (%d à %d)', self::JOURS_MIN, self::JOURS_MAX)],
            'raison' => ['type' => 'string', 'description' => 'Pourquoi revoir le cas à cette date (une phrase)'],
        ];
    }

    public function taches(): array
    {
        return [AgentContext::RELANCE];
    }

    public function executer(AgentContext $contexte, array $arguments): array
    {
        $jours = $arguments['dans_jours'] ?? null;
        if (!is_numeric($jours) || (int) $jours < self::JOURS_MIN || (int) $jours > self::JOURS_MAX) {
            throw new \InvalidArgumentException(sprintf('« dans_jours » doit être un entier entre %d et %d.', self::JOURS_MIN, self::JOURS_MAX));
        }
        $raison = mb_substr(trim((string) ($arguments['raison'] ?? '')), 0, 200) ?: 'Suivi demandé par l\'agent.';

        $contexte->proposerSuivi((int) $jours, $raison);

        return ['suivi_propose' => true, 'dans_jours' => (int) $jours, 'note' => 'Proposition enregistrée ; elle sera validée par les règles de la bibliothèque.'];
    }
}
