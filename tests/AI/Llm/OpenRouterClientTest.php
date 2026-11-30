<?php

namespace App\Tests\AI\Llm;

use App\AI\Llm\LlmException;
use App\AI\Llm\LlmResponse;
use App\AI\Llm\OpenRouterClient;
use App\AI\Llm\ToolCall;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

/** Le client est testé contre un faux serveur OpenRouter : aucun appel réseau, aucune clé réelle. */
class OpenRouterClientTest extends TestCase
{
    private ?array $requete = null;

    private function client(array $reponse, int $statut = 200, ?string $cle = 'cle-de-test'): OpenRouterClient
    {
        $http = new MockHttpClient(function (string $methode, string $url, array $options) use ($reponse, $statut) {
            $this->requete = ['url' => $url, 'entetes' => $options['headers'], 'corps' => json_decode($options['body'] ?? 'null', true)];

            return new JsonMockResponse($reponse, ['http_code' => $statut]);
        });

        return new OpenRouterClient($http, $cle, 'openai/gpt-4o-mini', 'https://openrouter.test/api/v1/');
    }

    public function testEnvoieLaConversationAvecLaCleEtLitLaReponse(): void
    {
        $r = $this->client([
            'model' => 'openai/gpt-4o-mini',
            'choices' => [['message' => ['role' => 'assistant', 'content' => "  Bonjour !\n"]]],
            'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 5],
        ])->chat([['role' => 'system', 'content' => 'Règles'], ['role' => 'user', 'content' => 'Salut']], ['temperature' => 0.7]);

        self::assertSame('https://openrouter.test/api/v1/chat/completions', $this->requete['url']);
        self::assertContains('Authorization: Bearer cle-de-test', $this->requete['entetes']);
        self::assertSame('openai/gpt-4o-mini', $this->requete['corps']['model']);
        self::assertSame(0.7, $this->requete['corps']['temperature']);
        self::assertSame(1500, $this->requete['corps']['max_tokens']);
        self::assertSame([['role' => 'system', 'content' => 'Règles'], ['role' => 'user', 'content' => 'Salut']], $this->requete['corps']['messages']);

        self::assertSame('Bonjour !', $r->content);
        self::assertSame(5, $r->tokensReponse);
        self::assertFalse($r->demandeDesOutils());
    }

    public function testLitLesAppelsDOutilsEtRenvoieLeursResultatsAvecLeurId(): void
    {
        $client = $this->client(['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [
            ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'mes_emprunts', 'arguments' => '{}']],
            ['id' => 'call_2', 'type' => 'function', 'function' => ['name' => 'rechercher_livre', 'arguments' => '{"titre":"PHP"}']],
        ]]]]]);
        $outils = [['type' => 'function', 'function' => ['name' => 'mes_emprunts', 'description' => 'Emprunts', 'parameters' => ['type' => 'object']]]];

        $r = $client->chat([['role' => 'user', 'content' => 'Q']], ['tools' => $outils]);

        self::assertSame($outils, $this->requete['corps']['tools']);
        self::assertSame(['mes_emprunts', 'rechercher_livre'], array_map(fn (ToolCall $a) => $a->name, $r->toolCalls));
        self::assertSame(['titre' => 'PHP'], $r->toolCalls[1]->arguments);
        self::assertSame('call_2', $r->toolCalls[1]->id);

        // Tour suivant : l'appel et ses résultats repartent au format OpenAI.
        $client->chat([
            ['role' => 'user', 'content' => 'Q'],
            $r->messageAssistant(),
            ['role' => 'tool', 'tool_call_id' => 'call_1', 'tool_name' => 'mes_emprunts', 'content' => '[]'],
            ['role' => 'tool', 'tool_call_id' => 'call_2', 'tool_name' => 'rechercher_livre', 'content' => '[]'],
        ]);
        $messages = $this->requete['corps']['messages'];
        self::assertSame('{"titre":"PHP"}', $messages[1]['tool_calls'][1]['function']['arguments']);
        self::assertSame('{}', $messages[1]['tool_calls'][0]['function']['arguments']);
        self::assertSame(['call_1', 'call_2'], [$messages[2]['tool_call_id'], $messages[3]['tool_call_id']]);
    }

    public function testSansIdLesResultatsSontAssociesDansLOrdre(): void
    {
        $client = $this->client(['choices' => [['message' => ['content' => 'ok']]]]);
        $client->chat([
            ['role' => 'user', 'content' => 'Q'],
            (new LlmResponse('', [new ToolCall('mes_emprunts')]))->messageAssistant(),
            ['role' => 'tool', 'tool_name' => 'mes_emprunts', 'content' => '[]'],
        ]);

        $messages = $this->requete['corps']['messages'];
        self::assertSame($messages[1]['tool_calls'][0]['id'], $messages[2]['tool_call_id']);
    }

    public function testSortieStructureeStricte(): void
    {
        $r = $this->client(['choices' => [['message' => ['content' => '{"action":"attendre"}']]]])
            ->chat([['role' => 'user', 'content' => 'Décide']], ['format' => [
                'type' => 'object',
                'properties' => ['action' => ['type' => 'string'], 'message' => ['type' => 'string']],
                'required' => ['action'],
            ]]);

        $format = $this->requete['corps']['response_format'];
        self::assertSame('json_schema', $format['type']);
        self::assertTrue($format['json_schema']['strict']);
        self::assertFalse($format['json_schema']['schema']['additionalProperties']);
        self::assertSame(['action', 'message'], $format['json_schema']['schema']['required']);
        self::assertSame(['action' => 'attendre'], $r->json());
    }

    public function testMessagesDErreurClairs(): void
    {
        foreach ([401 => 'OPENROUTER_API_KEY', 402 => 'Crédit OpenRouter épuisé', 404 => 'introuvable'] as $statut => $attendu) {
            try {
                $this->client(['error' => ['message' => 'x']], $statut)->chat([['role' => 'user', 'content' => 'Q']]);
                self::fail('Une LlmException était attendue.');
            } catch (LlmException $e) {
                self::assertStringContainsString($attendu, $e->getMessage());
            }
        }
    }

    public function testSansCleAucunAppelNEstFait(): void
    {
        $this->expectException(LlmException::class);
        $this->expectExceptionMessage('OPENROUTER_API_KEY');

        $this->client([], 200, '')->chat([['role' => 'user', 'content' => 'Q']]);
    }
}
