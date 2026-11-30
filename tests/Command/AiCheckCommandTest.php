<?php

namespace App\Tests\Command;

use App\AI\Llm\LlmClientInterface;
use App\AI\Llm\LlmException;
use App\AI\Llm\LlmResponse;
use App\Tests\AI\FakeLlmClient;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class AiCheckCommandTest extends KernelTestCase
{
    private function executer(FakeLlmClient $llm): CommandTester
    {
        self::bootKernel();
        // On remplace le vrai client d'IA par le faux, uniquement pour ce test.
        static::getContainer()->set(LlmClientInterface::class, $llm);

        $tester = new CommandTester((new Application(self::$kernel))->find('app:ai:check'));
        $tester->execute([]);

        return $tester;
    }

    public function testToutVaBien(): void
    {
        $llm = (new FakeLlmClient())->repondra(
            new LlmResponse('Je suis l\'assistant de la bibliothèque.', dureeMs: 900, tokensReponse: 9),
            new LlmResponse('{"relancer": true, "raison": "4 jours de retard"}', dureeMs: 700),
        );

        $tester = $this->executer($llm);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('assistant de la bibliothèque', $tester->getDisplay());
        self::assertStringContainsString('est prête pour l\'agent', $tester->getDisplay());
        self::assertArrayHasKey('format', $llm->appels[1]['options']);
    }

    public function testServiceInjoignable(): void
    {
        $tester = $this->executer(new FakeLlmClient(serveurEnPanne: new LlmException("Le service d'IA est injoignable (connexion Internet ?).")));

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('injoignable', $tester->getDisplay());
        self::assertStringContainsString('OPENROUTER_API_KEY', $tester->getDisplay());
    }

    public function testModeleInexistant(): void
    {
        $tester = $this->executer(new FakeLlmClient(model: 'inconnu/modele', modeles: ['openai/gpt-4o-mini']));

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('openrouter.ai/models', $tester->getDisplay());
    }

    public function testJsonNeRespectantPasLeSchema(): void
    {
        $llm = (new FakeLlmClient())->repondra(
            new LlmResponse('Bonjour.'),
            new LlmResponse('{"reponse": "oui"}'),
        );

        $tester = $this->executer($llm);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('ne respecte pas le schéma', $tester->getDisplay());
    }
}
