<?php

namespace App\Tests\AI\Catalogue;

use App\AI\Catalogue\AnalyseCatalogue;
use App\AI\Catalogue\ControleFiches;
use App\AI\Catalogue\FichesLivres;
use App\AI\Catalogue\RecommandationLivres;
use App\AI\Llm\LlmClientInterface;
use App\AI\Llm\LlmException;
use App\AI\Llm\LlmResponse;
use App\Entity\Auteur;
use App\Entity\Categorie;
use App\Entity\Editeur;
use App\Entity\Livre;
use App\Tests\AI\FakeLlmClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Les outils IA du catalogue : l'IA ne travaille que sur les faits fournis par PHP, et ne peut rien inventer. */
class OutilsCatalogueIATest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private FakeLlmClient $llm;
    private string $mot;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->llm = new FakeLlmClient();
        static::getContainer()->set(LlmClientInterface::class, $this->llm);
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        // Un mot unique à ce test : la recherche par mots-clés ne retrouve que nos livres.
        $this->mot = 'zorglub'.substr(uniqid(), -6);
    }

    private function livre(string $titre, ?string $isbn = null, ?string $resume = 'Un résumé assez long pour passer le contrôle des fiches sans problème.', ?int $annee = 2020, bool $avecAuteur = true): Livre
    {
        $editeur = (new Editeur())->setNomEditeur('Dar Test')->setPays('TN')->setAdresse('Tunis')->setTelephone('0');
        $categorie = (new Categorie())->setDesignation('Catégorie '.$this->mot);
        $livre = (new Livre())->setTitre($titre)->setIsbn($isbn ?? self::isbn())->setNbPages(100)->setPrix(10)->setNbExemplaires(2)
            ->setDateEdition(new \DateTime(($annee ?? 2020).'-01-01'))->setEditeur($editeur)->setCategorie($categorie)->setResume($resume);
        if ($avecAuteur) {
            $auteur = (new Auteur())->setPrenom('Leila')->setNom('Trabelsi');
            $livre->addAuteur($auteur);
            $this->em->persist($auteur);
        }
        foreach ([$editeur, $categorie, $livre] as $o) {
            $this->em->persist($o);
        }
        $this->em->flush();

        return $livre;
    }

    /** Un ISBN-13 aléatoire (unique en base) : valide, ou avec une mauvaise clé de contrôle. */
    private static function isbn(bool $valide = true): string
    {
        $base = '978'.str_pad((string) random_int(0, 999999999), 9, '0', \STR_PAD_LEFT);
        $somme = 0;
        foreach (str_split($base) as $i => $c) {
            $somme += (int) $c * (0 === $i % 2 ? 1 : 3);
        }
        $cle = (10 - $somme % 10) % 10;

        return $base.($valide ? $cle : ($cle + 1) % 10);
    }

    public function testLaRecommandationNeGardeQueDesLivresDuCatalogue(): void
    {
        $reseaux = $this->livre('Réseaux '.$this->mot);
        $securite = $this->livre('Sécurité '.$this->mot);
        $this->llm->repondra(new LlmResponse(json_encode([
            'intro' => 'Voici mes suggestions.',
            'recommandations' => [
                ['id' => $reseaux->getId(), 'pertinence' => 5, 'raison' => 'Idéal pour débuter.'],
                ['id' => 99999999, 'pertinence' => 5, 'raison' => 'Livre inventé.'],                 // n'existe pas : retiré
                ['id' => $reseaux->getId(), 'pertinence' => 5, 'raison' => 'Doublon.'],             // doublon : retiré
                ['id' => $securite->getId(), 'pertinence' => 4, 'raison' => 'Pour aller plus loin.'],
            ],
        ])));

        $r = static::getContainer()->get(RecommandationLivres::class)->recommander('débuter en réseaux '.$this->mot);

        self::assertFalse($r['secours']);
        self::assertSame([$reseaux->getId(), $securite->getId()], array_column($r['items'], 'id'));
        self::assertSame('Idéal pour débuter.', $r['items'][0]['raison']);
        // Le modèle a reçu le vrai catalogue (avec la disponibilité) et un schéma JSON imposé.
        self::assertArrayHasKey('format', $this->llm->appels[0]['options']);
        self::assertStringContainsString('Réseaux '.$this->mot, $this->llm->appels[0]['messages'][1]['content']);
    }

    public function testUnLivreHorsSujetNEstJamaisPropose(): void
    {
        $sql = $this->livre('Bases de données SQL '.$this->mot);
        $linux = $this->livre('Administration Linux '.$this->mot);
        $this->llm->repondra(new LlmResponse(json_encode([
            'intro' => 'Pour votre examen :',
            'recommandations' => [
                ['id' => $sql->getId(), 'pertinence' => 5, 'raison' => 'Exactement le programme.'],
                ['id' => $linux->getId(), 'pertinence' => 2, 'raison' => 'Bien que ce livre soit axé sur Linux…'],   // hors sujet : retiré
            ],
        ])));

        $r = static::getContainer()->get(RecommandationLivres::class)->recommander('Je prépare un examen de bases de données');

        self::assertSame([$sql->getId()], array_column($r['items'], 'id'));
        self::assertSame(5, $r['items'][0]['pertinence']);
    }

    public function testSiToutEstHorsSujetLaListeEstVideEtLIntroLeDit(): void
    {
        $linux = $this->livre('Administration Linux '.$this->mot);
        $this->llm->repondra(new LlmResponse(json_encode([
            'intro' => 'Voici un livre qui pourrait aider.',
            'recommandations' => [['id' => $linux->getId(), 'pertinence' => 3, 'raison' => 'Lien indirect.']],
        ])));

        $r = static::getContainer()->get(RecommandationLivres::class)->recommander('un livre de cuisine tunisienne');

        self::assertSame([], $r['items']);
        self::assertStringContainsString('Aucun livre du catalogue', $r['intro']);
    }

    public function testSansIALesMotsClesNeProposentQueDesLivresProches(): void
    {
        $this->livre('Cuisine du monde '.$this->mot);
        $this->llm->repondra(new LlmException('Service injoignable.'));

        // « examen » et « prépare » sont du contexte, pas le sujet : aucun livre ne parle de « zxqw ».
        $r = static::getContainer()->get(RecommandationLivres::class)->recommander('Je prépare un examen de zxqw');

        self::assertTrue($r['secours']);
        self::assertSame([], $r['items'], 'Pas de remplissage avec des livres sans rapport.');
        self::assertSame(['bases', 'donnees'], FichesLivres::mots('Je prépare un examen de bases de données'));
    }

    public function testSansIALaRechercheParMotsClesPrendLeRelais(): void
    {
        $livre = $this->livre('Cryptographie '.$this->mot);
        $this->llm->repondra(new LlmException('Service injoignable.'));

        $r = static::getContainer()->get(RecommandationLivres::class)->recommander('cryptographie '.$this->mot);

        self::assertTrue($r['secours']);
        self::assertSame($livre->getId(), $r['items'][0]['id'], 'Le lecteur a toujours des résultats.');
    }

    public function testRechercheParMotsClesIgnoreLesMotsVidesEtLesAccents(): void
    {
        self::assertSame(['reseaux', 'securite'], FichesLivres::mots('Je cherche un livre sur les Réseaux et la Sécurité'));
    }

    public function testValiditeDesIsbn(): void
    {
        self::assertTrue(ControleFiches::isbnValide('9780306406157'));
        self::assertTrue(ControleFiches::isbnValide('978-0-306-40615-7'));
        self::assertTrue(ControleFiches::isbnValide('0306406152'));
        self::assertTrue(ControleFiches::isbnValide('080442957X'));
        self::assertFalse(ControleFiches::isbnValide('9780306406158'));
        self::assertFalse(ControleFiches::isbnValide('123'));
    }

    public function testLeControleTrouveLesProblemesEtNeModifieRien(): void
    {
        $mauvaisIsbn = self::isbn(valide: false);
        $mauvais = $this->livre('Doublon '.$this->mot, isbn: $mauvaisIsbn, resume: 'Court.', annee: 1300, avecAuteur: false);
        $this->livre('Doublon '.$this->mot);
        $this->llm->repondra(new LlmResponse(json_encode(['corrections' => [
            ['id' => $mauvais->getId(), 'suggestion' => 'Ajouter un auteur ; ISBN à vérifier sur le livre.'],
            ['id' => 99999999, 'suggestion' => 'Fiche inventée.'],
        ]])));

        $controle = static::getContainer()->get(ControleFiches::class);
        $problemes = $controle->problemes([$mauvais])[$mauvais->getId()][1] ?? [];
        self::assertContains('ISBN invalide (la clé de contrôle ne correspond pas)', $problemes);
        self::assertContains('Aucun auteur', $problemes);
        self::assertContains('Résumé trop court (6 caractères)', $problemes);
        self::assertContains('Année d\'édition impossible (1300)', $problemes);

        $resultat = $controle->controler();
        $fiche = current(array_filter($resultat['items'], fn ($i) => $i['id'] === $mauvais->getId()));
        self::assertContains('Titre en double dans le catalogue', $fiche['problemes']);

        // La base n'a pas été modifiée par le contrôle.
        $this->em->clear();
        self::assertSame($mauvaisIsbn, $this->em->find(Livre::class, $mauvais->getId())->getIsbn());
    }

    public function testLeControleSansIAGardeLesProblemesTrouvesParLesRegles(): void
    {
        $this->livre('Sans auteur '.$this->mot, avecAuteur: false);
        $this->llm->repondra(new LlmException('Service injoignable.'));

        $resultat = static::getContainer()->get(ControleFiches::class)->controler();

        self::assertTrue($resultat['secours']);
        self::assertGreaterThan(0, $resultat['nombre']);
    }

    public function testAnalyseEtConseilsDAchatReposentSurLesChiffresDeLaBase(): void
    {
        $this->livre('Analyse '.$this->mot);
        $this->llm->repondra(new LlmResponse('- **Catégorie la plus fournie** : …'), new LlmResponse('- **Haute** : réseaux'));
        $analyse = static::getContainer()->get(AnalyseCatalogue::class);

        $r = $analyse->analyser('');
        self::assertFalse($r['secours']);
        self::assertGreaterThan(0, $r['stats']['total_livres']);
        self::assertArrayHasKey('categories_sous_representees', $r['stats']);
        // Question vide : la vue d'ensemble par défaut ; le modèle reçoit les STATISTIQUES et rien d'autre.
        self::assertStringContainsString(AnalyseCatalogue::QUESTION_PAR_DEFAUT, $this->llm->appels[0]['messages'][1]['content']);
        self::assertStringContainsString('STATISTIQUES', $this->llm->appels[0]['messages'][1]['content']);

        $achats = $analyse->conseillerAchats();
        self::assertSame('- **Haute** : réseaux', $achats['reponse']);
        self::assertArrayHasKey('titres_les_plus_empruntes', $achats['stats']);
    }
}
