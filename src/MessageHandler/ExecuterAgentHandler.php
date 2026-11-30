<?php

namespace App\MessageHandler;

use App\AI\Agent\AgentRunner;
use App\Message\ExecuterAgentMessage;
use App\Repository\AgentRunRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ExecuterAgentHandler
{
    public function __construct(
        private AgentRunRepository $runs,
        private AgentRunner $agent,
    ) {
    }

    public function __invoke(ExecuterAgentMessage $message): void
    {
        $run = $this->runs->find($message->runId);
        // Exécution supprimée ou déjà traitée : rien à faire (évite de la rejouer deux fois).
        if (null === $run || !$run->isActif()) {
            return;
        }

        $this->agent->executer($run);
    }
}
