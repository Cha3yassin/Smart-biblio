<?php

namespace App\Controller;

use App\Entity\DemandeEmprunt;
use App\Entity\Livre;
use App\Entity\User;
use App\Exception\DemandeImpossibleException;
use App\Service\DemandeEmpruntService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Côté adhérent : demander un livre depuis le catalogue, ou annuler sa demande. */
#[IsGranted('ROLE_USER')]
final class DemandeEmpruntController extends AbstractController
{
    public function __construct(private DemandeEmpruntService $service)
    {
    }

    #[Route('/livre/{id}/demander', name: 'app_demande_creer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function demander(Request $request, Livre $livre, #[CurrentUser] User $user): Response
    {
        if ($this->isCsrfTokenValid('demander'.$livre->getId(), $request->getPayload()->getString('_token'))) {
            try {
                $this->service->demander($user, $livre, $request->getPayload()->getString('message') ?: null);
                $this->addFlash('success', sprintf('Demande envoyée pour « %s ». Le bibliothécaire va la traiter ; suivez-la dans « Mes emprunts ».', $livre->getTitre()));
            } catch (DemandeImpossibleException $e) {
                $this->addFlash('warning', $e->getMessage());
            }
        }

        return $this->retour($request, $this->generateUrl('app_livre_crud_show', ['id' => $livre->getId()]));
    }

    #[Route('/mes-demandes/{id}/annuler', name: 'app_demande_annuler', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function annuler(Request $request, DemandeEmprunt $demande, #[CurrentUser] User $user): Response
    {
        if ($demande->getAdherent()->getId() !== $user->getId()) {
            throw $this->createNotFoundException();
        }
        if ($this->isCsrfTokenValid('annuler-demande'.$demande->getId(), $request->getPayload()->getString('_token'))) {
            try {
                $this->service->annuler($demande, $user);
                $this->addFlash('success', 'Demande annulée.');
            } catch (DemandeImpossibleException $e) {
                $this->addFlash('warning', $e->getMessage());
            }
        }

        return $this->redirectToRoute('app_mes_emprunts', ['onglet' => 'demandes'], Response::HTTP_SEE_OTHER);
    }

    /** Revenir sur la page d'où vient le clic (catalogue ou fiche du livre), si elle est de ce site. */
    private function retour(Request $request, string $parDefaut): Response
    {
        $referer = (string) $request->headers->get('referer');
        $url = str_starts_with($referer, $request->getSchemeAndHttpHost().'/') ? $referer : $parDefaut;

        return $this->redirect($url, Response::HTTP_SEE_OTHER);
    }
}
