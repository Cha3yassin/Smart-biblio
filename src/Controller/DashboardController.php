<?php

namespace App\Controller;

use App\Repository\AgentDecisionRepository;
use App\Repository\AgentSuiviRepository;
use App\Repository\EmpruntRepository;
use App\Schedule;
use Symfony\Component\Clock\ClockInterface;
use App\Repository\LivreRepository;
use App\Repository\UserRepository;
use App\Service\EmpruntService;
use App\Service\StatistiquesService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_dashboard', methods: ['GET'])]
    public function index(
        LivreRepository $livres,
        UserRepository $adherents,
        EmpruntRepository $emprunts,
        EmpruntService $empruntService,
        StatistiquesService $statistiques,
        AgentSuiviRepository $suivis,
        AgentDecisionRepository $decisions,
        Schedule $schedule,
        ClockInterface $clock,
    ): Response {
        // Le tableau de bord est réservé au bibliothécaire ; les autres arrivent sur le catalogue.
        if (!$this->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute('app_livre_crud_index');
        }

        $enRetard = $empruntService->enRetard();

        return $this->render('dashboard/index.html.twig', [
            'stats' => [
                'livres' => $livres->count(),
                'adherents' => $adherents->countAdherents(),
                'enCours' => $emprunts->countEnCours(),
                'enRetard' => \count($enRetard),
            ],
            'enRetard' => $enRetard,
            'parMois' => $statistiques->empruntsParMois(),
            'parCategorie' => $statistiques->livresParCategorie(),
            // Retours attendus dans les 2 prochains jours (rappels possibles avant le retard).
            'echeancesProches' => $emprunts->findEcheancesProches($clock->now(), 2),
            // Résumé de l'agent IA.
            'agent' => [
                'prochaineTournee' => $schedule->prochaineTourneeAgent($clock->now()),
                'suivis' => $suivis->findAVenir(null, 3),
                'derniereDecision' => $decisions->findOneBy([], ['id' => 'DESC']),
            ],
        ]);
    }
}
