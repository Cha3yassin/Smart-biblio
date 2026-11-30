<?php

namespace App\Tests\Controller;

use App\Entity\AgentDecision;
use App\Entity\AgentRun;
use App\Entity\Editeur;
use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Enum\ActionAgent;
use App\Enum\NiveauRelance;
use App\Message\ExecuterAgentMessage;
use App\Tests\UtilisateursTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class AgentControllerTest extends WebTestCase
{
    use UtilisateursTrait;

    public function testLeBoutonLanceLAgentEnArrierePlan(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerUtilisateur(['ROLE_ADMIN']));
        // Une exécution laissée « en attente » par un autre test ne doit pas bloquer celui-ci.
        static::getContainer()->get('doctrine')->getManager()->createQuery("UPDATE App\Entity\AgentRun r SET r.statut = 'termine' WHERE r.statut IN ('en_attente', 'en_cours')")->execute();

        $client->request('GET', '/agent');
        self::assertResponseIsSuccessful();
        $client->submitForm('Lancer l\'agent');

        self::assertResponseRedirects('/agent');
        $transport = static::getContainer()->get('messenger.transport.async');
        $envoyes = $transport->getSent();
        self::assertCount(1, $envoyes);
        self::assertInstanceOf(ExecuterAgentMessage::class, $envoyes[0]->getMessage());

        $client->followRedirect();
        self::assertAnySelectorTextContains('.card-header', 'En attente du worker');
        // La page se rafraîchit toute seule tant que l'exécution n'est pas finie.
        self::assertSelectorExists('meta[http-equiv="refresh"]');
    }

    /** La page se lit sans connaissances techniques : chiffres, cas à traiter, tableau des décisions. */
    public function testLaPageResumeLesDecisionsSimplement(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerUtilisateur(['ROLE_ADMIN']));
        $em = static::getContainer()->get('doctrine')->getManager();

        $editeur = (new Editeur())->setNomEditeur('Ed')->setPays('TN')->setAdresse('Tunis')->setTelephone('0');
        $em->persist($editeur);
        $run = new AgentRun('cli', true, new \DateTimeImmutable());
        $em->persist($run);
        $cas = [
            ['Rappel', 'Livre rappel '.uniqid(), 3, ActionAgent::Relancer, NiveauRelance::Retard1, 'Bonjour Rappel, merci de rendre le livre. La bibliothèque'],
            ['Grave', 'Livre grave '.uniqid(), 9, ActionAgent::Escalader, NiveauRelance::Escalade, 'À traiter : retard grave.'],
        ];
        foreach ($cas as [$prenom, $titre, $retard, $action, $niveau, $message]) {
            $adherent = $this->creerUtilisateur()->setPrenom($prenom)->setNom('Agent');
            $livre = (new Livre())->setTitre($titre)->setIsbn(substr(str_pad((string) random_int(0, \PHP_INT_MAX), 13, '0'), 0, 13))
                ->setNbPages(10)->setPrix(1)->setNbExemplaires(2)->setDateEdition(new \DateTime('2020-01-01'))->setEditeur($editeur);
            $prevu = new \DateTimeImmutable(sprintf('today -%d days', $retard));
            $emprunt = (new Emprunt())->setLivre($livre)->setAdherent($adherent)->setDateEmprunt($prevu->modify('-15 days'))->setDateRetourPrevue($prevu);
            $decision = new AgentDecision($run, $emprunt, $niveau, $retard, new \DateTimeImmutable());
            $decision->decider($action, $action, 'Raison de test.', $message, 'llm', [], 1000);
            $em->persist($livre);
            $em->persist($emprunt);
            $em->persist($decision);
        }
        $em->flush();

        // 1. Aperçu (onglet par défaut) : les chiffres clés, la fréquence en français, les 5 onglets.
        $crawler = $client->request('GET', '/agent');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.stat-strip', 'Rappels préparés');
        self::assertSelectorTextContains('.stat-strip', 'À traiter par vous');
        self::assertSelectorTextContains('.ai-panel', 'Tous les jours à 8h00');
        self::assertSelectorTextContains('.app-tab.is-active', 'Aperçu');
        self::assertCount(5, $crawler->filter('.app-tabs a'));

        // 2. « À traiter » : le cas grave, pas le simple rappel.
        $client->request('GET', '/agent?onglet=a-traiter');
        self::assertSelectorTextContains('.app-tab.is-active', 'À traiter');
        self::assertSelectorTextContains('.agent-tab-panel', 'Grave Agent');
        self::assertSelectorTextNotContains('.agent-tab-panel', 'Rappel Agent');

        // 3. « Décisions » : ce qui a été décidé, avec le message dans « Voir ».
        $client->request('GET', '/agent?onglet=decisions');
        self::assertSelectorTextContains('.agent-decisions', 'Relancé');
        self::assertSelectorTextContains('.agent-decisions', 'Signalé au bibliothécaire');
        self::assertSelectorTextContains('.agent-decisions .decision-detail', 'Raison de test.');

        // 4. Le fonctionnement interne a son propre onglet ; un onglet inconnu revient à l'aperçu.
        $client->request('GET', '/agent?onglet=technique');
        self::assertSelectorTextContains('.app-tab.is-active', 'Détails techniques');
        // Une ligne simple par exécution, sans le plan ni les codes internes.
        self::assertSelectorExists('.run-list details.run-item');
        self::assertSelectorTextNotContains('.agent-tab-panel', 'actions permises');
        $client->request('GET', '/agent?onglet=nimporte-quoi');
        self::assertSelectorTextContains('.app-tab.is-active', 'Aperçu');
    }

    /** Les tableaux sont découpés en pages de 10 lignes, sans quitter l'onglet. */
    public function testLesTableauxSontPagines(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerUtilisateur(['ROLE_ADMIN']));
        $em = static::getContainer()->get('doctrine')->getManager();
        $editeur = (new Editeur())->setNomEditeur('Ed')->setPays('TN')->setAdresse('Tunis')->setTelephone('0');
        $em->persist($editeur);
        $run = new AgentRun('cli', true, new \DateTimeImmutable());
        $em->persist($run);
        for ($i = 0; $i < 12; ++$i) {
            $adherent = $this->creerUtilisateur();
            $livre = (new Livre())->setTitre('Pagine '.uniqid())->setIsbn(substr(str_pad((string) random_int(0, \PHP_INT_MAX), 13, '0'), 0, 13))
                ->setNbPages(10)->setPrix(1)->setNbExemplaires(2)->setDateEdition(new \DateTime('2020-01-01'))->setEditeur($editeur);
            $prevu = new \DateTimeImmutable('today -9 days');
            $emprunt = (new Emprunt())->setLivre($livre)->setAdherent($adherent)->setDateEmprunt($prevu->modify('-15 days'))->setDateRetourPrevue($prevu);
            $decision = new AgentDecision($run, $emprunt, NiveauRelance::Escalade, 9, new \DateTimeImmutable());
            $decision->decider(ActionAgent::Escalader, ActionAgent::Escalader, 'Grave.', 'À traiter : test.', 'llm', [], 1000);
            $em->persist($livre);
            $em->persist($emprunt);
            $em->persist($decision);
        }
        $em->flush();

        $crawler = $client->request('GET', '/agent?onglet=a-traiter');
        self::assertCount(10, $crawler->filter('.agent-tab-panel tbody tr'));
        self::assertSelectorExists('.table-pagination');
        self::assertSelectorTextContains('.table-pagination .page-item.active', '1');

        // Le lien « page suivante » garde l'onglet ouvert.
        $suivante = $crawler->filter('.table-pagination a[aria-label="Page suivante"]')->attr('href');
        self::assertStringContainsString('onglet=a-traiter', $suivante);
        self::assertStringContainsString('page=2', $suivante);
        $crawler = $client->request('GET', $suivante);
        self::assertSelectorTextContains('.app-tab.is-active', 'À traiter');
        self::assertSelectorTextContains('.table-pagination .page-item.active', '2');
        self::assertGreaterThan(0, $crawler->filter('.agent-tab-panel tbody tr')->count());

        // Une page trop grande revient à la dernière page.
        $client->request('GET', '/agent?onglet=a-traiter&page=999');
        self::assertResponseIsSuccessful();
    }

    public function testReserveAuBibliothecaire(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerUtilisateur());
        $client->request('GET', '/agent');

        self::assertResponseStatusCodeSame(403);
    }
}
