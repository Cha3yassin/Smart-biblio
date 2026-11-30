<?php

namespace App\Controller;

use App\Form\AdherentType;
use App\Repository\AgentDecisionRepository;
use App\Repository\AgentSuiviRepository;
use App\Repository\EmpruntRepository;
use App\Repository\LivreRepository;
use App\Repository\UserRepository;
use App\Service\EmpruntService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Vitrine du design system « Modern Library Glass », en environnement de dev uniquement.
 * Tous les composants sont montrés avec les vraies données de la base.
 */
#[IsGranted('ROLE_ADMIN')]
final class DesignController extends AbstractController
{
    #[Route('/_design', name: 'app_design', methods: ['GET'], env: 'dev')]
    public function index(
        LivreRepository $livres,
        UserRepository $users,
        EmpruntRepository $emprunts,
        EmpruntService $empruntService,
        AgentDecisionRepository $decisions,
        AgentSuiviRepository $suivis,
        ClockInterface $clock,
    ): Response {
        $catalogue = $livres->findBy([], ['titre' => 'ASC'], 6);

        return $this->render('design/index.html.twig', [
            'stats' => [
                'livres' => $livres->count(),
                'adherents' => $users->countAdherents(),
                'enCours' => $emprunts->countEnCours(),
                'enRetard' => \count($emprunts->findEnRetard($clock->now())),
            ],
            'catalogue' => $catalogue,
            'disponibles' => array_combine(
                array_map(fn ($l) => $l->getId(), $catalogue),
                array_map(fn ($l) => $empruntService->exemplairesDisponibles($l), $catalogue),
            ),
            'derniersEmprunts' => \array_slice($emprunts->findAllAvecDetails(), 0, 5),
            'derniereDecision' => $decisions->findOneBy([], ['id' => 'DESC']),
            'suivi' => $suivis->findAVenir(null, 1)[0] ?? null,
            'form' => $this->createForm(AdherentType::class, null, ['avec_mot_de_passe' => true]),
        ]);
    }
}
