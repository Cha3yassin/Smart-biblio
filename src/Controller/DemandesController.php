<?php

namespace App\Controller;

use App\Dto\Page;
use App\Entity\DemandeEmprunt;
use App\Entity\User;
use App\Exception\DemandeImpossibleException;
use App\Repository\DemandeEmpruntRepository;
use App\Repository\EmpruntRepository;
use App\Service\DemandeEmpruntService;
use App\Service\EmpruntService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Côté bibliothécaire : les demandes d'emprunt en ligne, à accepter ou refuser. */
#[IsGranted('ROLE_ADMIN')]
#[Route('/demandes')]
final class DemandesController extends AbstractController
{
    /** Onglet → statut affiché (null = toutes). */
    private const ONGLETS = [
        'en-attente' => DemandeEmprunt::EN_ATTENTE,
        'acceptees' => DemandeEmprunt::ACCEPTEE,
        'refusees' => DemandeEmprunt::REFUSEE,
        'toutes' => null,
    ];

    public function __construct(
        private DemandeEmpruntRepository $demandes,
        private DemandeEmpruntService $service,
    ) {
    }

    #[Route('', name: 'app_demandes', methods: ['GET'])]
    public function index(
        EmpruntService $empruntService,
        EmpruntRepository $emprunts,
        #[MapQueryParameter] string $onglet = 'en-attente',
        #[MapQueryParameter] int $page = 1,
    ): Response {
        $onglet = \array_key_exists($onglet, self::ONGLETS) ? $onglet : 'en-attente';
        $pageDemandes = Page::de($this->demandes->findPourBibliothecaire(self::ONGLETS[$onglet]), $page, 10);

        // Pour décider vite : exemplaires disponibles et emprunts en cours de l'adhérent, pour les lignes affichées.
        $disponibles = [];
        $empruntsEnCours = [];
        foreach ($pageDemandes->elements as $d) {
            $disponibles[$d->getId()] = $empruntService->exemplairesDisponibles($d->getLivre());
            $empruntsEnCours[$d->getId()] = $emprunts->countEnCoursPourAdherent($d->getAdherent());
        }

        $compte = $this->demandes->compterParStatut();

        return $this->render('demandes/index.html.twig', [
            'onglet' => $onglet,
            'page' => $pageDemandes,
            'disponibles' => $disponibles,
            'empruntsEnCours' => $empruntsEnCours,
            'compteurs' => [
                'en-attente' => $compte[DemandeEmprunt::EN_ATTENTE],
                'acceptees' => $compte[DemandeEmprunt::ACCEPTEE],
                'refusees' => $compte[DemandeEmprunt::REFUSEE],
                'toutes' => array_sum($compte),
            ],
        ]);
    }

    #[Route('/{id}/accepter', name: 'app_demande_accepter', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function accepter(Request $request, DemandeEmprunt $demande, #[CurrentUser] User $bibliothecaire): Response
    {
        if ($this->isCsrfTokenValid('accepter-demande'.$demande->getId(), $request->getPayload()->getString('_token'))) {
            try {
                $emprunt = $this->service->accepter($demande, $bibliothecaire);
                $this->addFlash('success', sprintf(
                    'Demande acceptée : « %s » est prêté à %s jusqu\'au %s.',
                    $demande->getLivre()->getTitre(),
                    $demande->getAdherent()->getNomComplet(),
                    $emprunt->getDateRetourPrevue()->format('d/m/Y'),
                ));
            } catch (DemandeImpossibleException $e) {
                $this->addFlash('danger', 'Impossible d\'accepter : '.$e->getMessage());
            }
        }

        return $this->redirectToRoute('app_demandes', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/refuser', name: 'app_demande_refuser', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function refuser(Request $request, DemandeEmprunt $demande, #[CurrentUser] User $bibliothecaire): Response
    {
        if ($this->isCsrfTokenValid('refuser-demande'.$demande->getId(), $request->getPayload()->getString('_token'))) {
            try {
                $this->service->refuser($demande, $bibliothecaire, $request->getPayload()->getString('motif') ?: null);
                $this->addFlash('success', sprintf('Demande de %s refusée.', $demande->getAdherent()->getNomComplet()));
            } catch (DemandeImpossibleException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->redirectToRoute('app_demandes', [], Response::HTTP_SEE_OTHER);
    }
}
