<?php

namespace App\AI\Llm;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface as HttpStatusExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client d'OpenRouter : une seule clé donne accès à de nombreux modèles d'IA (OpenAI, Google, Mistral…),
 * avec l'API « chat completions » au format OpenAI.
 * Documentation : https://openrouter.ai/docs/api-reference/chat-completion
 *
 * La clé OPENROUTER_API_KEY se met dans .env.local (jamais dans .env, qui est versionné).
 */
#[AsAlias(LlmClientInterface::class)]
final class OpenRouterClient implements LlmClientInterface
{
    public function __construct(
        private HttpClientInterface $http,
        #[Autowire(env: 'default::OPENROUTER_API_KEY')]
        private ?string $apiKey,
        #[Autowire(env: 'OPENROUTER_MODEL')]
        private string $model,
        #[Autowire(env: 'OPENROUTER_URL')]
        private string $baseUrl = 'https://openrouter.ai/api/v1',
        #[Autowire(env: 'int:OPENROUTER_TIMEOUT')]
        private int $timeout = 60,
        /** Plafond de tokens générés par réponse (une relance fait environ 100 à 200 tokens). */
        private int $maxTokens = 1500,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function chat(array $messages, array $options = []): LlmResponse
    {
        $payload = [
            'model' => $this->model,
            'messages' => $this->traduireMessages($messages),
            'temperature' => $options['temperature'] ?? 0.2,
            'max_tokens' => $options['max_tokens'] ?? $this->maxTokens,
        ];
        if (!empty($options['tools'])) {
            $payload['tools'] = $options['tools'];
        }
        if (isset($options['format'])) {
            // Sortie structurée : la réponse doit respecter exactement le schéma JSON.
            $payload['response_format'] = \is_array($options['format'])
                ? ['type' => 'json_schema', 'json_schema' => ['name' => 'reponse', 'strict' => true, 'schema' => self::schemaStrict($options['format'])]]
                : ['type' => 'json_object'];
        }

        // Observabilité : ce que le modèle reçoit exactement (niveau debug, visible dans var/log/dev.log).
        $this->logger?->debug('IA : requête', [
            'modele' => $this->model,
            'messages' => array_map(fn (array $m) => $m['role'].' : '.mb_substr((string) ($m['content'] ?? ''), 0, 1500), $messages),
            'outils' => array_map(fn (array $o) => $o['function']['name'] ?? '?', $options['tools'] ?? []),
        ]);

        $debut = hrtime(true);
        $data = $this->post('/chat/completions', $payload);
        $dureeMs = (int) ((hrtime(true) - $debut) / 1_000_000);

        if (isset($data['error'])) {
            throw new LlmException('Erreur du service d\'IA : '.($data['error']['message'] ?? json_encode($data['error'])));
        }
        $message = $data['choices'][0]['message'] ?? null;
        if (!\is_array($message)) {
            throw new LlmException('Réponse inattendue du service d\'IA : aucun message.');
        }

        $reponse = new LlmResponse(
            content: trim((string) ($message['content'] ?? '')),
            toolCalls: $this->lireAppelsOutils($message['tool_calls'] ?? []),
            model: (string) ($data['model'] ?? $this->model),
            dureeMs: $dureeMs,
            tokensPrompt: (int) ($data['usage']['prompt_tokens'] ?? 0),
            tokensReponse: (int) ($data['usage']['completion_tokens'] ?? 0),
        );
        $this->logger?->debug('IA : réponse', [
            'contenu' => mb_substr($reponse->content, 0, 500),
            'appels_outils' => array_map(fn (ToolCall $a) => $a->name, $reponse->toolCalls),
            'duree_ms' => $dureeMs,
        ]);

        return $reponse;
    }

    public function listModels(): array
    {
        try {
            $data = $this->http->request('GET', $this->url('/models'), ['timeout' => 15] + $this->auth())->toArray();
        } catch (HttpExceptionInterface $e) {
            throw $this->traduire($e);
        }

        return array_values(array_map(static fn (array $m) => (string) $m['id'], $data['data'] ?? []));
    }

    /**
     * Messages de l'application → format OpenAI : les arguments d'outils sont une chaîne JSON,
     * et chaque résultat d'outil cite l'id de l'appel (repris dans l'ordre si l'id manque).
     *
     * @return list<array<string, mixed>>
     */
    private function traduireMessages(array $messages): array
    {
        $sortie = [];
        $idsEnAttente = [];
        $n = 0;
        foreach ($messages as $m) {
            $contenu = (string) ($m['content'] ?? '');
            if ('assistant' === $m['role'] && !empty($m['tool_calls'])) {
                $appels = [];
                foreach ($m['tool_calls'] as $appel) {
                    $id = $appel['id'] ?? null ?: 'appel_'.++$n;
                    $arguments = $appel['function']['arguments'] ?? [];
                    $appels[] = ['id' => $id, 'type' => 'function', 'function' => [
                        'name' => $appel['function']['name'],
                        'arguments' => \is_string($arguments) ? $arguments : json_encode($arguments ?: new \stdClass(), \JSON_UNESCAPED_UNICODE),
                    ]];
                }
                $idsEnAttente = array_column($appels, 'id');
                $sortie[] = ['role' => 'assistant', 'content' => '' !== $contenu ? $contenu : null, 'tool_calls' => $appels];
            } elseif ('tool' === $m['role']) {
                $id = $m['tool_call_id'] ?? null;
                if ($id) {
                    $idsEnAttente = array_values(array_diff($idsEnAttente, [$id]));
                } else {
                    $id = array_shift($idsEnAttente) ?? 'appel_inconnu';
                }
                $sortie[] = ['role' => 'tool', 'tool_call_id' => $id, 'content' => $contenu];
            } else {
                $sortie[] = ['role' => $m['role'], 'content' => $contenu];
            }
        }

        return $sortie;
    }

    /**
     * @return list<ToolCall>
     */
    private function lireAppelsOutils(mixed $brut): array
    {
        if (!\is_array($brut)) {
            return [];
        }

        $appels = [];
        foreach ($brut as $appel) {
            $fonction = $appel['function'] ?? null;
            if (!\is_array($fonction) || !isset($fonction['name'])) {
                continue;
            }
            $arguments = $fonction['arguments'] ?? [];
            if (\is_string($arguments)) {
                $arguments = json_decode($arguments, true) ?? [];
            }
            $appels[] = new ToolCall((string) $fonction['name'], \is_array($arguments) ? $arguments : [], $appel['id'] ?? null);
        }

        return $appels;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function post(string $chemin, array $payload): array
    {
        if (!$this->apiKey) {
            throw new LlmException('Clé OpenRouter absente : ajoutez OPENROUTER_API_KEY=... dans .env.local.');
        }

        $debut = hrtime(true);
        try {
            return $this->http->request('POST', $this->url($chemin), $this->auth() + [
                'json' => $payload,
                'timeout' => $this->timeout,
                'max_duration' => $this->timeout,
            ])->toArray();
        } catch (HttpExceptionInterface $e) {
            $secondes = (hrtime(true) - $debut) / 1e9;

            throw $this->traduire($e, $secondes >= $this->timeout * 0.95);
        }
    }

    /** @return array<string, mixed> */
    private function auth(): array
    {
        return [
            'auth_bearer' => (string) $this->apiKey,
            // En-têtes facultatifs d'OpenRouter : nom de l'application dans son tableau de bord.
            'headers' => ['X-Title' => 'Smart Library'],
        ];
    }

    /** Transforme une erreur HTTP en message compréhensible, avec la solution. */
    private function traduire(HttpExceptionInterface $e, bool $delaiAtteint = false): LlmException
    {
        if ($e instanceof TransportExceptionInterface) {
            $texte = strtolower($e->getMessage());

            return new LlmException($delaiAtteint || str_contains($texte, 'timeout') || str_contains($texte, 'timed out') || str_contains($texte, 'duration')
                ? sprintf('Le service d\'IA n\'a pas répondu en %d s.', $this->timeout)
                : 'Le service d\'IA est injoignable (connexion Internet ?).', previous: $e);
        }

        if ($e instanceof HttpStatusExceptionInterface) {
            $reponse = $e->getResponse();
            $erreur = json_decode($reponse->getContent(false), true)['error']['message'] ?? $e->getMessage();

            return new LlmException(match ($reponse->getStatusCode()) {
                401 => 'Clé OpenRouter refusée : vérifiez OPENROUTER_API_KEY dans .env.local.',
                402 => 'Crédit OpenRouter épuisé : ajoutez du crédit sur https://openrouter.ai/settings/credits.',
                404 => sprintf('Modèle « %s » introuvable sur OpenRouter : vérifiez OPENROUTER_MODEL.', $this->model),
                429 => 'Trop de requêtes vers le service d\'IA : réessayez dans un instant.',
                default => 'Erreur du service d\'IA : '.$erreur,
            }, previous: $e);
        }

        return new LlmException('Réponse illisible du service d\'IA : '.$e->getMessage(), previous: $e);
    }

    /** La sortie structurée stricte exige additionalProperties: false et tous les champs dans « required ». */
    private static function schemaStrict(array $schema): array
    {
        if (($schema['type'] ?? null) === 'object') {
            $schema['additionalProperties'] = false;
            $schema['required'] = array_keys($schema['properties'] ?? []);
            foreach ($schema['properties'] ?? [] as $nom => $sous) {
                $schema['properties'][$nom] = \is_array($sous) ? self::schemaStrict($sous) : $sous;
            }
        }
        if (isset($schema['items']) && \is_array($schema['items'])) {
            $schema['items'] = self::schemaStrict($schema['items']);
        }

        return $schema;
    }

    private function url(string $chemin): string
    {
        return rtrim($this->baseUrl, '/').$chemin;
    }
}
