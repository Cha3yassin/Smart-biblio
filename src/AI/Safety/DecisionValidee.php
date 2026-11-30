<?php

namespace App\AI\Safety;

use App\Enum\ActionAgent;

/** Résultat de la validation : la seule décision que l'agent a le droit d'exécuter. */
final readonly class DecisionValidee
{
    /**
     * @param list<string> $corrections ce que la validation a dû corriger dans la proposition du LLM
     */
    public function __construct(
        public ?ActionAgent $actionProposee,
        public ActionAgent $action,
        public string $justification,
        public ?string $message,
        public string $source,
        public array $corrections = [],
    ) {
    }
}
