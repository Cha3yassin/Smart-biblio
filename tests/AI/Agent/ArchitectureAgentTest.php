<?php

namespace App\Tests\AI\Agent;

use App\AI\Agent\AgentContext;
use App\AI\Agent\AgentRunner;
use App\AI\Memory\MemoryStore;
use App\AI\Llm\LlmClientInterface;
use App\AI\Llm\LlmResponse;
use App\AI\Llm\ToolCall;
use App\AI\Tools\ToolRegistry;
use App\Entity\AgentMemory;
use App\Entity\AgentRun;
use App\Entity\AgentSuivi;
use App\Entity\Editeur;
use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\Notification;
use App\Entity\User;
use App\Enum\ActionAgent;
use App\Enum\CanalNotification;
use App\Repository\AgentMemoryRepository;
use App\Repository\AgentSuiviRepository;
use App\Tests\AI\FakeLlmClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/** Étape 3 : plan d'action, outils avec paramètres, suivis planifiés et mémoire. */
class ArchitectureAgentTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private FakeLlmClient $llm;
    private MockClock $clock;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->clock = new MockClock('2041-05-20 09:00:00');
        static::getContainer()->set(ClockInterface::class, $this->clock);
        $this->llm = new FakeLlmClient();
        static::getContainer()->set(LlmClientInterface::class, $this->llm);
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->createQuery('UPDATE App\Entity\Emprunt e SET e.dateRetourReelle = e.dateRetourPrevue WHERE e.dateRetourReelle IS NULL')->execute();
    }

    public function testLePlanTraiteLesCasLesPlusGravesDAbord(): void
    {
        $leger = $this->emprunt('2041-05-18');   // 2 j de retard
        $grave = $this->emprunt('2041-05-08');   // 12 j de retard
        $this->llm->repondra(
            new LlmResponse('Analyse.'), new LlmResponse(json_encode(['action' => 'escalader', 'justification' => 'Retard grave.', 'message' => sprintf('Cas grave : « %s ».', $grave->getLivre()->getTitre()), 'fait_a_retenir' => ''])),
            new LlmResponse('Analyse.'), new LlmResponse(json_encode(['action' => 'attendre', 'justification' => 'Léger.', 'message' => '', 'fait_a_retenir' => ''])),
        );

        $run = $this->lancer();

        $etapes = $run->getPlan()['etapes'];
        self::assertCount(2, $etapes);
        self::assertStringContainsString($grave->getLivre()->getTitre(), $etapes[0]['emprunt']);
        self::assertStringContainsString($leger->getLivre()->getTitre(), $etapes[1]['emprunt']);
        self::assertContains('emprunts_en_retard', $etapes[0]['outils_conseilles']);

        // Le signalement crée une notification pour le bibliothécaire ; l'attente, non.
        $notifications = $this->em->getRepository(Notification::class)->findBy(['decision' => $run->getDecisions()->toArray()]);
        self::assertCount(1, $notifications);
        self::assertSame($grave->getId(), $notifications[0]->getEmprunt()->getId());
        self::assertStringContainsString('12 jours de retard', $notifications[0]->getTexte());
        self::assertFalse($notifications[0]->isLue());
    }

    public function testLeModelePlanifieUnSuiviEtLEmpruntEstMisEnPause(): void
    {
        $emprunt = $this->emprunt('2041-05-18');
        $this->llm->repondra(
            new LlmResponse('', [new ToolCall('planifier_suivi', ['dans_jours' => 3, 'raison' => 'Laisser le temps de rapporter le livre.'])]),
            new LlmResponse('Suivi planifié.'),
            new LlmResponse(json_encode(['action' => 'attendre', 'justification' => 'Retard léger : on laisse 3 jours.', 'message' => '', 'fait_a_retenir' => 'Premier retard, ton cordial à privilégier.'])),
        );

        $run = $this->lancer();

        $suivi = static::getContainer()->get(AgentSuiviRepository::class)->enAttentePour($emprunt);
        self::assertNotNull($suivi);
        self::assertSame('2041-05-23', $suivi->getPrevuLe()->format('Y-m-d'));
        self::assertSame('llm', $suivi->getSource());
        self::assertSame(ActionAgent::Attendre, $run->getDecisions()->first()->getAction());

        // Prochaine tournée le lendemain : en pause, aucun appel au modèle (aucune réponse préparée).
        $this->clock->modify('+1 day');
        $suivante = $this->lancer();
        self::assertCount(0, $suivante->getDecisions());
        self::assertStringContainsString('suivi prévu le 23/05/2041', json_encode($suivante->getJournal(), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));
    }

    public function testSansSuiviProposeAttendreRevoitLeCasLeLendemain(): void
    {
        $emprunt = $this->emprunt('2041-05-18');
        $this->llm->repondra(new LlmResponse('Analyse.'), new LlmResponse(json_encode(['action' => 'attendre', 'justification' => 'Attendre.', 'message' => '', 'fait_a_retenir' => ''])));

        $this->lancer();

        $suivi = static::getContainer()->get(AgentSuiviRepository::class)->enAttentePour($emprunt);
        self::assertSame('2041-05-21', $suivi->getPrevuLe()->format('Y-m-d'));
        self::assertSame('regle', $suivi->getSource());
    }

    public function testUnSuiviHorsLimitesEstRefuseParLOutil(): void
    {
        $emprunt = $this->emprunt('2041-05-18');
        $this->llm->repondra(
            new LlmResponse('', [new ToolCall('planifier_suivi', ['dans_jours' => 90, 'raison' => 'Plus tard.'])]),
            new LlmResponse('Compris.'),
            new LlmResponse(json_encode(['action' => 'relancer', 'justification' => 'Relance.', 'message' => sprintf('Bonjour Sami, le livre « %s » devait être rendu le 18/05/2041. Merci de le rapporter. La bibliothèque', $emprunt->getLivre()->getTitre()), 'fait_a_retenir' => ''])),
        );

        $run = $this->lancer();

        // L'outil a renvoyé une erreur au modèle, et aucun suivi n'a été créé.
        self::assertStringContainsString('entre 1 et 14', json_encode($this->llm->appels[1]['messages'], \JSON_UNESCAPED_UNICODE));
        self::assertNull(static::getContainer()->get(AgentSuiviRepository::class)->enAttentePour($emprunt));
        self::assertSame(ActionAgent::Relancer, $run->getDecisions()->first()->getAction());
    }

    public function testLaMemoireEstEnregistreeEtRelueALaDecisionSuivante(): void
    {
        $emprunt = $this->emprunt('2041-05-18');
        $adherent = $emprunt->getAdherent();
        $this->llm->repondra(new LlmResponse('Analyse.'), new LlmResponse(json_encode(['action' => 'relancer', 'justification' => 'Relance.', 'message' => sprintf('Bonjour Sami, le livre « %s » devait être rendu le 18/05/2041. Merci. La bibliothèque', $emprunt->getLivre()->getTitre()), 'fait_a_retenir' => 'Sami répond vite aux rappels.'])));
        $this->lancer();

        $souvenirs = static::getContainer()->get(AgentMemoryRepository::class)->findRecents($adherent);
        $contenus = array_map(fn (AgentMemory $m) => $m->getContenu(), $souvenirs);
        self::assertContains('Sami répond vite aux rappels.', $contenus);
        self::assertTrue(array_any($contenus, fn ($c) => str_contains($c, 'Message de relance adressé')));

        // Deux jours plus tard, le retard s'aggrave (nouveau niveau) : à la décision suivante,
        // le modèle reçoit ce qu'il a retenu de l'adhérent.
        $this->clock->modify('+2 days');
        $this->llm->repondra(new LlmResponse('Analyse.'), new LlmResponse(json_encode(['action' => 'attendre', 'justification' => 'x', 'message' => '', 'fait_a_retenir' => ''])));
        $this->lancer();

        $premierAppelDuSecondPassage = json_encode($this->llm->appels[2]['messages'], \JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('Sami répond vite aux rappels.', $premierAppelDuSecondPassage);
        self::assertStringContainsString('Message de relance adressé', $premierAppelDuSecondPassage);
    }

    public function testLesAttentesNeSontPasPresenteesCommeDesRelances(): void
    {
        $emprunt = $this->emprunt('2041-05-18');
        $this->llm->repondra(new LlmResponse('Analyse.'), new LlmResponse(json_encode(['action' => 'attendre', 'justification' => 'x', 'message' => '', 'fait_a_retenir' => ''])));
        $this->lancer();

        $resultat = static::getContainer()->get(ToolRegistry::class)
            ->executer('relances_precedentes', AgentContext::pourRelance(static::getContainer()->get(\App\AI\Safety\ReglesRelance::class)->evaluer($emprunt, $this->clock->now()->modify('+1 day'))));

        self::assertSame(0, $resultat['messages_adresses_a_l_adherent']);
        self::assertSame(1, $resultat['attentes_sans_message']);
        self::assertSame('attente, aucun message envoyé', $resultat['dernieres_decisions'][0]['decision']);
        self::assertNull($resultat['dernieres_decisions'][0]['message']);

        $souvenirs = array_map(fn (AgentMemory $m) => $m->getContenu(), static::getContainer()->get(AgentMemoryRepository::class)->findRecents($emprunt->getAdherent()));
        self::assertStringStartsWith('Attente, aucun message envoyé', $souvenirs[0]);
    }

    public function testLaMemoireRefuseLesDonneesPersonnelles(): void
    {
        $adherent = $this->emprunt('2041-05-18')->getAdherent();
        $memoire = static::getContainer()->get(MemoryStore::class);

        self::assertNotNull($memoire->retenirFaitDuModele($adherent, 'Son email est sami@exemple.tn'));
        self::assertNotNull($memoire->retenirFaitDuModele($adherent, 'Joignable au +216 50 000 001'));
        self::assertNull($memoire->retenirFaitDuModele($adherent, 'Préfère les messages courts.'));
    }

    public function testLesOutilsDeLAssistantNeSontPasProposesALAgentDeRelance(): void
    {
        $registre = static::getContainer()->get(ToolRegistry::class);

        self::assertContains('planifier_suivi', $registre->noms(AgentContext::RELANCE));
        self::assertNotContains('rechercher_livre', $registre->noms(AgentContext::RELANCE));
        self::assertContains('mes_emprunts', $registre->noms(AgentContext::ASSISTANT));
        self::assertContains('statistiques_catalogue', $registre->noms(AgentContext::ASSISTANT));

        // « Combien de livres dans la bibliothèque ? » : chiffres calculés en base, cohérents entre eux.
        $stats = $registre->executer('statistiques_catalogue', AgentContext::pourAssistant($this->emprunt('2041-05-19')->getAdherent()));
        self::assertGreaterThan(0, $stats['nombre_de_livres']);
        self::assertSame($stats['nombre_d_exemplaires'], $stats['exemplaires_empruntes'] + $stats['exemplaires_disponibles']);
        self::assertNotContains('planifier_suivi', $registre->noms(AgentContext::ASSISTANT));

        // Demander un outil d'une autre tâche ne l'exécute pas.
        $contexte = AgentContext::pourAssistant($this->emprunt('2041-05-18')->getAdherent());
        self::assertArrayHasKey('erreur', $registre->executer('planifier_suivi', $contexte, ['dans_jours' => 2]));
        self::assertNull($contexte->getSuiviPropose());
    }

    private function lancer(): AgentRun
    {
        $run = new AgentRun('cli', true, $this->clock->now());
        $this->em->persist($run);
        $this->em->flush();
        static::getContainer()->get(AgentRunner::class)->executer($run);

        return $run;
    }

    private function emprunt(string $prevu, ?User $adherent = null): Emprunt
    {
        $adherent ??= (new User())->setEmail(uniqid('archi', true).'@test.local')->setPrenom('Sami')->setNom('Test')->setPassword('x')
            ->setConsentementRelances(true)->setWhatsapp('+21650000001')->setCanalPrefere(CanalNotification::WhatsApp);
        $editeur = (new Editeur())->setNomEditeur('Ed')->setPays('TN')->setAdresse('Tunis')->setTelephone('0');
        $livre = (new Livre())->setTitre('Livre archi '.uniqid())->setIsbn(substr(str_pad((string) random_int(0, PHP_INT_MAX), 13, '0'), 0, 13))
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
