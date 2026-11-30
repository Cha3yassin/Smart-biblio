<?php

namespace App\Tests\AI\Safety;

use App\AI\Agent\Situation;
use App\AI\Safety\ActionValidator;
use App\AI\Safety\ReglesRelance;
use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\User;
use App\Enum\ActionAgent;
use App\Enum\CanalNotification;
use App\Enum\NiveauRelance;
use App\Entity\AgentSuivi;
use App\Repository\AgentDecisionRepository;
use App\Repository\AgentSuiviRepository;
use PHPUnit\Framework\TestCase;

/** Les garde-fous PHP, testés sans base ni LLM. */
class ReglesEtValidationTest extends TestCase
{
    private const AUJOURDHUI = '2026-11-20 10:00';

    private function emprunt(string $prevu, bool $consentement = true, ?string $whatsapp = '+21650000001'): Emprunt
    {
        $adherent = (new User())->setEmail('a@test.local')->setPrenom('Sami')->setNom('Ben Ali')
            ->setConsentementRelances($consentement)->setWhatsapp($whatsapp)->setCanalPrefere(CanalNotification::WhatsApp);

        return (new Emprunt())->setAdherent($adherent)->setLivre((new Livre())->setTitre('Symfony : le guide complet'))
            ->setDateEmprunt((new \DateTimeImmutable($prevu))->modify('-15 days'))
            ->setDateRetourPrevue(new \DateTimeImmutable($prevu));
    }

    private function regles(bool $dejaTraite = false, ?string $derniereRelance = null, ?AgentSuivi $suivi = null): ReglesRelance
    {
        $repo = $this->createStub(AgentDecisionRepository::class);
        $repo->method('dejaTraite')->willReturn($dejaTraite);
        $repo->method('derniereRelance')->willReturn($derniereRelance ? new \DateTimeImmutable($derniereRelance) : null);
        $suivis = $this->createStub(AgentSuiviRepository::class);
        $suivis->method('enAttentePour')->willReturn($suivi);

        return new ReglesRelance($repo, $suivis);
    }

    public function testUnSuiviPlanifieMetLEmpruntEnPauseJusquASaDate(): void
    {
        $emprunt = $this->emprunt('2026-11-16');
        $suivi = new AgentSuivi($emprunt, null, new \DateTimeImmutable('2026-11-23'), 'Il a promis de passer lundi.', 'llm', $this->maintenant());

        $raison = $this->regles(suivi: $suivi)->evaluer($emprunt, $this->maintenant());
        self::assertIsString($raison);
        self::assertStringContainsString('suivi prévu le 23/11/2026', $raison);

        // Le jour du suivi, l'emprunt est de nouveau examiné.
        self::assertInstanceOf(Situation::class, $this->regles(suivi: $suivi)->evaluer($emprunt, new \DateTimeImmutable('2026-11-23 09:00')));
    }

    private function maintenant(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::AUJOURDHUI);
    }

    public function testNiveauxSelonLeRetard(): void
    {
        self::assertSame(NiveauRelance::Rappel, NiveauRelance::pour(0, 2));
        self::assertNull(NiveauRelance::pour(0, 3));
        self::assertSame(NiveauRelance::Retard1, NiveauRelance::pour(1, -1));
        self::assertSame(NiveauRelance::Retard2, NiveauRelance::pour(4, -4));
        self::assertSame(NiveauRelance::Escalade, NiveauRelance::pour(10, -10));
    }

    public function testExempleDuCahierDesCharges(): void
    {
        // Emprunté le 1er/11, à rendre le 16/11 ; le 20/11 : 4 jours de retard.
        $s = $this->regles()->evaluer($this->emprunt('2026-11-16'), $this->maintenant());

        self::assertInstanceOf(Situation::class, $s);
        self::assertSame(NiveauRelance::Retard2, $s->niveau);
        self::assertSame(4, $s->joursDeRetard);
        self::assertTrue($s->permet(ActionAgent::Relancer));
        self::assertSame('email', $s->canal, 'Les rappels partent par e-mail (WhatsApp pas encore branché).');
    }

    public function testEcheanceLointaineIgnoree(): void
    {
        self::assertIsString($this->regles()->evaluer($this->emprunt('2026-11-30'), $this->maintenant()));
    }

    public function testDejaTraiteAuMemeNiveauIgnore(): void
    {
        $raison = $this->regles(dejaTraite: true)->evaluer($this->emprunt('2026-11-16'), $this->maintenant());

        self::assertIsString($raison);
        self::assertStringContainsString('déjà traité', $raison);
    }

    public function testSansConsentementOnNePeutPasRelancer(): void
    {
        $s = $this->regles()->evaluer($this->emprunt('2026-11-18', consentement: false), $this->maintenant());

        self::assertFalse($s->permet(ActionAgent::Relancer));
        self::assertTrue($s->permet(ActionAgent::Escalader));
        self::assertNull($s->canal);
        self::assertStringContainsString('pas accepté', $s->contraintes[0]);
    }

    public function testPasDeuxRelancesEn24h(): void
    {
        $s = $this->regles(derniereRelance: '2026-11-20 06:00')->evaluer($this->emprunt('2026-11-18'), $this->maintenant());

        self::assertFalse($s->permet(ActionAgent::Relancer));
    }

    public function testValidationRefuseUneActionInterdite(): void
    {
        $s = $this->regles()->evaluer($this->emprunt('2026-11-18', consentement: false), $this->maintenant());

        $d = (new ActionValidator())->valider($s, ['action' => 'relancer', 'justification' => 'Il faut le prévenir.', 'message' => 'Bonjour Sami, rendez « Symfony : le guide complet ». La bibliothèque']);

        self::assertSame(ActionAgent::Relancer, $d->actionProposee);
        self::assertNotSame(ActionAgent::Relancer, $d->action);
        self::assertStringContainsString('refusée', $d->corrections[0]);
    }

    public function testLaNoteDEscaladeEstToujoursRedigeeParPhpSansCorrection(): void
    {
        $s = $this->regles()->evaluer($this->emprunt('2026-11-10'), $this->maintenant());

        $d = (new ActionValidator())->valider($s, ['action' => 'escalader', 'justification' => 'Retard grave.', 'message' => '']);

        self::assertSame(ActionAgent::Escalader, $d->action);
        self::assertStringStartsWith('À traiter :', $d->message);
        self::assertStringContainsString('Symfony : le guide complet', $d->message);
        self::assertSame([], $d->corrections, 'Une note d\'escalade rédigée par PHP n\'est pas une correction de l\'IA.');
    }

    public function testValidationAccepteUnBonMessage(): void
    {
        $s = $this->regles()->evaluer($this->emprunt('2026-11-18'), $this->maintenant());
        $message = 'Bonjour Sami, le livre « Symfony : le guide complet » devait être rendu le 18/11/2026. Merci de le rapporter rapidement. La bibliothèque';

        $d = (new ActionValidator())->valider($s, ['action' => 'relancer', 'justification' => 'Deux jours de retard.', 'message' => $message]);

        self::assertSame(ActionAgent::Relancer, $d->action);
        self::assertSame($message, $d->message);
        self::assertSame([], $d->corrections);
        self::assertSame('llm', $d->source);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function mauvaisMessages(): iterable
    {
        yield 'amende inventée' => ['Bonjour Sami, rendez « Symfony : le guide complet » sinon une amende de 5 dinars sera appliquée. La bibliothèque'];
        yield 'champ non rempli' => ['Bonjour [Prénom], rendez « Symfony : le guide complet » avant le [date]. La bibliothèque'];
        yield 'titre absent' => ['Bonjour Sami, merci de rapporter votre livre au plus vite. La bibliothèque'];
        yield 'trop court' => ['Rendez-le.'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('mauvaisMessages')]
    public function testValidationRemplaceLesMessagesDouteux(string $message): void
    {
        $s = $this->regles()->evaluer($this->emprunt('2026-11-18'), $this->maintenant());

        $d = (new ActionValidator())->valider($s, ['action' => 'relancer', 'justification' => 'x', 'message' => $message]);

        self::assertSame(ActionAgent::Relancer, $d->action);
        self::assertStringContainsString('Symfony : le guide complet', $d->message);
        self::assertStringContainsString('Sami', $d->message);
        self::assertStringContainsString('message remplacé', $d->corrections[0]);
    }

    public function testSansReponseDuModeleOnSeReplieSurLesRegles(): void
    {
        $s = $this->regles()->evaluer($this->emprunt('2026-11-18'), $this->maintenant());

        $d = (new ActionValidator())->valider($s, null);

        self::assertSame('repli', $d->source);
        self::assertSame($s->actionParDefaut(), $d->action);
        self::assertNotEmpty($d->message);
    }
}
