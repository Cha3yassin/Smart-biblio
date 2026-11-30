<?php

namespace App\Message;

/** Demande d'exécution de l'agent, traitée en arrière-plan par le worker Messenger. */
final readonly class ExecuterAgentMessage
{
    public function __construct(public int $runId)
    {
    }
}
