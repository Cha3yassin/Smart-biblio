<?php

namespace App\Command;

use App\AI\Agent\AgentRunner;
use App\Entity\AgentRun;
use App\Enum\ActionAgent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:agent:run', description: 'Lance l\'agent de relance maintenant, dans ce terminal (simulation par défaut).')]
final class AgentRunCommand
{
    public function __construct(
        private AgentRunner $agent,
        private EntityManagerInterface $em,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Mode réel : les messages sont envoyés (sinon ils sont seulement enregistrés)')] bool $reel = false,
    ): int {
        $run = new AgentRun('cli', !$reel, $this->clock->now());
        $this->em->persist($run);
        $this->em->flush();

        $io->title(sprintf('Agent de relance – exécution n°%d (%s)', $run->getId(), $reel ? 'réelle' : 'simulation'));
        $io->text("L'IA analyse chaque cas : quelques secondes par emprunt...");

        $this->agent->executer($run);

        foreach ($run->getJournal() as $ligne) {
            $io->text(sprintf('<comment>%s</comment> [%s] %s', $ligne['t'], $ligne['type'], $ligne['texte']));
        }

        foreach ($run->getDecisions() as $d) {
            $io->section(sprintf('%s – « %s »', $d->getAdherent()->getNomComplet(), $d->getEmprunt()->getLivre()->getTitre()));
            $io->definitionList(
                ['Niveau' => $d->getNiveau()->libelle().sprintf(' (%d j de retard)', $d->getJoursDeRetard())],
                ["Proposé par l'IA" =>$d->getActionProposee()?->value ?? '—'],
                ['Action retenue' => $d->getAction()->libelle()],
                ['Source' => 'llm' === $d->getSource() ? 'IA' : 'règles PHP (repli)'],
                ['Justification' => $d->getJustification()],
                ['Message' => $d->getMessage() ?? '—'],
                ['Envoi' => $d->getEnvoi().($d->getCanal() ? ' via '.$d->getCanal() : '')],
            );
            foreach ($d->getCorrections() as $correction) {
                $io->warning('Validation : '.$correction);
            }
        }

        if (AgentRun::ECHOUE === $run->getStatut()) {
            $io->error($run->getErreur());

            return Command::FAILURE;
        }

        $relances = \count(array_filter($run->getDecisions()->toArray(), fn ($d) => ActionAgent::Relancer === $d->getAction()));
        $io->success(sprintf('%d décision(s), dont %d relance(s), en %d s.', $run->getDecisions()->count(), $relances, $run->getDureeSecondes() ?? 0));

        return Command::SUCCESS;
    }
}
