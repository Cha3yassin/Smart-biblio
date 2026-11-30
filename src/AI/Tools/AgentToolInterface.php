<?php

namespace App\AI\Tools;

use App\AI\Agent\AgentContext;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Un outil que le LLM peut demander à utiliser.
 * Règles de sécurité :
 *  - un outil ne modifie jamais la base : il lit, ou il PROPOSE une action dans le contexte
 *    (l'application la valide et l'exécute ensuite) ;
 *  - périmètre limité : il travaille sur l'adhérent du contexte, jamais sur un identifiant choisi par le LLM.
 */
#[AutoconfigureTag('app.agent_tool')]
interface AgentToolInterface
{
    /** Nom technique, utilisé par le LLM pour appeler l'outil. */
    public function nom(): string;

    /** Description lue par le LLM pour savoir quand utiliser l'outil. */
    public function description(): string;

    /**
     * Schéma JSON des paramètres attendus (propriétés), vide si l'outil n'en prend pas.
     *
     * @return array<string, array<string, mixed>>
     */
    public function parametres(): array;

    /**
     * Tâches pour lesquelles l'outil est proposé au LLM (AgentContext::RELANCE, AgentContext::ASSISTANT).
     *
     * @return list<string>
     */
    public function taches(): array;

    /**
     * @param array<string, mixed> $arguments arguments envoyés par le LLM (à vérifier : ils ne sont pas fiables)
     *
     * @return array<mixed> données renvoyées au LLM
     */
    public function executer(AgentContext $contexte, array $arguments): array;
}
