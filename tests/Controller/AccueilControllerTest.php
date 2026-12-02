<?php

namespace App\Tests\Controller;

use App\Entity\Categorie;
use App\Entity\Editeur;
use App\Entity\Livre;
use App\Tests\UtilisateursTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** La page d'accueil « vitrine » : ouverte à tous, avec les vrais livres et les vrais chiffres. */
class AccueilControllerTest extends WebTestCase
{
    use UtilisateursTrait;

    public function testUnVisiteurVoitLaVitrineAvecLesVraisLivres(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $categorie = (new Categorie())->setDesignation('Rayon vitrine '.uniqid());
        $editeur = (new Editeur())->setNomEditeur('Ed')->setPays('TN')->setAdresse('Tunis')->setTelephone('0');
        $titre = 'Dernier arrivé '.uniqid();
        $livre = (new Livre())->setTitre($titre)->setIsbn(substr(str_pad((string) random_int(0, \PHP_INT_MAX), 13, '0'), 0, 13))
            ->setNbPages(10)->setPrix(1)->setNbExemplaires(2)->setDateEdition(new \DateTime('2024-01-01'))
            ->setEditeur($editeur)->setCategorie($categorie);
        foreach ([$categorie, $editeur, $livre] as $e) {
            $em->persist($e);
        }
        $em->flush();

        $client->request('GET', '/accueil');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1.v-hero-titre', 'Smart Library');
        self::assertSelectorExists('img.v-hero-livre');
        // Le dernier livre ajouté est la première nouveauté, et le vrai nombre de livres est affiché.
        self::assertSelectorTextContains('#pane-nouveautes .v-livre', $titre);
        $total = $em->getRepository(Livre::class)->count([]);
        self::assertSelectorTextContains('.v-hero-gauche', $total.' livres');
        // Un visiteur : connexion dans l'en-tête, et pas de mascotte (réservée aux connectés).
        self::assertSelectorExists('.v-header a[href="/login"]');
        self::assertSelectorNotExists('#mascotte');
    }

    public function testUnAdherentArriveSurLaVitrineEtGardeLAssistant(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerUtilisateur());

        $client->request('GET', '/');
        self::assertResponseRedirects('/accueil');
        $client->followRedirect();

        self::assertSelectorExists('.v-header a[href="/mes-emprunts"]');
        self::assertSelectorExists('#mascotte');
    }

    public function testLaVitrineExpliqueCommentEmprunterEtDonneDeuxActions(): void
    {
        $client = static::createClient();
        $duree = static::getContainer()->getParameter('app.emprunt.duree_jours');

        $client->request('GET', '/accueil');

        self::assertResponseIsSuccessful();
        // La durée affichée est le vrai paramètre de l'application, pas un chiffre écrit en dur.
        self::assertSelectorTextContains('.v-hero-gauche', "Empruntez pour {$duree} jours");
        self::assertSelectorTextContains('.v-emprunter', "Gardez-le {$duree} jours");
        self::assertCount(3, $client->getCrawler()->filter('.v-etapes > li'));
        // Un visiteur : parcourir le catalogue, ou créer son compte.
        self::assertSelectorExists('.v-hero-actions a[href="/livre"]');
        self::assertSelectorExists('.v-hero-actions a[href="/register"]');
        self::assertSelectorExists('.v-footer a[href="/login"]');
    }

    public function testUnAdherentRetrouveSesEmpruntsDepuisLeHero(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerUtilisateur());

        $client->request('GET', '/accueil');

        self::assertSelectorExists('.v-hero-actions a[href="/mes-emprunts"]');
        self::assertSelectorNotExists('.v-hero-actions a[href="/register"]');
        self::assertSelectorExists('.v-footer a[href="/categorie/"], .v-footer a[href="/categorie"]');
    }
}
