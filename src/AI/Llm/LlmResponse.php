<?php

namespace App\AI\Llm;

/** Réponse du modèle : du texte, et/ou des demandes d'appel d'outils. */
final readonly class LlmResponse
{
    /**
     * @param list<ToolCall> $toolCalls
     */
    public function __construct(
        public string $content,
        public array $toolCalls = [],
        public string $model = '',
        public int $dureeMs = 0,
        public int $tokensPrompt = 0,
        public int $tokensReponse = 0,
    ) {
    }

    public function demandeDesOutils(): bool
    {
        return [] !== $this->toolCalls;
    }

    /**
     * Le message « assistant » à ajouter à la conversation quand le modèle a demandé des outils.
     * Chaque appel garde son id : le résultat de l'outil y fera référence.
     *
     * @return array<string, mixed>
     */
    public function messageAssistant(): array
    {
        return ['role' => 'assistant', 'content' => $this->content, 'tool_calls' => array_map(
            static fn (ToolCall $appel) => ['id' => $appel->id, 'function' => ['name' => $appel->name, 'arguments' => $appel->arguments ?: new \stdClass()]],
            $this->toolCalls,
        )];
    }

    /**
     * Décode le contenu quand on a demandé une sortie JSON (option « format »).
     *
     * @return array<mixed>
     *
     * @throws LlmException si le contenu n'est pas un objet JSON valide
     */
    public function json(): array
    {
        try {
            $data = json_decode($this->content, true, 64, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            // Défaut fréquent des petits modèles : de vrais retours à la ligne à l'intérieur des textes.
            // On les échappe (\n) uniquement dans les chaînes, puis on réessaie.
            try {
                $data = json_decode(self::echapperControlesDansLesChaines($this->content), true, 64, \JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                throw new LlmException(sprintf('Le modèle n\'a pas renvoyé de JSON valide (%s). Début de la réponse : %s', $e->getMessage(), mb_substr($this->content, 0, 150)), previous: $e);
            }
        }

        if (!\is_array($data)) {
            throw new LlmException('Le modèle devait renvoyer un objet JSON.');
        }

        return $data;
    }

    private static function echapperControlesDansLesChaines(string $json): string
    {
        return preg_replace_callback('/"(?:[^"\\\\]|\\\\.)*"/su', static fn (array $m) => preg_replace_callback(
            '/[\x00-\x1F]/',
            static fn (array $c) => match ($c[0]) {
                "\n" => '\n',
                "\r" => '\r',
                "\t" => '\t',
                default => sprintf('\u%04x', \ord($c[0])),
            },
            $m[0],
        ), $json) ?? $json;
    }
}
