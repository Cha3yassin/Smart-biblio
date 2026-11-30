<?php

namespace App\Controller;

use App\Dto\EmpruntFiltre;
use App\Dto\Page;
use App\Entity\Emprunt;
use App\Form\EmpruntType;
use App\Exception\EmpruntImpossibleException;
use App\Form\NouvelEmpruntType;
use App\Repository\AgentDecisionRepository;
use App\Repository\EmpruntRepository;
use App\Service\EmpruntService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/emprunt')]
#[IsGranted('ROLE_ADMIN')]
final class EmpruntController extends AbstractController
{
    /** Lignes par page dans la liste des emprunts. */
    private const PAR_PAGE = 10;

    /**
     * Liste des emprunts : un onglet par statut, une recherche, un filtre sur la décision de l'agent IA,
     * et la pagination. Chaque ligne montre la dernière décision de l'agent pour cet emprunt.
     */
    #[Route(name: 'app_emprunt_index', methods: ['GET'])]
    public function index(
        EmpruntRepository $empruntRepository,
        AgentDecisionRepository $decisions,
        ClockInterface $clock,
        #[MapQueryString] EmpruntFiltre $filtre = new EmpruntFiltre(),
    ): Response {
        $aujourdhui = $clock->now();
        $emprunts = $empruntRepository->findPourListe($filtre->onglet, $filtre->q, $aujourdhui);
        $decisionsIa = $decisions->dernieresParEmprunt($emprunts);

        if ($filtre->ia) {
            $emprunts = array_filter($emprunts, function (Emprunt $e) use ($decisionsIa, $filtre) {
                // Un livre rendu n'a plus de décision en cours : le filtre IA ne porte que sur les emprunts en cours.
                if (!$e->isEnCours()) {
                    return false;
                }
                $derniere = $decisionsIa[$e->getId()] ?? null;

                return 'aucune' === $filtre->ia ? null === $derniere : $derniere?->getAction()->value === $filtre->ia;
            });
        }

        return $this->render('emprunt/index.html.twig', [
            'filtre' => $filtre,
            'page' => Page::de($emprunts, $filtre->page, self::PAR_PAGE),
            'decisionsIa' => $decisionsIa,
            'compteurs' => $empruntRepository->compterParOnglet($aujourdhui),
        ]);
    }

    #[Route('/new', name: 'app_emprunt_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EmpruntService $empruntService): Response
    {
        $form = $this->createForm(NouvelEmpruntType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $emprunt = $empruntService->emprunter($form->get('livre')->getData(), $form->get('adherent')->getData());
                $this->addFlash('success', sprintf('Emprunt enregistré, retour prévu le %s.', $emprunt->getDateRetourPrevue()->format('d/m/Y')));

                return $this->redirectToRoute('app_emprunt_index', [], Response::HTTP_SEE_OTHER);
            } catch (EmpruntImpossibleException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->render('emprunt/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/{id}/retour', name: 'app_emprunt_retour', methods: ['POST'])]
    public function retour(Request $request, Emprunt $emprunt, EmpruntService $empruntService): Response
    {
        if ($this->isCsrfTokenValid('retour'.$emprunt->getId(), $request->getPayload()->getString('_token'))) {
            try {
                $empruntService->retourner($emprunt);
                $this->addFlash('success', sprintf('Retour de « %s » enregistré.', $emprunt->getLivre()->getTitre()));
            } catch (EmpruntImpossibleException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->redirectToRoute('app_emprunt_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}', name: 'app_emprunt_show', methods: ['GET'])]
    public function show(Emprunt $emprunt): Response
    {
        return $this->render('emprunt/show.html.twig', [
            'emprunt' => $emprunt,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_emprunt_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Emprunt $emprunt, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(EmpruntType::class, $emprunt);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_emprunt_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('emprunt/edit.html.twig', [
            'emprunt' => $emprunt,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_emprunt_delete', methods: ['POST'])]
    public function delete(Request $request, Emprunt $emprunt, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$emprunt->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($emprunt);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_emprunt_index', [], Response::HTTP_SEE_OTHER);
    }
}
