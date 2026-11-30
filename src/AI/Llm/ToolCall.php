<?php

namespace App\AI\Llm;

/** Le modèle demande à exécuter un outil avec ces arguments. C'est l'application qui décide de le faire ou non. */
final readonly class ToolCall
{
    /**
     * @param array<string, mixed> $arguments
     * @param string|null          $id        identifiant donné par l'API, repris dans le résultat de l'outil
     */
    public function __construct(
        public string $name,
        public array $arguments = [],
        public ?string $id = null,
    ) {
    }
}
