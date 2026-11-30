<?php

namespace App\Tests\Controller;

use App\Entity\Editeur;
use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\User;
use App\Enum\CanalNotification;
use App\Exception\AdherentException;
use App\Repository\UserRepository;
use App\Service\AdherentService;
use App\Tests\UtilisateursTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class AdherentControllerTest extends WebTestCase
{
    use UtilisateursTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser($this->creerUtilisateur(['ROLE_ADMIN']));
    }

    public function testLaListeAfficheLesAdherentsMaisPasLesAdmins(): void
    {
        $adherent = $this->creerUtilisateur()->setPrenom('Zied')->setNom('Liste'.uniqid());
        $admin = $this->creerUtilisateur(['ROLE_ADMIN'])->setNom('AdminCache'.uniqid());
        $this->em()->flush();

        $crawler = $this->client->request('GET', '/adherent');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString($adherent->getNom(), $crawler->filter('table')->text());
        self::assertStringNotContainsString($admin->getNom(), $crawler->filter('table')->text());
    }

    public function testRechercheParNom(): void
    {
        $nom = 'Cherche'.uniqid();
        $this->creerUtilisateur()->setNom($nom);
        $this->em()->flush();

        $crawler = $this->client->request('GET', '/adherent?q='.strtolower($nom));

        self::assertCount(1, $crawler->filter('tbody tr'));
        self::assertSelectorTextContains('tbody', $nom);
    }

    public function testCreerUnAdherent(): void
    {
        $email = uniqid('nouveau', true).'@test.local';

        $this->client->request('GET', '/adherent/new');
        $this->client->submitForm('Créer le compte', [
            'adherent[prenom]' => 'Amira',
            'adherent[nom]' => 'Saidi',
            'adherent[email]' => $email,
            'adherent[plainPassword]' => 'secret123',
            'adherent[whatsapp]' => '+21655111222',
            'adherent[canalPrefere]' => 'whatsapp',
            'adherent[consentementRelances]' => true,
        ]);

        /** @var User $user */
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
        self::assertResponseRedirects('/adherent/'.$user->getId());
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertTrue($user->hasConsentementRelances());
        self::assertNotSame('secret123', $user->getPassword());
    }

    public function testWhatsappMalFormateEstRefuse(): void
    {
        $this->client->request('GET', '/adherent/new');
        $this->client->submitForm('Créer le compte', [
            'adherent[prenom]' => 'A',
            'adherent[nom]' => 'B',
            'adherent[email]' => uniqid('x', true).'@test.local',
            'adherent[plainPassword]' => 'secret123',
            'adherent[whatsapp]' => '98123456',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.invalid-feedback', 'Format international');
    }

    public function testModifierLeConsentement(): void
    {
        // Par défaut, un nouvel adhérent accepte les rappels, par e-mail.
        $adherent = $this->creerUtilisateur();
        self::assertTrue($adherent->hasConsentementRelances());
        self::assertSame(CanalNotification::Email, $adherent->getCanalPrefere());

        // Le bibliothécaire peut décocher la case.
        $crawler = $this->client->request('GET', '/adherent/'.$adherent->getId().'/edit');
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['adherent[consentementRelances]']->untick();
        $this->client->submit($form);

        self::assertResponseRedirects('/adherent/'.$adherent->getId());
        // Le noyau a été relancé par la requête : on relit l'adhérent depuis la base.
        $relu = static::getContainer()->get(UserRepository::class)->find($adherent->getId());
        self::assertFalse($relu->hasConsentementRelances());
    }

    public function testFicheAfficheLHistoriqueEtLeRetard(): void
    {
        $adherent = $this->creerUtilisateur();
        $this->emprunt($adherent, 'Livre en retard', '-30 days', '-15 days');

        $this->client->request('GET', '/adherent/'.$adherent->getId());

        self::assertResponseIsSuccessful();
        self::assertAnySelectorTextContains('.card-header', 'Coordonnées');
        self::assertAnySelectorTextContains('tbody td', 'Livre en retard');
        self::assertAnySelectorTextContains('tbody .pill', 'En retard');
    }

    public function testSupprimerUnAdherentSansHistorique(): void
    {
        $adherent = $this->creerUtilisateur();
        $id = $adherent->getId();

        $this->client->request('GET', '/adherent/'.$id);
        $this->client->submitForm('Supprimer');

        self::assertResponseRedirects('/adherent');
        self::assertNull(static::getContainer()->get(UserRepository::class)->find($id));
    }

    public function testSuppressionRefuseeAvecHistorique(): void
    {
        $adherent = $this->creerUtilisateur();
        $this->emprunt($adherent, 'Ancien livre', '-60 days', '-45 days', '-50 days');

        // L'interface masque le bouton ; on vérifie que la règle est bien appliquée par le service.
        $this->client->request('GET', '/adherent/'.$adherent->getId());
        self::assertSelectorNotExists('button.btn-outline-danger');

        $relu = static::getContainer()->get(UserRepository::class)->find($adherent->getId());
        try {
            static::getContainer()->get(AdherentService::class)->supprimer($relu);
            self::fail('La suppression aurait dû être refusée.');
        } catch (AdherentException $e) {
            self::assertStringContainsString('historique', $e->getMessage());
        }
        self::assertNotNull(static::getContainer()->get(UserRepository::class)->find($adherent->getId()));
    }

    public function testUnAdherentNePeutPasVoirLaGestion(): void
    {
        $this->client->loginUser($this->creerUtilisateur());
        $this->client->request('GET', '/adherent');

        self::assertResponseStatusCodeSame(403);
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function emprunt(User $adherent, string $titre, string $le, string $prevu, ?string $rendu = null): void
    {
        $em = $this->em();
        $editeur = (new Editeur())->setNomEditeur('Ed')->setPays('TN')->setAdresse('Tunis')->setTelephone('0');
        $livre = (new Livre())->setTitre($titre)->setIsbn(substr(str_pad((string) random_int(0, PHP_INT_MAX), 13, '0'), 0, 13))
            ->setNbPages(10)->setPrix(1)->setNbExemplaires(2)->setDateEdition(new \DateTime('2020-01-01'))->setEditeur($editeur);
        $j = fn (string $m) => new \DateTimeImmutable('today '.$m);
        $em->persist($editeur);
        $em->persist($livre);
        $em->persist((new Emprunt())->setLivre($livre)->setAdherent($adherent)
            ->setDateEmprunt($j($le))->setDateRetourPrevue($j($prevu))->setDateRetourReelle($rendu ? $j($rendu) : null));
        $em->flush();
    }
}
