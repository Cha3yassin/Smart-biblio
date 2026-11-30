<?php

namespace App\MessageHandler;

use App\AI\Agent\AgentRunner;
use App\Entity\AgentRun;
use App\Message\LancerAgentAutomatiqueMessage;
use App\Repository\AgentRunRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Exécution automatique de l'agent, déclenchée par le planificateur, sans intervention humaine. */
#[AsMessageHandler]
final class LancerAgentAutomatiqueHandler
{
    public function __construct(
        private AgentRunRepository $runs,
        private AgentRunner $agent,
        private EntityManagerInterface $em,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        /** Simulation ou envoi réel des e-mails, selon AGENT_SIMULATION_AUTO (simulation par défaut). */
        #[Autowire(param: 'app.agent.simulation_automatique')]
        private bool $simulation,
    ) {
    }

    public function __invoke(LancerAgentAutomatiqueMessage $message): void
    {
        // Une exécution bloquée par un ancien crash ne doit pas empêcher la tournée.
        if ($abandonnes = $this->runs->abandonnerLesRunsBloques($this->clock->now())) {
            $this->logger->warning(sprintf('Agent : %d exécution(s) bloquée(s) marquée(s) abandonnée(s).', $abandonnes));
        }

        // Si une exécution (bouton ou précédente tournée) n'est pas finie, on saute ce tour plutôt que d'empiler.
        if ($this->runs->existeUnRunActif()) {
            $this->logger->info('Agent : tournée automatique sautée, une exécution est déjà en cours.');

            return;
        }

        $run = new AgentRun('scheduler', $this->simulation, $this->clock->now());
        $this->em->persist($run);
        $this->em->flush();

        $this->agent->executer($run);
    }
}
