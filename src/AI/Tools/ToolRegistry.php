<?php

namespace App\AI\Tools;

use App\AI\Agent\AgentContext;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Tous les outils de l'agent, trouvés automatiquement grâce au tag « app.agent_tool ». */
class ToolRegistry
{
    /** @var array<string, AgentToolInterface> */
    private array $outils = [];

    /**
     * @param iterable<AgentToolInterface> $outils
     */
    public function __construct(#[AutowireIterator('app.agent_tool')] iterable $outils)
    {
        foreach ($outils as $outil) {
            $this->outils[$outil->nom()] = $outil;
        }
    }

    /**
     * Définitions envoyées au LLM pour une tâche, au format « function » (OpenAI).
     *
     * @return list<array<string, mixed>>
     */
    public function definitions(string $tache): array
    {
        return array_values(array_map(static fn (AgentToolInterface $o) => [
            'type' => 'function',
            'function' => [
                'name' => $o->nom(),
                'description' => $o->description(),
                'parameters' => [
                    'type' => 'object',
                    'properties' => $o->parametres() ?: new \stdClass(),
                    'required' => array_keys($o->parametres()),
                ],
            ],
        ], $this->pour($tache)));
    }

    /**
     * Exécute un outil demandé par le LLM. Un outil inconnu ou hors de la tâche n'exécute rien.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<mixed>
     */
    public function executer(string $nom, AgentContext $contexte, array $arguments = []): array
    {
        $outil = $this->pour($contexte->tache)[$nom] ?? null;
        if (null === $outil) {
            return ['erreur' => sprintf('Outil « %s » indisponible. Outils disponibles : %s.', $nom, implode(', ', array_keys($this->pour($contexte->tache))))];
        }

        $contexte->noterOutil($nom);

        try {
            return $outil->executer($contexte, $arguments);
        } catch (\InvalidArgumentException $e) {
            // Arguments refusés : on le dit au LLM pour qu'il corrige, sans rien exécuter.
            return ['erreur' => $e->getMessage()];
        }
    }

    /** @return list<string> */
    public function noms(string $tache): array
    {
        return array_keys($this->pour($tache));
    }

    /** @return array<string, AgentToolInterface> */
    private function pour(string $tache): array
    {
        return array_filter($this->outils, static fn (AgentToolInterface $o) => \in_array($tache, $o->taches(), true));
    }
}
