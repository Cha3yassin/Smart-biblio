<?php

namespace App\Tests\Controller;

use App\Tests\UtilisateursTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Pages d'administration, parcourues en tant que bibliothécaire. */
class CrudPagesTest extends WebTestCase
{
    use UtilisateursTrait;

    public static function pages(): iterable
    {
        yield '/' => ['/'];
        yield 'recherche vide' => ['/livre?titre=&auteur=&categorie='];
        yield 'recherche' => ['/livre?titre=abc&auteur=hugo&categorie=1'];
        foreach (['/livre', '/auteur', '/categorie', '/editeur', '/emprunt'] as $url) {
            yield $url => [$url];
            yield $url.'/new' => [$url.'/new'];
        }
    }

    #[DataProvider('pages')]
    public function testPageRepondAvecLeLayout(string $url): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerUtilisateur(['ROLE_ADMIN']));
        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.app-sidebar nav');
        self::assertSelectorExists('.app-sidebar .app-nav-link.active');
    }

    public function testCreerUneCategorie(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerUtilisateur(['ROLE_ADMIN']));
        $client->request('GET', '/categorie/new');
        $client->submitForm('Créer', [
            'categorie[designation]' => 'Roman '.uniqid(),
        ]);

        self::assertResponseRedirects('/categorie');
        $client->followRedirect();
        self::assertSelectorTextContains('.catalog-grid', 'Roman');
    }
}
