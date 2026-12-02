<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\UtilisateursTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class SecurityTest extends WebTestCase
{
    use UtilisateursTrait;

    public static function pagesAdmin(): iterable
    {
        foreach (['/auteur', '/categorie/new', '/editeur', '/emprunt', '/emprunt/new', '/livre/new'] as $url) {
            yield $url => [$url];
        }
    }

    public function testCatalogueVisibleSansConnexionMaisSansBoutonsAdmin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/livre');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href="/livre/new"]');
        self::assertSelectorExists('a[href="/login"]');
    }

    public function testAccueilRedirigeLesVisiteursVersLaVitrine(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseRedirects('/accueil');
    }

    #[DataProvider('pagesAdmin')]
    public function testVisiteurRedirigeVersLaConnexion(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        self::assertResponseRedirects('/login');
    }

    #[DataProvider('pagesAdmin')]
    public function testAdherentInterditSurLesPagesAdmin(string $url): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerUtilisateur());
        $client->request('GET', $url);

        self::assertResponseStatusCodeSame(403);
    }

    public function testConnexionAdminArriveSurLeTableauDeBord(): void
    {
        $client = static::createClient();
        $admin = $this->creerUtilisateur(['ROLE_ADMIN']);

        $client->request('GET', '/login');
        $client->submitForm('Se connecter', ['email' => $admin->getEmail(), 'password' => self::MOT_DE_PASSE_TEST]);

        self::assertResponseRedirects('/');
        $client->followRedirect();
        self::assertSelectorTextContains('h1.page-title', 'Tableau de bord');
    }

    public function testConnexionAdherentArriveSurMesEmprunts(): void
    {
        $client = static::createClient();
        $adherent = $this->creerUtilisateur();

        $client->request('GET', '/login');
        $client->submitForm('Se connecter', ['email' => $adherent->getEmail(), 'password' => self::MOT_DE_PASSE_TEST]);

        self::assertResponseRedirects('/mes-emprunts');
        $client->followRedirect();
        self::assertSelectorTextContains('h1.page-title', 'Mes emprunts');
        self::assertSelectorNotExists('a[href="/auteur"]');
    }

    public function testMauvaisMotDePasseRefuse(): void
    {
        $client = static::createClient();
        $adherent = $this->creerUtilisateur();

        $client->request('GET', '/login');
        $client->submitForm('Se connecter', ['email' => $adherent->getEmail(), 'password' => 'faux']);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorExists('.alert-danger');
    }

    public function testInscriptionCreeUnAdherentConnecte(): void
    {
        $client = static::createClient();
        $email = uniqid('inscrit', true).'@test.local';

        $client->request('GET', '/register');
        $client->submitForm('Créer mon compte', [
            'registration_form[prenom]' => 'Nour',
            'registration_form[nom]' => 'Hamdi',
            'registration_form[email]' => $email,
            'registration_form[plainPassword]' => 'secret123',
            'registration_form[whatsapp]' => '+21698123456',
            'registration_form[consentementRelances]' => true,
            'registration_form[agreeTerms]' => true,
        ]);

        self::assertResponseRedirects('/mes-emprunts');
        $client->followRedirect();
        self::assertSelectorTextContains('.app-topbar', 'Nour Hamdi');

        /** @var User $user */
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertNotSame('secret123', $user->getPassword());
        self::assertSame('+21698123456', $user->getWhatsapp());
        self::assertTrue($user->hasConsentementRelances());
    }

    /** Pour s'inscrire, le visiteur doit cocher les deux cases : rappels automatiques et règlement. */
    public function testInscriptionRefuseeSansLesDeuxCases(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/register');

        // Les deux cases sont décochées au départ : c'est le visiteur qui les coche.
        self::assertNull($crawler->filter('#registration_form_consentementRelances')->attr('checked'));
        self::assertNull($crawler->filter('#registration_form_agreeTerms')->attr('checked'));

        foreach ([
            'registration_form[consentementRelances]' => 'Vous devez accepter les rappels automatiques',
            'registration_form[agreeTerms]' => 'Vous devez accepter le règlement',
        ] as $caseOubliee => $message) {
            $email = uniqid('refuse', true).'@test.local';
            $crawler = $client->request('GET', '/register');
            $form = $crawler->selectButton('Créer mon compte')->form([
                'registration_form[prenom]' => 'Sana',
                'registration_form[nom]' => 'Test',
                'registration_form[email]' => $email,
                'registration_form[plainPassword]' => 'secret123',
            ]);
            $form['registration_form[consentementRelances]']->tick();
            $form['registration_form[agreeTerms]']->tick();
            $form[$caseOubliee]->untick();
            $client->submit($form);

            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('.invalid-feedback', $message);
            self::assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]), 'Aucun compte créé.');
        }
    }

    public function testMesEmpruntsExigeUneConnexion(): void
    {
        $client = static::createClient();
        $client->request('GET', '/mes-emprunts');

        self::assertResponseRedirects('/login');
    }
}
