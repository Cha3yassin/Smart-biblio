<?php

namespace App\Tests\Controller;

use App\Entity\AgentDecision;
use App\Entity\AgentRun;
use App\Entity\Editeur;
use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\User;
use App\Enum\ActionAgent;
use App\Enum\NiveauRelance;
use App\Tests\UtilisateursTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** La liste des emprunts : onglets par statut, recherche, filtre sur la décision de l'IA, pagination. */
class EmpruntListeTest extends WebTestCase
{
    use UtilisateursTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Editeur $editeur;
    private AgentRun $run;
    /** Un mot unique à ce test, pour ne retrouver que ses emprunts avec la recherche. */
    private string $marque;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser($this->creerUtilisateur(['ROLE_ADMIN']));
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->marque = 'Liste'.uniqid();
        $this->editeur = (new Editeur())->setNomEditeur('Ed')->setPays('TN')->setAdresse('Tunis')->setTelephone('0');
        $this->em->persist($this->editeur);
        $this->run = new AgentRun('cli', true, new \DateTimeImmutable());
        $this->em->persist($this->run);
    }

    /** Un emprunt de test : $retard jours de retard (négatif = pas encore échu), rendu ou non, décision de l'IA éventuelle. */
    private function emprunt(string $nom, int $retard, bool $rendu = false, ?ActionAgent $ia = null): Emprunt
    {
        $adherent = $this->creerUtilisateur()->setPrenom($nom)->setNom($this->marque);
        $livre = (new Livre())->setTitre($this->marque.' '.$nom)->setIsbn(substr(str_pad((string) random_int(0, \PHP_INT_MAX), 13, '0'), 0, 13))
            ->setNbPages(10)->setPrix(1)->setNbExemplaires(2)->setDateEdition(new \DateTime('2020-01-01'))->setEditeur($this->editeur);
        $prevu = new \DateTimeImmutable(sprintf('today %+d days', -$retard));
        $emprunt = (new Emprunt())->setLivre($livre)->setAdherent($adherent)->setDateEmprunt($prevu->modify('-15 days'))->setDateRetourPrevue($prevu);
        if ($rendu) {
            $emprunt->setDateRetourReelle(new \DateTimeImmutable('today'));
        }
        $this->em->persist($livre);
        $this->em->persist($emprunt);
        if ($ia) {
            $d = new AgentDecision($this->run, $emprunt, NiveauRelance::Retard2, max(0, $retard), new \DateTimeImmutable());
            $d->decider($ia, $ia, 'Raison '.$nom, ActionAgent::Attendre === $ia ? null : 'Message pour '.$nom, 'llm', [], 500);
            $this->em->persist($d);
        }
        $this->em->flush();

        return $emprunt;
    }

    private function lignes(string $url): string
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $crawler->filter('.emprunts-table tbody')->text();
    }

    public function testOngletsParStatut(): void
    {
        $this->emprunt('Encours', -3);
        $this->emprunt('Retard', 5);
        $this->emprunt('Rendu', 2, rendu: true);
        $q = '&q='.$this->marque;

        $tous = $this->lignes('/emprunt?onglet=tous'.$q);
        self::assertStringContainsString('Encours', $tous);
        self::assertStringContainsString('Retard', $tous);
        self::assertStringContainsString('Rendu', $tous);

        $enCours = $this->lignes('/emprunt?onglet=en-cours'.$q);
        self::assertStringContainsString('Encours', $enCours);
        self::assertStringContainsString('Retard', $enCours);
        self::assertStringNotContainsString($this->marque.' Rendu', $enCours);

        $enRetard = $this->lignes('/emprunt?onglet=en-retard'.$q);
        self::assertStringContainsString('Retard', $enRetard);
        self::assertStringNotContainsString('Encours', $enRetard);

        $rendus = $this->lignes('/emprunt?onglet=rendus'.$q);
        self::assertStringContainsString('Rendu', $rendus);
        self::assertStringNotContainsString('Encours', $rendus);

        self::assertSelectorTextContains('.app-tab.is-active', 'Rendus');
        self::assertCount(4, $this->client->getCrawler()->filter('.app-tabs a'));
    }

    public function testLaDecisionDeLIaEstAfficheeEtFiltrable(): void
    {
        $this->emprunt('Relance', 2, ia: ActionAgent::Relancer);
        $this->emprunt('Signale', 9, ia: ActionAgent::Escalader);
        $this->emprunt('Jamais', 1);
        $q = '&q='.$this->marque;

        // La décision et son détail sont visibles dans la liste.
        $tous = $this->lignes('/emprunt?onglet=tous'.$q);
        self::assertStringContainsString('Relancé', $tous);
        self::assertStringContainsString('Signalé au bibliothécaire', $tous);
        self::assertStringContainsString('Pas encore examiné', $tous);
        self::assertStringContainsString('Raison Signale', $tous);

        // Filtre « Signalé au bibliothécaire » : seulement ce cas.
        $signales = $this->lignes('/emprunt?onglet=tous&ia=escalader'.$q);
        self::assertStringContainsString($this->marque.' Signale', $signales);
        self::assertStringNotContainsString($this->marque.' Relance', $signales);

        // Filtre « Pas encore examiné ».
        $jamais = $this->lignes('/emprunt?onglet=tous&ia=aucune'.$q);
        self::assertStringContainsString($this->marque.' Jamais', $jamais);
        self::assertStringNotContainsString($this->marque.' Signale', $jamais);

        // Le formulaire garde l'onglet, et un filtre sans résultat le dit.
        $this->lignes('/emprunt?onglet=rendus&ia=escalader'.$q);
        self::assertSelectorTextContains('.emprunts-table', 'Aucun emprunt ne correspond');
    }

    public function testUnLivreRenduNAfficheplusLAncienneDecision(): void
    {
        $this->emprunt('Revenu', 4, rendu: true, ia: ActionAgent::Attendre);
        $q = '&q='.$this->marque;

        // « Livre rendu » à la place de « En attente » ; l'ancienne décision reste lisible en historique.
        $rendus = $this->lignes('/emprunt?onglet=rendus'.$q);
        self::assertStringContainsString('Livre rendu', $rendus);
        self::assertStringContainsString('Avant le retour', $rendus);
        self::assertStringNotContainsString('Pas encore examiné', $rendus);
        self::assertSelectorNotExists('.emprunts-table .pill-warning');

        // Le filtre « En attente » ne remonte pas un livre déjà rendu.
        $this->lignes('/emprunt?onglet=tous&ia=attendre'.$q);
        self::assertSelectorTextContains('.emprunts-table', 'Aucun emprunt ne correspond');
    }

    public function testPaginationDeDixLignesQuiGardeLesFiltres(): void
    {
        for ($i = 1; $i <= 12; ++$i) {
            $this->emprunt('Page'.$i, 3);
        }

        $crawler = $this->client->request('GET', '/emprunt?onglet=en-retard&q='.$this->marque);
        self::assertCount(10, $crawler->filter('.emprunts-table tbody tr'));
        self::assertSelectorTextContains('.table-pagination', '1–10 sur 12');

        $suivante = $crawler->filter('.table-pagination a[aria-label="Page suivante"]')->attr('href');
        self::assertStringContainsString('onglet=en-retard', $suivante);
        self::assertStringContainsString('q='.$this->marque, $suivante);

        $crawler = $this->client->request('GET', $suivante);
        self::assertCount(2, $crawler->filter('.emprunts-table tbody tr'));
        self::assertSelectorTextContains('.table-pagination', '11–12 sur 12');
    }

    public function testUnOngletInconnuEstRefuse(): void
    {
        $this->client->request('GET', '/emprunt?onglet=nimporte-quoi');

        self::assertResponseStatusCodeSame(404);
    }
}
