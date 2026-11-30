<?php

namespace App\Controller;

use App\Dto\Page;
use App\Entity\AgentDecision;
use App\Entity\AgentRun;
use App\Enum\ActionAgent;
use App\Message\ExecuterAgentMessage;
use App\Repository\AgentDecisionRepository;
use App\Repository\AgentRunRepository;
use App\Repository\AgentSuiviRepository;
use App\Schedule;
use App\Service\EmailRelance;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/agent')]
#[IsGranted('ROLE_ADMIN')]
final class AgentController extends AbstractController
{
    /** Période couverte par le résumé en haut de la page. */
    private const JOURS_RESUME = 7;
    /** Lignes par page dans les tableaux. */
    private const PAR_PAGE = 10;
    /** Les onglets de la page, dans l'ordre. */
    public const ONGLETS = ['apercu', 'a-traiter', 'decisions', 'a-revoir', 'technique'];

    #[Route(name: 'app_agent_index', methods: ['GET'])]
    public function index(
        AgentRunRepository $runs,
        AgentSuiviRepository $suivis,
        AgentDecisionRepository $decisions,
        Schedule $schedule,
        ClockInterface $clock,
        EmailRelance $emails,
        #[MapQueryParameter] string $onglet = 'apercu',
        #[MapQueryParameter] int $page = 1,
    ): Response {
        $onglet = \in_array($onglet, self::ONGLETS, true) ? $onglet : 'apercu';
        $maintenant = $clock->now();
        $runs->abandonnerLesRunsBloques($maintenant);
        $derniers = $runs->findDerniers(10);
        $suivisAVenir = $suivis->findAVenir();

        // Les décisions de la période ; dans le tableau, une seule ligne par emprunt (la plus récente).
        $recentes = $decisions->findDepuis($maintenant->modify(sprintf('-%d days', self::JOURS_RESUME))->setTime(0, 0), $maintenant);
        $parEmprunt = [];
        foreach ($recentes as $d) {
            $parEmprunt[$d->getEmprunt()->getId()] ??= $d;
        }
        $aTraiter = $decisions->findATraiter(500);

        // Seul le tableau de l'onglet ouvert est découpé en pages ; « page » ne vaut que pour lui.
        $tableaux = [
            'a-traiter' => $aTraiter,
            'decisions' => array_values($parEmprunt),
            'a-revoir' => $suivisAVenir,
        ];
        $pagination = isset($tableaux[$onglet]) ? Page::de($tableaux[$onglet], $page, self::PAR_PAGE) : null;

        return $this->render('agent/index.html.twig', [
            'onglet' => $onglet,
            'pagination' => $pagination,
            'totaux' => array_map('count', $tableaux),
            'runs' => $derniers,
            'actif' => array_any($derniers, fn (AgentRun $r) => $r->isActif()),
            'enCours' => array_find($derniers, fn (AgentRun $r) => $r->isActif()),
            'prochaineTournee' => $schedule->prochaineTourneeAgent($maintenant),
            'cron' => $schedule->getAgentCron(),
            'frequence' => self::decrireFrequence($schedule->getAgentCron()),
            'derniereAuto' => $runs->findOneBy(['declencheur' => 'scheduler'], ['id' => 'DESC']),
            'suivis' => $suivisAVenir,
            'joursResume' => self::JOURS_RESUME,
            'emailConfigure' => $emails->estConfigure(),
            'resume' => [
                'relances' => \count(array_filter($recentes, fn (AgentDecision $d) => ActionAgent::Relancer === $d->getAction())),
                'aTraiter' => \count($aTraiter),
                'enSuivi' => \count($suivisAVenir),
            ],
        ]);
    }

    /** La fréquence de la tournée en français simple (« 0 *\/6 * * * » → « Toutes les 6 heures »). */
    private static function decrireFrequence(string $cron): string
    {
        return match (true) {
            1 === preg_match('#^0 \*/(\d+) \* \* \*$#', trim($cron), $m) => sprintf('Toutes les %d heures', $m[1]),
            1 === preg_match('#^\*/(\d+) \* \* \* \*$#', trim($cron), $m) => sprintf('Toutes les %d minutes', $m[1]),
            1 === preg_match('#^0 \* \* \* \*$#', trim($cron)) => 'Toutes les heures',
            1 === preg_match('#^(\d+) (\d+) \* \* \*$#', trim($cron), $m) => sprintf('Tous les jours à %dh%02d', $m[2], $m[1]),
            default => sprintf('Selon le planning « %s »', $cron),
        };
    }

    #[Route('/lancer', name: 'app_agent_lancer', methods: ['POST'])]
    public function lancer(Request $request, AgentRunRepository $runs, EntityManagerInterface $em, MessageBusInterface $bus, ClockInterface $clock, EmailRelance $emails): Response
    {
        if (!$this->isCsrfTokenValid('agent-lancer', $request->getPayload()->getString('_token'))) {
            return $this->redirectToRoute('app_agent_index');
        }

        $runs->abandonnerLesRunsBloques($clock->now());
        if ($runs->existeUnRunActif()) {
            $this->addFlash('warning', 'Une exécution est déjà en attente ou en cours.');

            return $this->redirectToRoute('app_agent_index', [], Response::HTTP_SEE_OTHER);
        }

        // Simulation par défaut ; mode réel seulement si la case « Envoyer vraiment les e-mails » est cochée
        // et qu'un serveur d'e-mail est configuré.
        $envoyer = $request->getPayload()->getBoolean('envoyer') && $emails->estConfigure();
        $run = new AgentRun('manuel', !$envoyer, $clock->now());
        $em->persist($run);
        $em->flush();

        // L'agent tourne en arrière-plan : la page reste réactive même si le modèle met une minute à répondre.
        $bus->dispatch(new ExecuterAgentMessage($run->getId()));
        $this->addFlash('success', sprintf('Exécution n°%d lancée (%s). La page se met à jour toute seule.', $run->getId(), $run->isSimulation() ? 'simulation : aucun e-mail envoyé' : 'les rappels partent par e-mail'));

        return $this->redirectToRoute('app_agent_index', [], Response::HTTP_SEE_OTHER);
    }
}
