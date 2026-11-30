<?php

namespace App\Tests\Command;

use App\Entity\AgentDecision;
use App\Entity\AgentRun;
use App\Entity\Editeur;
use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Enum\ActionAgent;
use App\Enum\NiveauRelance;
use App\Tests\UtilisateursTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/** app:email:test envoie le dernier rappel de l'agent à une adresse de test, jamais à l'adhérent. */
class EmailTestCommandTest extends KernelTestCase
{
    use UtilisateursTrait;

    public function testLeRappelPartALAdresseDeTestEtPasALAdherent(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $adherent = $this->creerUtilisateur();
        $editeur = (new Editeur())->setNomEditeur('Ed')->setPays('TN')->setAdresse('Tunis')->setTelephone('0');
        $livre = (new Livre())->setTitre('Livre e-mail '.uniqid())->setIsbn(substr(str_pad((string) random_int(0, \PHP_INT_MAX), 13, '0'), 0, 13))
            ->setNbPages(10)->setPrix(1)->setNbExemplaires(2)->setDateEdition(new \DateTime('2020-01-01'))->setEditeur($editeur);
        $prevu = new \DateTimeImmutable('today -3 days');
        $emprunt = (new Emprunt())->setLivre($livre)->setAdherent($adherent)->setDateEmprunt($prevu->modify('-15 days'))->setDateRetourPrevue($prevu);
        $run = new AgentRun('cli', true, new \DateTimeImmutable());
        $decision = new AgentDecision($run, $emprunt, NiveauRelance::Retard1, 3, new \DateTimeImmutable());
        $decision->decider(ActionAgent::Relancer, ActionAgent::Relancer, 'Retard.', 'Bonjour, merci de rapporter le livre. La bibliothèque', 'llm', [], 500);
        foreach ([$editeur, $livre, $emprunt, $run, $decision] as $o) {
            $em->persist($o);
        }
        $em->flush();

        $tester = new CommandTester((new Application(self::$kernel))->find('app:email:test'));
        $tester->execute(['adresse' => 'test@bibliotheque.local']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'To', 'test@bibliotheque.local');
        self::assertStringStartsWith('[TEST] ', $email->getSubject());
        self::assertSame([], array_filter($email->getTo(), fn ($a) => $a->getAddress() === $adherent->getEmail()), 'L\'adhérent ne reçoit rien.');
    }

    public function testAdresseInvalideRefusee(): void
    {
        self::bootKernel();
        $tester = new CommandTester((new Application(self::$kernel))->find('app:email:test'));
        $tester->execute(['adresse' => 'pas-une-adresse']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertEmailCount(0);
    }
}
