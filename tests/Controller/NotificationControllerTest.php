<?php

namespace App\Tests\Controller;

use App\Entity\AgentDecision;
use App\Entity\AgentRun;
use App\Entity\Editeur;
use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\Notification;
use App\Enum\ActionAgent;
use App\Enum\NiveauRelance;
use App\Tests\UtilisateursTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** La cloche du bibliothécaire : les retards graves signalés par l'IA, affichés comme des notifications. */
class NotificationControllerTest extends WebTestCase
{
    use UtilisateursTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        // Partir d'une cloche vide (base de test) : les notifications laissées par d'autres tests,
        // parfois datées dans le futur par une fausse horloge, masqueraient celles de ce test.
        $this->em->createQuery('DELETE FROM App\Entity\Notification n')->execute();
    }

    /** Une notification d'escalade, comme celle que crée l'agent. */
    private function notification(): Notification
    {
        $adherent = $this->creerUtilisateur()->setPrenom('Rania')->setNom('Notif');
        $editeur = (new Editeur())->setNomEditeur('Ed')->setPays('TN')->setAdresse('Tunis')->setTelephone('0');
        $livre = (new Livre())->setTitre('Livre notifié '.uniqid())->setIsbn(substr(str_pad((string) random_int(0, \PHP_INT_MAX), 13, '0'), 0, 13))
            ->setNbPages(10)->setPrix(1)->setNbExemplaires(2)->setDateEdition(new \DateTime('2020-01-01'))->setEditeur($editeur);
        $prevu = new \DateTimeImmutable('today -9 days');
        $emprunt = (new Emprunt())->setLivre($livre)->setAdherent($adherent)->setDateEmprunt($prevu->modify('-15 days'))->setDateRetourPrevue($prevu);
        $run = new AgentRun('cli', true, new \DateTimeImmutable());
        $decision = new AgentDecision($run, $emprunt, NiveauRelance::Escalade, 9, new \DateTimeImmutable());
        $decision->decider(ActionAgent::Escalader, ActionAgent::Escalader, 'Grave.', 'À traiter.', 'llm', [], 500);
        $notification = Notification::pourEscalade($decision, new \DateTimeImmutable());
        foreach ([$editeur, $livre, $emprunt, $run, $decision, $notification] as $e) {
            $this->em->persist($e);
        }
        $this->em->flush();

        return $notification;
    }

    public function testLaClocheAfficheLaNotificationEtLOuvrirLaMarqueLue(): void
    {
        $notification = $this->notification();
        $this->client->loginUser($this->creerUtilisateur(['ROLE_ADMIN']));

        // La cloche montre 1 non lue, et le texte de la notification dans son menu.
        $this->client->request('GET', '/emprunt');
        self::assertSelectorTextContains('.app-bell-count', '1');
        self::assertSelectorTextContains('.notif-menu .notif-item.is-unread', 'Rania Notif n\'a pas rendu');
        self::assertSelectorTextContains('.notif-menu .notif-item.is-unread', '9 jours de retard');

        // Un clic marque la notification comme lue et ouvre l'emprunt.
        $this->client->request('GET', '/notifications/'.$notification->getId());
        self::assertResponseRedirects('/emprunt/'.$notification->getEmprunt()->getId());
        $this->em->clear();
        self::assertTrue($this->em->find(Notification::class, $notification->getId())->isLue());

        $this->client->request('GET', '/emprunt');
        self::assertSelectorNotExists('.app-bell-count');
    }

    public function testToutMarquerCommeLuEtPageDesNotifications(): void
    {
        $this->notification();
        $this->notification();
        $this->client->loginUser($this->creerUtilisateur(['ROLE_ADMIN']));

        $this->client->request('GET', '/notifications');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.app-bell-count', '2');
        self::assertGreaterThanOrEqual(2, $this->client->getCrawler()->filter('.notif-list .notif-item.is-unread')->count());

        $this->client->submitForm('Tout marquer comme lu');
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorNotExists('.app-bell-count');
        self::assertSelectorNotExists('.notif-list .notif-item.is-unread');
    }

    public function testReserveAuBibliothecaire(): void
    {
        $this->notification();
        $this->client->loginUser($this->creerUtilisateur());

        $this->client->request('GET', '/mes-emprunts');
        self::assertSelectorNotExists('.app-bell');

        $this->client->request('GET', '/notifications');
        self::assertResponseStatusCodeSame(403);
    }
}
