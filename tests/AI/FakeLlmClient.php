<?php

namespace App\Tests\AI;

use App\AI\Llm\LlmClientInterface;
use App\AI\Llm\LlmException;
use App\AI\Llm\LlmResponse;

/**
 * Faux modèle pour les tests : il renvoie les réponses préparées, dans l'ordre,
 * et garde chaque conversation reçue pour qu'on puisse la vérifier.
 */
final class FakeLlmClient implements LlmClientInterface
{
    /** @var list<LlmResponse|LlmException> */
    private array $reponses = [];

    /** @var list<array{messages: array, options: array}> */
    public array $appels = [];

    /**
     * @param list<string> $modeles
     */
    public function __construct(
        private string $model = 'faux-modele',
        private array $modeles = ['faux-modele'],
        private ?LlmException $serveurEnPanne = null,
    ) {
    }

    public function repondra(LlmResponse|LlmException ...$reponses): self
    {
        array_push($this->reponses, ...$reponses);

        return $this;
    }

    public function chat(array $messages, array $options = []): LlmResponse
    {
        $this->appels[] = ['messages' => $messages, 'options' => $options];
        $reponse = array_shift($this->reponses) ?? throw new \LogicException('FakeLlmClient : aucune réponse préparée pour cet appel.');

        if ($reponse instanceof LlmException) {
            throw $reponse;
        }

        return $reponse;
    }

    public function listModels(): array
    {
        if ($this->serveurEnPanne) {
            throw $this->serveurEnPanne;
        }

        return $this->modeles;
    }

    public function getModel(): string
    {
        return $this->model;
    }
}
