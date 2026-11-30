<?php

namespace App\Command;

use App\AI\Llm\LlmClientInterface;
use App\AI\Llm\LlmException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Vérifie en 3 tests que le modèle d'IA (via OpenRouter) est prêt pour l'agent. */
#[AsCommand(name: 'app:ai:check', description: 'Vérifie que le modèle d\'IA répond, en texte et en JSON.')]
final class AiCheckCommand
{
    public function __construct(private LlmClientInterface $llm)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->title('Diagnostic de l\'IA');
        $io->text(sprintf('Modèle configuré : <info>%s</info> (variable OPENROUTER_MODEL)', $this->llm->getModel()));

        // 1. Le service répond-il, et le modèle existe-t-il ?
        $io->section('1. Service d\'IA');
        try {
            $modeles = $this->llm->listModels();
        } catch (LlmException $e) {
            $io->error($e->getMessage());
            $io->text('Vérifiez la connexion Internet et la clé dans .env.local : <comment>OPENROUTER_API_KEY=...</comment>');

            return Command::FAILURE;
        }
        $io->text(sprintf('%d modèles disponibles.', \count($modeles)));

        if (!\in_array($this->llm->getModel(), $modeles, true)) {
            $io->error(sprintf('Le modèle « %s » n\'existe pas chez le fournisseur.', $this->llm->getModel()));
            $io->text('Choisissez un modèle sur https://openrouter.ai/models et mettez son nom dans <comment>OPENROUTER_MODEL</comment>.');

            return Command::FAILURE;
        }
        $io->success('Service joignable, modèle disponible.');

        // 2. Réponse en texte libre (en français) : vérifie aussi la clé.
        $io->section('2. Réponse en texte');
        try {
            $r = $this->llm->chat([
                ['role' => 'system', 'content' => 'Tu es l\'assistant d\'une bibliothèque. Réponds en français, en une seule phrase.'],
                ['role' => 'user', 'content' => 'Présente-toi.'],
            ], ['temperature' => 0.6]);
        } catch (LlmException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        $io->text('« '.$r->content.' »');
        $io->text(sprintf('<comment>%d ms, %d tokens générés</comment>', $r->dureeMs, $r->tokensReponse));

        // 3. Sortie structurée : l'agent en a besoin pour ses décisions.
        $io->section('3. Réponse JSON structurée');
        try {
            $r = $this->llm->chat([
                ['role' => 'user', 'content' => 'Un livre emprunté devait être rendu il y a 4 jours. Faut-il relancer l\'adhérent ? Réponds selon le schéma.'],
            ], ['format' => [
                'type' => 'object',
                'properties' => [
                    'relancer' => ['type' => 'boolean'],
                    'raison' => ['type' => 'string'],
                ],
                'required' => ['relancer', 'raison'],
            ]]);
            $json = $r->json();
        } catch (LlmException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        $io->text(json_encode($json, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE));

        if (!\is_bool($json['relancer'] ?? null) || !\is_string($json['raison'] ?? null)) {
            $io->warning('JSON reçu, mais il ne respecte pas le schéma demandé. Essayez un autre modèle.');

            return Command::FAILURE;
        }

        $io->success(sprintf('L\'IA est prête pour l\'agent (%d ms).', $r->dureeMs));

        return Command::SUCCESS;
    }
}
