<?php

namespace App\Command;

use App\Entity\AgentDecision;
use App\Enum\ActionAgent;
use App\Repository\AgentDecisionRepository;
use App\Service\EmailRelance;
use App\Service\EnvoiImpossibleException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Vérifie l'envoi des e-mails : prend le dernier rappel préparé par l'agent et l'envoie, avec le vrai modèle,
 * à l'adresse donnée (jamais à l'adhérent). Sujet préfixé par [TEST].
 */
#[AsCommand(name: 'app:email:test', description: 'Envoie le dernier rappel de l\'agent à une adresse de test (pas à l\'adhérent).')]
final class EmailTestCommand
{
    public function __construct(
        private AgentDecisionRepository $decisions,
        private EmailRelance $emails,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Adresse qui reçoit l\'e-mail de test')] string $adresse): int
    {
        if (!filter_var($adresse, \FILTER_VALIDATE_EMAIL)) {
            $io->error(sprintf('« %s » n\'est pas une adresse e-mail valide.', $adresse));

            return Command::FAILURE;
        }
        if (!$this->emails->estConfigure()) {
            $io->error('Aucun serveur d\'e-mail configuré : mettez MAILER_DSN dans .env.local.');

            return Command::FAILURE;
        }

        $decision = $this->decisions->findOneBy(['action' => ActionAgent::Relancer], ['id' => 'DESC']);
        if (!$decision instanceof AgentDecision) {
            $io->error('Aucun rappel préparé par l\'agent pour l\'instant. Lancez d\'abord l\'agent.');

            return Command::FAILURE;
        }

        try {
            $this->emails->envoyer($decision, $adresse);
        } catch (EnvoiImpossibleException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf(
            'E-mail de test envoyé à %s : le rappel préparé pour %s (« %s »).',
            $adresse,
            $decision->getAdherent()->getNomComplet(),
            $decision->getEmprunt()->getLivre()->getTitre(),
        ));

        return Command::SUCCESS;
    }
}
