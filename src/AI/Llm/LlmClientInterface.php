<?php

namespace App\AI\Llm;

/**
 * Ce dont l'agent a besoin d'un modèle de langage, sans dépendre d'un fournisseur précis.
 * En production : OpenRouterClient. Dans les tests : un faux client qui renvoie des réponses écrites à l'avance.
 */
interface LlmClientInterface
{
    /**
     * Envoie une conversation au modèle et renvoie sa réponse.
     *
     * @param list<array{role: 'system'|'user'|'assistant'|'tool', content: string, tool_calls?: list<array<string, mixed>>, tool_name?: string, tool_call_id?: string|null}> $messages
     * @param array{
     *     tools?: list<array<string, mixed>>,
     *     format?: array<string, mixed>|'json',
     *     temperature?: float,
     *     max_tokens?: int,
     * } $options tools  : outils proposés au modèle (format « function » : nom, description, schéma JSON des paramètres)
     *            format : schéma JSON que la réponse doit respecter (sortie structurée)
     *
     * @throws LlmException si le modèle est injoignable, absent, trop lent ou répond de façon invalide
     */
    public function chat(array $messages, array $options = []): LlmResponse;

    /**
     * Modèles disponibles chez le fournisseur.
     *
     * @return list<string>
     *
     * @throws LlmException si le serveur est injoignable
     */
    public function listModels(): array;

    /** Nom du modèle utilisé par défaut. */
    public function getModel(): string;
}
