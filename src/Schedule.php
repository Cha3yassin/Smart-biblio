<?php

namespace App;

use App\Message\LancerAgentAutomatiqueMessage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule as SymfonySchedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Tâches planifiées de l'application (transport « scheduler_default »).
 * Pour qu'elles tournent : php bin/console messenger:consume async scheduler_default
 */
#[AsSchedule]
class Schedule implements ScheduleProviderInterface
{
    private ?SymfonySchedule $schedule = null;
    private ?RecurringMessage $tourneeAgent = null;

    public function __construct(
        private CacheInterface $cache,
        private LockFactory $locks,
        /** Fréquence de la tournée de l'agent, au format cron (par défaut : toutes les heures, de 8 h à 18 h). */
        #[Autowire(env: 'AGENT_CRON')]
        private string $agentCron,
    ) {
    }

    public function getSchedule(): SymfonySchedule
    {
        if (null === $this->schedule) {
            // L'agent de relance fait sa tournée tout seul, à l'heure locale du serveur.
            $this->tourneeAgent = RecurringMessage::cron($this->agentCron, new LancerAgentAutomatiqueMessage(), new \DateTimeZone(date_default_timezone_get()));

            $this->schedule = (new SymfonySchedule())
                ->stateful($this->cache) // ensure missed tasks are executed
                ->processOnlyLastMissedRun(true) // ensure only last missed task is run
                // Si deux workers tournent, un seul déclenche la tâche.
                ->lock($this->locks->createLock('schedule-default'))
                ->add($this->tourneeAgent);
        }

        return $this->schedule;
    }

    /** Date de la prochaine tournée automatique de l'agent (affichée dans la page Agent IA). */
    public function prochaineTourneeAgent(\DateTimeImmutable $maintenant): ?\DateTimeImmutable
    {
        $this->getSchedule();

        return $this->tourneeAgent->getTrigger()->getNextRunDate($maintenant);
    }

    public function getAgentCron(): string
    {
        return $this->agentCron;
    }
}
