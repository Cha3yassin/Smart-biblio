<?php

namespace App\Tests\Controller;

use App\Entity\Categorie;
use App\Tests\UtilisateursTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Les catégories : consultables par les adhérents, modifiables seulement par le personnel. */
class CategorieAdherentTest extends WebTestCase
{
    use UtilisateursTrait;

    private function creerCategorie(): Categorie
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $categorie = (new Categorie())->setDesignation('Rayon adhérent '.uniqid())->setDescription('Pour tester');
        $em->persist($categorie);
        $em->flush();

        return $categorie;
    }

    public function testUnAdherentVoitLesCategoriesSansBoutonsDeGestion(): void
    {
        $client = static::createClient();
        $categorie = $this->creerCategorie();
        $client->loginUser($this->creerUtilisateur());

        $client->request('GET', '/categorie');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.catalog-grid', $categorie->getDesignation());
        self::assertSelectorNotExists('a[href="/categorie/new"]');
        self::assertSelectorNotExists('a[href$="/edit"]');
        // L'entrée « Catégories » apparaît dans le menu de l'adhérent.
        self::assertSelectorExists('.app-sidebar a[href="/categorie"]');

        $client->request('GET', '/categorie/'.$categorie->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href="/categorie/'.$categorie->getId().'/edit"]');
        self::assertSelectorExists('a[href="/livre?categorie='.$categorie->getId().'"]');
    }

    public function testUnAdherentNePeutPasModifierNiSupprimer(): void
    {
        $client = static::createClient();
        $categorie = $this->creerCategorie();
        $client->loginUser($this->creerUtilisateur());

        $client->request('GET', '/categorie/'.$categorie->getId().'/edit');
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/categorie/'.$categorie->getId(), ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testUnVisiteurDoitSeConnecter(): void
    {
        $client = static::createClient();
        $client->request('GET', '/categorie');

        self::assertResponseRedirects('/login');
    }

    public function testLePersonnelGardeLesBoutonsDeGestion(): void
    {
        $client = static::createClient();
        $this->creerCategorie();
        $client->loginUser($this->creerUtilisateur(['ROLE_ADMIN']));

        $client->request('GET', '/categorie');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/categorie/new"]');
        self::assertSelectorExists('a[href$="/edit"]');
    }
}
