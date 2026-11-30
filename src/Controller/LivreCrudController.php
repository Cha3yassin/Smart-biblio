<?php

namespace App\Controller;

use App\Dto\LivreRecherche;
use App\Entity\Livre;
use App\Entity\User;
use App\Form\LivreType;
use App\Repository\CategorieRepository;
use App\Repository\DemandeEmpruntRepository;
use App\Repository\LivreRepository;
use App\Service\DemandeEmpruntService;
use App\Service\EmpruntService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/livre')]
final class LivreCrudController extends AbstractController
{
    #[Route(name: 'app_livre_crud_index', methods: ['GET'])]
    public function index(
        LivreRepository $livreRepository,
        CategorieRepository $categorieRepository,
        EmpruntService $empruntService,
        DemandeEmpruntService $demandes,
        #[MapQueryString] LivreRecherche $recherche = new LivreRecherche(),
    ): Response {
        $livres = $livreRepository->rechercher($recherche);

        $disponibles = [];
        foreach ($livres as $livre) {
            $disponibles[$livre->getId()] = $empruntService->exemplairesDisponibles($livre);
        }

        // Adhérent connecté : l'état du bouton « Demander » sous chaque livre.
        $user = $this->getUser();
        $etatsDemande = $user instanceof User && !$this->isGranted('ROLE_ADMIN')
            ? $demandes->etatsPourCatalogue($user, $livres, $disponibles)
            : [];

        return $this->render('livre_crud/index.html.twig', [
            'livres' => $livres,
            'disponibles' => $disponibles,
            'etatsDemande' => $etatsDemande,
            'recherche' => $recherche,
            'categories' => $categorieRepository->findBy([], ['designation' => 'ASC']),
        ]);
    }

    #[Route('/new', name: 'app_livre_crud_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $livre = new Livre();
        $form = $this->createForm(LivreType::class, $livre);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($livre);
            $entityManager->flush();

            return $this->redirectToRoute('app_livre_crud_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('livre_crud/new.html.twig', [
            'livre' => $livre,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_livre_crud_show', methods: ['GET'])]
    public function show(Livre $livre, DemandeEmpruntService $demandes, DemandeEmpruntRepository $demandeRepository): Response
    {
        // Adhérent connecté : peut-il demander ce livre, et a-t-il déjà une demande en attente ?
        $user = $this->getUser();
        $adherent = $user instanceof User && !$this->isGranted('ROLE_ADMIN') ? $user : null;

        return $this->render('livre_crud/show.html.twig', [
            'livre' => $livre,
            'adherent' => $adherent,
            'demandeEnAttente' => $adherent ? $demandeRepository->findEnAttente($adherent, $livre) : null,
            'raisonImpossible' => $adherent ? $demandes->pourquoiImpossible($adherent, $livre) : null,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_livre_crud_edit', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function edit(Request $request, Livre $livre, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(LivreType::class, $livre);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_livre_crud_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('livre_crud/edit.html.twig', [
            'livre' => $livre,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_livre_crud_delete', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, Livre $livre, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$livre->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($livre);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_livre_crud_index', [], Response::HTTP_SEE_OTHER);
    }
}
