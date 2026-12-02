<?php

namespace App\Tests\Controller;

use App\AI\Llm\LlmClientInterface;
use App\AI\Llm\LlmResponse;
use App\Entity\Conversation;
use App\Entity\User;
use App\Repository\ConversationRepository;
use App\Tests\AI\FakeLlmClient;
use App\Tests\UtilisateursTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** « Parler au bibliothécaire » : de la demande de l'adhérent à la réponse du bibliothécaire, dans le même fil. */
class MessagerieBibliothecaireTest extends WebTestCase
{
    use UtilisateursTrait;

    private KernelBrowser $client;
    private FakeLlmClient $llm;
    private User $adherent;
    private User $bibliothecaire;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->llm = new FakeLlmClient();
        static::getContainer()->set(LlmClientInterface::class, $this->llm);
        $this->adherent = $this->creerUtilisateur()->setPrenom('Nour');
        $this->bibliothecaire = $this->creerUtilisateur(['ROLE_ADMIN'])->setPrenom('Salma');
        static::getContainer()->get('doctrine')->getManager()->flush();
        $this->client->loginUser($this->adherent);
    }

    /** L'adhérent ouvre l'assistant et choisit « Parler au bibliothécaire ». Retourne l'adresse de la discussion. */
    private function demanderLeBibliothecaire(): string
    {
        $this->client->request('GET', '/assistant');
        $this->client->submitForm('Parler au bibliothécaire');
        self::assertResponseRedirects();

        return strtok($this->client->getResponse()->headers->get('Location'), '#');
    }

    private function conversation(string $url): Conversation
    {
        $id = (int) basename($url);
        $em = static::getContainer()->get('doctrine')->getManager();
        $em->clear();

        return $em->find(Conversation::class, $id);
    }

    public function testLeBibliothecaireEstNotifieEtRepondDansLeMemeFil(): void
    {
        // 1. L'adhérent demande le bibliothécaire, puis lui écrit : l'IA ne répond pas.
        $url = $this->demanderLeBibliothecaire();
        $this->client->request('GET', $url);
        self::assertSelectorTextContains('.chat-note', 'transmise au bibliothécaire');
        self::assertSelectorTextContains('.chat-head', 'Avec le bibliothécaire');

        $this->client->submitForm('Envoyer', ['question_assistant[question]' => 'Puis-je prolonger mon emprunt ?']);
        self::assertResponseRedirects($url.'#fin');
        self::assertCount(0, $this->llm->appels, 'En mode bibliothécaire, l\'IA ne doit pas répondre.');
        self::assertTrue($this->conversation($url)->isAttenteBibliothecaire());

        // 2. Le bibliothécaire voit la notification et la demande.
        $this->client->loginUser($this->bibliothecaire);
        $this->client->request('GET', '/messages');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.app-nav-badge');
        $lien = $this->client->getCrawler()->filter(sprintf('a[href^="/messages/%d"]', basename($url)));
        self::assertGreaterThan(0, $lien->count());

        // 3. Il répond dans le fil : il voit aussi la question de l'adhérent.
        $this->client->request('GET', '/messages/'.basename($url));
        self::assertSelectorTextContains('.chat', 'Puis-je prolonger mon emprunt ?');
        $this->client->submitForm('Répondre', ['reponse_bibliothecaire[message]' => 'Oui, passez au comptoir avec votre carte.']);
        self::assertResponseRedirects();
        $conversation = $this->conversation($url);
        self::assertFalse($conversation->isAttenteBibliothecaire());
        self::assertTrue($conversation->isReponseNonLue());

        // 4. L'adhérent est notifié (pastille sur la mascotte), puis lit la réponse dans le même chat.
        $this->client->loginUser($this->adherent);
        $this->client->request('GET', '/mes-emprunts');
        self::assertSelectorTextContains('#mascotte .mascotte-badge', '1');
        $this->client->request('GET', '/assistant');
        self::assertSelectorTextContains('.chat-history', 'Nouveau');

        $this->client->request('GET', $url);
        self::assertSelectorTextContains('.bubble-human', 'Oui, passez au comptoir avec votre carte.');
        self::assertSelectorTextContains('.msg-human', 'Bibliothécaire · Salma');
        self::assertFalse($this->conversation($url)->isReponseNonLue(), 'Ouvrir la discussion marque la réponse comme lue.');

        // 5. La page sait qu'il y a du nouveau grâce à l'id du dernier message.
        $this->client->request('GET', $url.'/etat');
        $etat = json_decode($this->client->getResponse()->getContent(), true);
        self::assertGreaterThan(0, $etat['dernier']);
        self::assertTrue($etat['bibliothecaire']);
    }

    public function testRevenirALAssistantRendLaMainALIA(): void
    {
        $url = $this->demanderLeBibliothecaire();
        $this->client->request('GET', $url);
        $this->client->submitForm('Revenir à l\'assistant IA');
        self::assertFalse($this->conversation($url)->isAvecBibliothecaire());

        $this->llm->repondra(new LlmResponse('Bonjour Nour !'));
        $this->client->request('GET', $url);
        $this->client->submitForm('Envoyer', ['question_assistant[question]' => 'Bonjour']);
        self::assertCount(1, $this->llm->appels, 'Revenue à l\'assistant, la question part de nouveau à l\'IA.');
    }

    public function testLeBibliothecairePeutCloturerLEchange(): void
    {
        $url = $this->demanderLeBibliothecaire();

        $this->client->loginUser($this->bibliothecaire);
        $this->client->request('GET', '/messages/'.basename($url));
        $this->client->submitForm('Clôturer l\'échange');
        self::assertResponseRedirects('/messages');

        $conversation = $this->conversation($url);
        self::assertFalse($conversation->isAvecBibliothecaire());
        self::assertFalse($conversation->isAttenteBibliothecaire());
        self::assertNotContains($conversation->getId(), array_map(fn (Conversation $c) => $c->getId(), static::getContainer()->get(ConversationRepository::class)->findPourBibliothecaire()));
    }

    public function testLesMessagesSontReservesAuBibliothecaireEtAuProprietaire(): void
    {
        $url = $this->demanderLeBibliothecaire();

        // Un adhérent n'a pas accès à la boîte du bibliothécaire.
        $this->client->request('GET', '/messages');
        self::assertResponseStatusCodeSame(403);

        // Un autre adhérent ne voit pas cette discussion.
        $this->client->loginUser($this->creerUtilisateur());
        $this->client->request('GET', $url.'/etat');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', $url.'/bibliothecaire');
        self::assertResponseStatusCodeSame(404);
    }
}
