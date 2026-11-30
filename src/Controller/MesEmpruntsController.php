<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\DemandeEmpruntRepository;
use App\Repository\EmpruntRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** « Mes emprunts » : les emprunts de l'adhérent, et ses demandes d'emprunt en ligne (deux onglets). */
#[IsGranted('ROLE_USER')]
final class MesEmpruntsController extends AbstractController
{
    #[Route('/mes-emprunts', name: 'app_mes_emprunts', methods: ['GET'])]
    public function index(
        #[CurrentUser] User $user,
        EmpruntRepository $emprunts,
        DemandeEmpruntRepository $demandes,
        #[MapQueryParameter] string $onglet = 'emprunts',
    ): Response {
        $onglet = 'demandes' === $onglet ? 'demandes' : 'emprunts';
        $nouvellesReponses = $demandes->compterReponsesNonVues($user);
        // Les demandes sont lues AVANT d'être marquées vues : les nouvelles réponses restent surlignées sur cette page.
        $mesDemandes = $demandes->findPourAdherent($user);
        $nouvelles = array_map(fn ($d) => $d->getId(), array_filter($mesDemandes, fn ($d) => !$d->isReponseVue()));
        if ('demandes' === $onglet && $nouvellesReponses) {
            $demandes->marquerReponsesVues($user);
        }

        return $this->render('emprunt/mes_emprunts.html.twig', [
            'onglet' => $onglet,
            'emprunts' => $emprunts->findHistoriqueAdherent($user),
            'demandes' => $mesDemandes,
            'nouvelles' => $nouvelles,
            'nouvellesReponses' => 'demandes' === $onglet ? 0 : $nouvellesReponses,
            'enAttente' => \count(array_filter($mesDemandes, fn ($d) => $d->isEnAttente())),
        ]);
    }
}
