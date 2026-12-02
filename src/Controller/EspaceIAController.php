<?php

namespace App\Controller;

use App\AI\Catalogue\AnalyseCatalogue;
use App\AI\Catalogue\ControleFiches;
use App\AI\Catalogue\FichesLivres;
use App\AI\Catalogue\RecommandationLivres;
use App\Entity\User;
use App\Service\DemandeEmpruntService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * L'espace IA : tous les outils IA « à la demande » sur une seule page, en onglets.
 *  - Trouver un livre (tout le monde) : le lecteur décrit ce qu'il veut lire, l'IA choisit dans le vrai catalogue ;
 *  - Analyse du catalogue, Conseils d'achat, Contrôle des fiches (bibliothécaire).
 * Les questions libres se posent à l'assistant (la mascotte en bas à droite de chaque page).
 * Les chiffres et les problèmes viennent de la base (PHP) ; l'IA les commente et propose. Rien n'est modifié.
 */
#[IsGranted('ROLE_USER')]
final class EspaceIAController extends AbstractController
{
    public const ONGLETS_PERSONNEL = ['analyse', 'achats', 'controle'];

    #[Route('/ia', name: 'app_ia', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        #[CurrentUser] User $user,
        RecommandationLivres $recommandation,
        FichesLivres $fiches,
        DemandeEmpruntService $demandes,
        AnalyseCatalogue $analyse,
        ControleFiches $controle,
        #[MapQueryParameter] string $onglet = 'livre',
    ): Response {
        if (!\in_array($onglet, ['livre', ...self::ONGLETS_PERSONNEL], true)) {
            $onglet = 'livre';
        }
        if ('livre' !== $onglet) {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
        }

        $lancer = $request->isMethod('POST') && $this->isCsrfTokenValid('espace-ia', $request->getPayload()->getString('_token'));
        if ($lancer) {
            set_time_limit(120);
        }

        $vue = ['onglet' => $onglet, 'lance' => $lancer, 'resultat' => null, 'demande' => '', 'etatsDemande' => []];

        switch ($onglet) {
            case 'livre':
                if ($lancer) {
                    $vue['demande'] = trim(mb_substr($request->getPayload()->getString('demande'), 0, 500));
                    if (mb_strlen($vue['demande']) < 3) {
                        $this->addFlash('warning', 'Décrivez en quelques mots ce que vous cherchez.');
                    } else {
                        $vue['resultat'] = $recommandation->recommander($vue['demande']);
                        $vue['etatsDemande'] = $this->etatsDemande($vue['resultat']['items'], $user, $fiches, $demandes);
                    }
                }
                break;
            // Les chiffres s'affichent tout de suite ; l'IA ne travaille que sur demande (bouton).
            case 'analyse':
                $vue['resultat'] = $lancer ? $analyse->analyser() : ['stats' => $analyse->statistiques()];
                break;
            case 'achats':
                $vue['resultat'] = $lancer ? $analyse->conseillerAchats() : ['stats' => $analyse->statistiquesAchats()];
                break;
            case 'controle':
                $vue['resultat'] = $lancer ? $controle->controler() : null;
                break;
        }

        return $this->render('espace_ia/index.html.twig', $vue);
    }

    /** Adhérent : le bouton « Demander » sous chaque livre proposé, avec les règles habituelles. */
    private function etatsDemande(array $items, User $user, FichesLivres $fiches, DemandeEmpruntService $demandes): array
    {
        if ($this->isGranted('ROLE_ADMIN') || !$items) {
            return [];
        }
        $livres = array_column($items, 'livre');
        $disponibles = [];
        foreach ($livres as $l) {
            $disponibles[$l->getId()] = $fiches->exemplairesDisponibles($l);
        }

        return $demandes->etatsPourCatalogue($user, $livres, $disponibles);
    }
}
