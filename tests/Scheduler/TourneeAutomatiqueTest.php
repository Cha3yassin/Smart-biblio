<?php

namespace App\Tests\Scheduler;

use App\AI\Llm\LlmClientInterface;
use App\Entity\AgentRun;
use App\Message\LancerAgentAutomatiqueMessage;
use App\MessageHandler\LancerAgentAutomatiqueHandler;
use App\Repository\AgentRunRepository;
use App\Schedule;
use App\Tests\AI\FakeLlmClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class TourneeAutomatiqueTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
        static::getContainer()->set(LlmClientInterface::class, new FakeLlmClient());
        $em = static::getContainer()->get(EntityManagerInterface::class);
        // Repartir d'un état sans exécution en cours ni emprunt en retard.
        $em->createQuery("UPDATE App\Entity\AgentRun r SET r.statut = 'termine' WHERE r.statut IN ('en_attente', 'en_cours')")->execute();
        $em->createQuery('UPDATE App\Entity\Emprunt e SET e.dateRetourReelle = e.dateRetourPrevue WHERE e.dateRetourReelle IS NULL')->execute();
    }

    public function testLePlanningDeclencheLAgentSelonLaFrequenceConfiguree(): void
    {
        /** @var Schedule $schedule */
        $schedule = static::getContainer()->get(Schedule::class);
        $recurrents = $schedule->getSchedule()->getRecurringMessages();

        self::assertCount(1, $recurrents);
        self::assertSame('0 8 * * *', $schedule->getAgentCron());

        // Une fois par jour à 8 h : 10 h 20 → le lendemain 8 h ; 7 h 30 → le jour même 8 h.
        $tz = new \DateTimeZone(date_default_timezone_get());
        self::assertSame('2026-11-25 08:00', $schedule->prochaineTourneeAgent(new \DateTimeImmutable('2026-11-24 10:20', $tz))->format('Y-m-d H:i'));
        self::assertSame('2026-11-24 08:00', $schedule->prochaineTourneeAgent(new \DateTimeImmutable('2026-11-24 07:30', $tz))->format('Y-m-d H:i'));
    }

    public function testLaTourneeCreeUneExecutionAutomatique(): void
    {
        $avant = static::getContainer()->get(AgentRunRepository::class)->count([]);

        static::getContainer()->get(LancerAgentAutomatiqueHandler::class)(new LancerAgentAutomatiqueMessage());

        $runs = static::getContainer()->get(AgentRunRepository::class);
        self::assertSame($avant + 1, $runs->count([]));
        $run = $runs->findOneBy([], ['id' => 'DESC']);
        self::assertSame('scheduler', $run->getDeclencheur());
        self::assertTrue($run->isSimulation());
        self::assertSame(AgentRun::TERMINE, $run->getStatut());
    }

    public function testUneExecutionBloqueeParUnCrashNeBloquePlusLAgent(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        // Demande prise par un worker qui a planté il y a 20 minutes : elle est restée « en attente ».
        $bloquee = new AgentRun('manuel', true, new \DateTimeImmutable('-20 minutes'));
        $em->persist($bloquee);
        $em->flush();

        static::getContainer()->get(LancerAgentAutomatiqueHandler::class)(new LancerAgentAutomatiqueMessage());

        $em->refresh($bloquee);
        self::assertSame(AgentRun::ECHOUE, $bloquee->getStatut());
        self::assertStringContainsString('Abandonnée', $bloquee->getErreur());
        $derniere = static::getContainer()->get(AgentRunRepository::class)->findOneBy([], ['id' => 'DESC']);
        self::assertSame('scheduler', $derniere->getDeclencheur());
        self::assertSame(AgentRun::TERMINE, $derniere->getStatut());
    }

    public function testLaTourneeEstSauteeSiUneExecutionEstDejaEnCours(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $enCours = new AgentRun('manuel', true, new \DateTimeImmutable());
        $em->persist($enCours);
        $em->flush();
        $avant = static::getContainer()->get(AgentRunRepository::class)->count([]);

        static::getContainer()->get(LancerAgentAutomatiqueHandler::class)(new LancerAgentAutomatiqueMessage());

        self::assertSame($avant, static::getContainer()->get(AgentRunRepository::class)->count([]));
    }
}
