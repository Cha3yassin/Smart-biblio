<?php

namespace App\Tests\Controller;

use App\Entity\DemandeEmprunt;
use App\Entity\Editeur;
use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\Notification;
use App\Entity\User;
use App\Repository\DemandeEmpruntRepository;
use App\Tests\UtilisateursTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Demandes d'emprunt en ligne : l'adhérent demande, le bibliothécaire accepte (l'emprunt est créé) ou refuse. */
class DemandeEmpruntTest extends WebTestCase
{
    use UtilisateursTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $adherent;
    private User $bibliothecaire;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->adherent = $this->creerUtilisateur()->setPrenom('Amir')->setNom('Demandeur');
        $this->bibliothecaire = $this->creerUtilisateur(['ROLE_ADMIN'])->setPrenom('Salma');
        $this->em->flush();
    }

    private function livre(int $exemplaires = 2): Livre
    {
        $editeur = (new Editeur())->setNomEditeur('Ed')->setPays('TN')->setAdresse('Tunis')->setTelephone('0');
        $livre = (new Livre())->setTitre('Livre demandé '.uniqid())->setIsbn(substr(str_pad((string) random_int(0, \PHP_INT_MAX), 13, '0'), 0, 13))
            ->setNbPages(10)->setPrix(1)->setNbExemplaires($exemplaires)->setDateEdition(new \DateTime('2020-01-01'))->setEditeur($editeur);
        $this->em->persist($editeur);
        $this->em->persist($livre);
        $this->em->flush();

        return $livre;
    }

    /** L'adhérent clique « Demander l'emprunt » sur la fiche du livre. */
    private function demander(Livre $livre, string $message = ''): void
    {
        $this->client->loginUser($this->adherent);
        $this->client->request('GET', '/livre/'.$livre->getId());
        $this->client->submitForm('Demander l\'emprunt', ['message' => $message]);
    }

    private function demande(Livre $livre): ?DemandeEmprunt
    {
        $this->em->clear();

        return $this->em->getRepository(DemandeEmprunt::class)->findOneBy(['livre' => $livre->getId()], ['id' => 'DESC']);
    }

    public function testDemandeAccepteeDevientUnEmprunt(): void
    {
        $livre = $this->livre();

        // 1. L'adhérent demande, avec un message.
        $this->demander($livre, 'Je passerai jeudi matin.');
        self::assertResponseRedirects();
        $demande = $this->demande($livre);
        self::assertSame(DemandeEmprunt::EN_ATTENTE, $demande->getStatut());
        self::assertSame('Je passerai jeudi matin.', $demande->getMessage());

        // Il ne peut pas demander deux fois le même livre.
        $this->client->request('GET', '/livre/'.$livre->getId());
        self::assertSelectorTextContains('.demande-box', 'Demande envoyée');

        // 2. Le bibliothécaire est notifié (cloche + pastille « Demandes »).
        $notification = $this->em->getRepository(Notification::class)->findOneBy(['demande' => $demande->getId()]);
        self::assertNotNull($notification);
        self::assertSame(Notification::DEMANDE, $notification->getType());
        $this->client->loginUser($this->bibliothecaire);
        $this->client->request('GET', '/demandes');
        self::assertSelectorTextContains('.demandes-table', 'Amir Demandeur');
        self::assertSelectorTextContains('.demandes-table', 'Je passerai jeudi matin.');

        // 3. Il accepte : l'emprunt est créé pour 15 jours.
        $this->client->submitForm('Accepter');
        self::assertResponseRedirects('/demandes');
        $demande = $this->demande($livre);
        self::assertSame(DemandeEmprunt::ACCEPTEE, $demande->getStatut());
        $emprunt = $demande->getEmprunt();
        self::assertInstanceOf(Emprunt::class, $emprunt);
        self::assertSame($this->adherent->getId(), $emprunt->getAdherent()->getId());
        self::assertSame((new \DateTimeImmutable('today +15 days'))->format('Y-m-d'), $emprunt->getDateRetourPrevue()->format('Y-m-d'));

        // 4. L'adhérent voit la réponse (pastille), puis dans « Mes demandes ».
        $this->client->loginUser($this->adherent);
        $this->client->request('GET', '/mes-emprunts');
        self::assertSelectorExists('.app-nav-badge');
        $this->client->request('GET', '/mes-emprunts?onglet=demandes');
        self::assertSelectorTextContains('.demandes-table', 'Acceptée');
        self::assertSelectorTextContains('.demandes-table', 'Nouveau');
        $this->client->request('GET', '/mes-emprunts');
        self::assertSelectorNotExists('.app-nav-badge');
    }

    public function testDemandeRefuseeAvecMotif(): void
    {
        $livre = $this->livre();
        $this->demander($livre);

        $this->client->loginUser($this->bibliothecaire);
        $this->client->request('GET', '/demandes');
        $this->client->submitForm('Confirmer le refus', ['motif' => 'Livre réservé pour un cours.']);
        self::assertResponseRedirects('/demandes');

        $demande = $this->demande($livre);
        self::assertSame(DemandeEmprunt::REFUSEE, $demande->getStatut());
        self::assertSame('Livre réservé pour un cours.', $demande->getMotifRefus());
        self::assertNull($demande->getEmprunt());

        $this->client->loginUser($this->adherent);
        $this->client->request('GET', '/mes-emprunts?onglet=demandes');
        self::assertSelectorTextContains('.demandes-table', 'Livre réservé pour un cours.');
    }

    public function testLAdherentPeutAnnulerSaDemande(): void
    {
        $livre = $this->livre();
        $this->demander($livre);

        $this->client->request('GET', '/mes-emprunts?onglet=demandes');
        $this->client->submitForm('Annuler');

        self::assertSame(DemandeEmprunt::ANNULEE, $this->demande($livre)->getStatut());
    }

    public function testPasDeDemandeSiAucunExemplaireDisponible(): void
    {
        $livre = $this->livre(exemplaires: 1);
        $autre = $this->creerUtilisateur();
        $prevu = new \DateTimeImmutable('today +10 days');
        $this->em->persist((new Emprunt())->setLivre($this->em->find(Livre::class, $livre->getId()))->setAdherent($autre)->setDateEmprunt($prevu->modify('-15 days'))->setDateRetourPrevue($prevu));
        $this->em->flush();

        $this->client->loginUser($this->adherent);
        $this->client->request('GET', '/livre/'.$livre->getId());
        self::assertSelectorTextContains('.demande-box', 'Aucun exemplaire disponible');
        self::assertSelectorNotExists('.demande-box button');

        // Même en forçant la requête, la demande est refusée par les règles.
        $this->client->request('POST', '/livre/'.$livre->getId().'/demander', ['_token' => 'x']);
        self::assertNull($this->demande($livre));
    }

    public function testLaPageDesDemandesEstReserveeAuBibliothecaire(): void
    {
        $this->client->loginUser($this->adherent);
        $this->client->request('GET', '/demandes');

        self::assertResponseStatusCodeSame(403);
    }

    public function testLeCatalogueProposeLeBoutonDemander(): void
    {
        $livre = $this->livre();
        $this->client->loginUser($this->adherent);

        $crawler = $this->client->request('GET', '/livre?titre='.urlencode($livre->getTitre()));
        self::assertCount(1, $crawler->filter('.book-card form[action="/livre/'.$livre->getId().'/demander"]'));

        // Le bibliothécaire, lui, ne voit pas ce bouton.
        $this->client->loginUser($this->bibliothecaire);
        $crawler = $this->client->request('GET', '/livre?titre='.urlencode($livre->getTitre()));
        self::assertCount(0, $crawler->filter('form[action$="/demander"]'));
    }
}
