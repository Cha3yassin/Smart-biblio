<?php

namespace App\AI\Reasoning;

use App\AI\Agent\AgentContext;
use App\AI\Llm\LlmClientInterface;
use App\AI\Llm\LlmException;
use App\AI\Tools\ToolRegistry;
use App\Enum\ActionAgent;

/**
 * Fait raisonner le LLM sur une situation de relance, en deux temps :
 *  1. Analyse : il lit les faits et sa mémoire, et peut appeler des outils (lecture, ou proposition de suivi).
 *  2. Décision : il répond obligatoirement en JSON (action, justification, message, fait à retenir).
 * Il ne fait que PROPOSER : la décision est ensuite validée par ActionValidator.
 */
class ReasoningEngine
{
    /** Nombre maximum d'allers-retours d'outils, pour borner le temps et le coût. */
    public const MAX_TOURS_OUTILS = 3;

    public function __construct(
        private LlmClientInterface $llm,
        private ToolRegistry $outils,
    ) {
    }

    /**
     * @param callable(string $type, string $texte, array $donnees): void $journal
     *
     * @return array{proposition: array<mixed>, dureeMs: int}
     *
     * @throws LlmException si le modèle ne répond pas ou répond un JSON invalide
     */
    public function proposer(AgentContext $contexte, callable $journal): array
    {
        $situation = $contexte->situation;
        $dureeMs = 0;
        $faits = $situation->faits() + ['memoire_sur_l_adherent' => $contexte->souvenirs ?: ['aucun souvenir']];
        $messages = [
            ['role' => 'system', 'content' => $this->consignes()],
            ['role' => 'user', 'content' => "Voici la situation (données de la bibliothèque, exactes) :\n".json_encode($faits, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES)."\n\nAnalyse la situation. Utilise un outil seulement s'il t'apporte une information utile."],
        ];

        // 1. Analyse, avec outils.
        for ($tour = 0; $tour < self::MAX_TOURS_OUTILS; ++$tour) {
            $reponse = $this->llm->chat($messages, ['tools' => $this->outils->definitions(AgentContext::RELANCE), 'temperature' => 0.2]);
            $dureeMs += $reponse->dureeMs;

            if (!$reponse->demandeDesOutils()) {
                if ('' !== $reponse->content) {
                    $messages[] = ['role' => 'assistant', 'content' => $reponse->content];
                }
                break;
            }

            $messages[] = $reponse->messageAssistant();
            foreach ($reponse->toolCalls as $appel) {
                $resultat = $this->outils->executer($appel->name, $contexte, $appel->arguments);
                $journal('outil', sprintf('Le modèle utilise « %s »%s', $appel->name, $appel->arguments ? ' avec '.json_encode($appel->arguments, \JSON_UNESCAPED_UNICODE) : ''), $resultat);
                $messages[] = ['role' => 'tool', 'tool_call_id' => $appel->id, 'tool_name' => $appel->name, 'content' => json_encode($resultat, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES)];
            }
        }

        // 2. Décision structurée.
        $messages[] = ['role' => 'user', 'content' => 'Donne maintenant ta décision finale au format JSON demandé. Rappel : action parmi '.implode(', ', array_map(fn (ActionAgent $a) => $a->value, $situation->actionsPermises)).'.'];
        $reponse = $this->llm->chat($messages, ['format' => $this->schema($contexte), 'temperature' => 0.3]);
        $dureeMs += $reponse->dureeMs;

        return ['proposition' => $reponse->json(), 'dureeMs' => $dureeMs];
    }

    private function consignes(): string
    {
        return <<<'TXT'
            Tu es l'agent de relance d'une bibliothèque universitaire. Pour un emprunt donné, tu choisis une action et tu rédiges le message.

            Règles impératives :
            - Choisis UNIQUEMENT une action présente dans « actions_autorisees ».
              relancer = message à l'adhérent ; attendre = ne rien envoyer ; escalader = signaler le cas au bibliothécaire.
            - Utilise uniquement les faits fournis. N'invente aucune date, aucune amende, aucun montant, aucun lien.
            - Tiens compte de « memoire_sur_l_adherent » (ce que tu sais déjà de lui) pour adapter ton choix et ton ton.
            - Si tu décides d'attendre, utilise l'outil « planifier_suivi » pour dire dans combien de jours revoir le cas.
            - Si tu relances : message en français, 2 ou 3 phrases, poli, qui commence par « Bonjour » suivi du prénom,
              cite le titre exact du livre entre « » et la date de retour prévue, et se termine par « La bibliothèque ».
              Adapte le ton : rappel amical avant l'échéance, plus ferme si le retard est important.
            - Si tu escalades : le message est une note courte pour le bibliothécaire qui résume le cas (cite le titre du livre).
            - Justification : 1 ou 2 phrases en français qui expliquent ton choix.
            - « fait_a_retenir » : une observation utile pour plus tard sur cet adhérent (une phrase, sans email ni téléphone), ou une chaîne vide.
            TXT;
    }

    /** Schéma JSON imposé au modèle : l'action est limitée aux valeurs autorisées. */
    private function schema(AgentContext $contexte): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => ['type' => 'string', 'enum' => array_map(fn (ActionAgent $a) => $a->value, $contexte->situation->actionsPermises)],
                'justification' => ['type' => 'string'],
                'message' => ['type' => 'string'],
                'fait_a_retenir' => ['type' => 'string'],
            ],
            'required' => ['action', 'justification', 'message', 'fait_a_retenir'],
        ];
    }
}
