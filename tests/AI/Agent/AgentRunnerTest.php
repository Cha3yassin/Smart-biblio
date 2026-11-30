<?php

namespace App\Tests\AI\Agent;

use App\AI\Agent\AgentRunner;
use App\AI\Llm\LlmClientInterface;
use App\AI\Llm\LlmException;
use App\AI\Llm\LlmResponse;
use App\AI\Llm\ToolCall;
use App\Entity\AgentDecision;
use App\Entity\AgentRun;
use App\Entity\Editeur;
use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\User;
use App\Enum\ActionAgent;
use App\Enum\CanalNotification;
use App\Tests\AI\FakeLlmClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/** Cycle complet de l'agent avec une vraie base de test et un faux LLM. */
class AgentRunnerTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private FakeLlmClient $llm;

    protected function setUp(): void
    {
        self::bootKernel();
        // Une date future et propre à ce test, pour ne voir que nos emprunts.
        static::getContainer()->set(ClockInterface::class, new MockClock('2040-03-20 09:00:00'));
        $this->llm = new FakeLlmClient();
        static::getContainer()->set(LlmClientInterface::class, $this->llm);
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        // Les emprunts en retard créés par d'autres tests ne doivent pas être traités ici.
        $this->em->createQuery('UPDATE App\Entity\Emprunt e SET e.dateRetourReelle = e.dateRetourPrevue WHERE e.dateRetourReelle IS NULL')->execute();
    }

    private function lancer(bool $simulation = true): AgentRun
    {
        $run = new AgentRun('cli', $simulation, new \DateTimeImmutable('2040-03-20 09:00'));
        $this->em->persist($run);
        $this->em->flush();
        static::getContainer()->get(AgentRunner::class)->executer($run);

        return $run;
    }

    public function testRelanceDecideeParLeModeleAvecOutils(): void
    {
        $emprunt = $this->emprunt('2040-03-15', consentement: true); // 5 jours de retard
        $message = sprintf('Bonjour Sami, le livre « %s » devait être rendu le 15/03/2040. Merci de le rapporter rapidement. La bibliothèque', $emprunt->getLivre()->getTitre());
        $this->llm->repondra(
            new LlmResponse('', [new ToolCall('historique_adherent')], dureeMs: 1000),
            new LlmResponse('Premier retard de cet adhérent.', dureeMs: 800),
            new LlmResponse(json_encode(['action' => 'relancer', 'justification' => 'Retard de 5 jours, premier retard : relance ferme mais polie.', 'message' => $message]), dureeMs: 1200),
        );

        $run = $this->lancer();

        self::assertSame(AgentRun::TERMINE, $run->getStatut());
        self::assertCount(1, $run->getDecisions());
        $d = $run->getDecisions()->first();
        self::assertSame(ActionAgent::Relancer, $d->getAction());
        self::assertSame('llm', $d->getSource());
        self::assertSame($message, $d->getMessage());
        self::assertSame('simule', $d->getEnvoi());
        self::assertSame('email', $d->getCanal());
        self::assertEmailCount(0, message: 'En simulation, aucun e-mail ne part.');
        self::assertSame(3000, $d->getDureeMs());
        self::assertStringContainsString('historique_adherent', json_encode($run->getJournal(), \JSON_UNESCAPED_UNICODE));

        // Le LLM n'a reçu que les actions autorisées, et pas l'email de l'adhérent.
        $premierAppel = json_encode($this->llm->appels[0]['messages'], \JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('relancer', $premierAppel);
        self::assertStringNotContainsString($emprunt->getAdherent()->getEmail(), $premierAppel);
    }

    public function testEnModeReelLeRappelPartParEmail(): void
    {
        $emprunt = $this->emprunt('2040-03-15', consentement: true); // 5 jours de retard
        $message = sprintf('Bonjour Sami, le livre « %s » devait être rendu le 15/03/2040. Merci de le rapporter rapidement. La bibliothèque', $emprunt->getLivre()->getTitre());
        $this->llm->repondra(
            new LlmResponse('Analyse.'),
            new LlmResponse(json_encode(['action' => 'relancer', 'justification' => 'Retard de 5 jours.', 'message' => $message])),
        );

        $run = $this->lancer(simulation: false);

        $d = $run->getDecisions()->first();
        self::assertSame(AgentDecision::ENVOI_FAIT, $d->getEnvoi());
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'To', $emprunt->getAdherent()->getEmail());
        self::assertEmailHeaderSame($email, 'Subject', sprintf('Retour en retard : « %s »', $emprunt->getLivre()->getTitre()));
        // Le corps contient le message validé et le récapitulatif tiré de la base.
        self::assertEmailTextBodyContains($email, $message);
        self::assertEmailHtmlBodyContains($email, '15/03/2040');
        self::assertStringContainsString('E-mail envoyé à', json_encode($run->getJournal(), \JSON_UNESCAPED_UNICODE));
    }

    public function testAntiDoublonLeMemeEmpruntNestPasRelanceDeuxFois(): void
    {
        $emprunt = $this->emprunt('2040-03-15', consentement: true);
        $this->llm->repondra(
            new LlmResponse('Analyse.'),
            new LlmResponse(json_encode(['action' => 'relancer', 'justification' => 'Retard.', 'message' => sprintf('Bonjour Sami, merci de rendre « %s ». Il est en retard. La bibliothèque', $emprunt->getLivre()->getTitre())])),
        );
        $this->lancer();

        $deuxieme = $this->lancer(); // aucune réponse préparée : si le LLM était appelé, le test échouerait

        self::assertCount(0, $deuxieme->getDecisions());
        self::assertStringContainsString('déjà traité', json_encode($deuxieme->getJournal(), \JSON_UNESCAPED_UNICODE));
    }

    public function testModeleEnPanneRepliSurLesRegles(): void
    {
        $this->emprunt('2040-03-18', consentement: true);
        $this->llm->repondra(new LlmException("Le service d'IA est injoignable."));

        $run = $this->lancer();

        self::assertSame(AgentRun::TERMINE, $run->getStatut());
        $d = $run->getDecisions()->first();
        self::assertSame('repli', $d->getSource());
        self::assertSame(ActionAgent::Relancer, $d->getAction());
        self::assertStringContainsString('Sami', $d->getMessage());
    }

    public function testSansConsentementLeModeleNePeutPasImposerUneRelance(): void
    {
        $emprunt = $this->emprunt('2040-03-18', consentement: false);
        $this->llm->repondra(
            new LlmResponse('Analyse.'),
            new LlmResponse(json_encode(['action' => 'relancer', 'justification' => 'Je veux relancer.', 'message' => sprintf('Bonjour Sami, rendez « %s » vite. La bibliothèque', $emprunt->getLivre()->getTitre())])),
        );

        $run = $this->lancer();

        $d = $run->getDecisions()->first();
        self::assertSame(ActionAgent::Relancer, $d->getActionProposee());
        self::assertNotSame(ActionAgent::Relancer, $d->getAction());
        self::assertSame('aucun', $d->getEnvoi());
        self::assertNotEmpty($d->getCorrections());
    }

    private function emprunt(string $prevu, bool $consentement): Emprunt
    {
        $adherent = (new User())->setEmail(uniqid('agent', true).'@test.local')->setPrenom('Sami')->setNom('Test')->setPassword('x')
            ->setConsentementRelances($consentement)->setWhatsapp('+21650000001')->setCanalPrefere(CanalNotification::WhatsApp);
        $editeur = (new Editeur())->setNomEditeur('Ed')->setPays('TN')->setAdresse('Tunis')->setTelephone('0');
        $livre = (new Livre())->setTitre('Livre agent '.uniqid())->setIsbn(substr(str_pad((string) random_int(0, PHP_INT_MAX), 13, '0'), 0, 13))
            ->setNbPages(10)->setPrix(1)->setNbExemplaires(2)->setDateEdition(new \DateTime('2020-01-01'))->setEditeur($editeur);
        $prevuLe = new \DateTimeImmutable($prevu);
        $emprunt = (new Emprunt())->setLivre($livre)->setAdherent($adherent)->setDateEmprunt($prevuLe->modify('-15 days'))->setDateRetourPrevue($prevuLe);
        foreach ([$adherent, $editeur, $livre, $emprunt] as $o) {
            $this->em->persist($o);
        }
        $this->em->flush();

        return $emprunt;
    }
}
