<?php

namespace App\Tests\Controller;

use App\AI\Llm\LlmClientInterface;
use App\AI\Llm\LlmResponse;
use App\AI\Llm\ToolCall;
use App\Entity\Editeur;
use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\User;
use App\Tests\AI\FakeLlmClient;
use App\Tests\UtilisateursTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** L'espace IA (une seule page, en onglets), la mascotte de l'assistant, et l'assistant selon le rôle. */
class OutilsIAControllerTest extends WebTestCase
{
    use UtilisateursTrait;

    private KernelBrowser $client;
    private FakeLlmClient $llm;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->llm = new FakeLlmClient();
        static::getContainer()->set(LlmClientInterface::class, $this->llm);
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    private function livre(string $titre): Livre
    {
        $editeur = (new Editeur())->setNomEditeur('Ed')->setPays('TN')->setAdresse('Tunis')->setTelephone('0');
        $livre = (new Livre())->setTitre($titre)->setIsbn(substr(str_pad((string) random_int(0, \PHP_INT_MAX), 13, '0'), 0, 13))
            ->setNbPages(10)->setPrix(1)->setNbExemplaires(2)->setDateEdition(new \DateTime('2020-01-01'))->setEditeur($editeur);
        $this->em->persist($editeur);
        $this->em->persist($livre);
        $this->em->flush();

        return $livre;
    }

    public function testTrouverUnLivreAfficheLesSuggestionsEtLeBoutonDemander(): void
    {
        $livre = $this->livre('Réseaux pour débutants '.uniqid());
        $this->llm->repondra(new LlmResponse(json_encode([
            'intro' => 'Voici un bon point de départ.',
            'recommandations' => [['id' => $livre->getId(), 'pertinence' => 5, 'raison' => 'Clair et progressif.']],
        ])));
        $this->client->loginUser($this->creerUtilisateur());

        $this->client->request('GET', '/ia');
        $this->client->submitForm('Trouver mes livres', ['demande' => 'un livre pour débuter en réseaux']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.reco-card', $livre->getTitre());
        self::assertSelectorTextContains('.reco-card', 'Clair et progressif.');
        self::assertSelectorExists('.reco-card form[action="/livre/'.$livre->getId().'/demander"]');
    }

    public function testLesOutilsDuCatalogueSontReservesAuBibliothecaire(): void
    {
        $this->client->loginUser($this->creerUtilisateur());

        // L'adhérent n'a que « Trouver un livre », sans onglets du personnel.
        $this->client->request('GET', '/ia');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.app-tabs');

        foreach (['analyse', 'achats', 'controle'] as $onglet) {
            $this->client->request('GET', '/ia?onglet='.$onglet);
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testLeBibliothecaireLanceLAnalyseEtLeControle(): void
    {
        $this->livre('Fiche sans auteur '.uniqid());
        $this->client->loginUser($this->creerUtilisateur(['ROLE_ADMIN']));

        // Les quatre outils sont des onglets de la même page.
        $this->client->request('GET', '/ia');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(4, '.app-tabs .app-tab');

        // Analyse : les chiffres sont affichés tout de suite, sans IA.
        $this->client->request('GET', '/ia?onglet=analyse');
        self::assertSelectorTextContains('.stat-strip', 'Exemplaires');
        self::assertCount(0, $this->llm->appels);

        // Puis la réponse de l'IA sur demande.
        $this->llm->repondra(new LlmResponse('- **Développement logiciel** est la catégorie la plus fournie.'));
        $this->client->submitForm('Analyser le catalogue');
        self::assertSelectorTextContains('.ia-texte', 'Développement logiciel');

        // Contrôle des fiches : les problèmes trouvés par les règles s'affichent.
        $this->llm->repondra(new LlmResponse(json_encode(['corrections' => []])));
        $this->client->request('GET', '/ia?onglet=controle');
        $this->client->submitForm('Lancer le contrôle');
        self::assertSelectorTextContains('.controle-table', 'Aucun auteur');
    }

    public function testLAssistantDuBibliothecaireALesOutilsDuPersonnel(): void
    {
        $admin = $this->creerUtilisateur(['ROLE_ADMIN']);
        $adherent = $this->creerUtilisateur()->setPrenom('Rania')->setNom('Retard');
        $livre = $this->livre('Livre en retard '.uniqid());
        $prevu = new \DateTimeImmutable('today -4 days');
        $this->em->persist((new Emprunt())->setLivre($livre)->setAdherent($adherent)->setDateEmprunt($prevu->modify('-15 days'))->setDateRetourPrevue($prevu));
        $this->em->flush();

        $this->llm->repondra(
            new LlmResponse('', [new ToolCall('emprunts_bibliotheque', ['filtre' => 'en_retard'])]),
            new LlmResponse('- **Rania Retard** : 4 jours de retard.'),
        );
        $this->client->loginUser($admin);
        $this->client->request('GET', '/assistant');
        $this->client->submitForm('Envoyer', ['question_assistant[question]' => 'Qui est en retard ?']);

        // Le modèle avait les outils du personnel, et l'outil a renvoyé l'adhérent en retard.
        $outils = array_column(array_column($this->llm->appels[0]['options']['tools'], 'function'), 'name');
        self::assertContains('emprunts_bibliotheque', $outils);
        self::assertContains('recherche_adherent', $outils);
        self::assertStringContainsString('Rania Retard', json_encode($this->llm->appels[1]['messages'], \JSON_UNESCAPED_UNICODE));
    }

    public function testUnAdherentNAJamaisLesOutilsDuPersonnel(): void
    {
        $this->llm->repondra(new LlmResponse('Je ne peux répondre que sur vos propres emprunts.'));
        $this->client->loginUser($this->creerUtilisateur());
        $this->client->request('GET', '/assistant');
        $this->client->submitForm('Envoyer', ['question_assistant[question]' => 'Qui est en retard dans la bibliothèque ?']);

        $outils = array_column(array_column($this->llm->appels[0]['options']['tools'], 'function'), 'name');
        self::assertContains('mes_emprunts', $outils);
        self::assertNotContains('emprunts_bibliotheque', $outils);
        self::assertNotContains('recherche_adherent', $outils);
        self::assertNotContains('activite_bibliotheque', $outils);
    }

    public function testLaMascotteOuvreLAssistantEnModeFenetre(): void
    {
        $this->client->loginUser($this->creerUtilisateur());

        // La mascotte est sur les pages… mais pas sur l'assistant en pleine page.
        $this->client->request('GET', '/ia');
        self::assertSelectorExists('#mascotte[data-src="/assistant?w=1"] .mascotte-bouton');
        $this->client->request('GET', '/assistant');
        self::assertSelectorNotExists('#mascotte');

        // Dans la fenêtre : l'assistant seul, sans menu, et le mode suit la redirection.
        $this->llm->repondra(new LlmResponse("Vous n'avez aucun emprunt en cours."));
        $this->client->request('GET', '/assistant?w=1');
        self::assertSelectorExists('body.widget-body .chat-card.is-widget');
        self::assertSelectorNotExists('.app-sidebar');
        self::assertSelectorNotExists('#mascotte');

        $this->client->submitForm('Envoyer', ['question_assistant[question]' => "Qu'est-ce que je dois rendre ?"]);
        self::assertResponseRedirects();
        self::assertStringContainsString('w=1', $this->client->getResponse()->headers->get('Location'));
        $this->client->followRedirect();
        self::assertSelectorExists('body.widget-body');
        self::assertSelectorTextContains('.bubble-ai', 'aucun emprunt en cours');
    }
}
