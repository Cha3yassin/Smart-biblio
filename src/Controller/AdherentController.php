<?php

namespace App\Controller;

use App\Entity\User;
use App\Exception\AdherentException;
use App\Form\AdherentType;
use App\Repository\AgentMemoryRepository;
use App\Repository\EmpruntRepository;
use App\Repository\UserRepository;
use App\Service\AdherentService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/adherent')]
#[IsGranted('ROLE_ADMIN')]
final class AdherentController extends AbstractController
{
    #[Route(name: 'app_adherent_index', methods: ['GET'])]
    public function index(UserRepository $users, ClockInterface $clock, #[MapQueryParameter] ?string $q = null): Response
    {
        return $this->render('adherent/index.html.twig', [
            'lignes' => $users->findAdherentsAvecStats($clock->now(), $q),
            'q' => $q,
        ]);
    }

    #[Route('/new', name: 'app_adherent_new', methods: ['GET', 'POST'])]
    public function new(Request $request, AdherentService $adherents): Response
    {
        $adherent = new User();
        $form = $this->createForm(AdherentType::class, $adherent, ['avec_mot_de_passe' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $adherents->creer($adherent, $form->get('plainPassword')->getData());
            $this->addFlash('success', sprintf('Compte de %s créé.', $adherent->getNomComplet()));

            return $this->redirectToRoute('app_adherent_show', ['id' => $adherent->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('adherent/new.html.twig', ['form' => $form]);
    }

    #[Route('/{id}', name: 'app_adherent_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(User $adherent, EmpruntRepository $emprunts, AgentMemoryRepository $memoire): Response
    {
        $historique = $emprunts->findHistoriqueAdherent($adherent);

        return $this->render('adherent/show.html.twig', [
            'adherent' => $adherent,
            'historique' => $historique,
            'souvenirs' => $memoire->findRecents($adherent, 10),
            'enCours' => \count(array_filter($historique, fn ($e) => $e->isEnCours())),
            'enRetard' => \count(array_filter($historique, fn ($e) => $e->isEnRetard())),
            'joursDeRetardCumules' => array_sum(array_map(fn ($e) => $e->getJoursDeRetard(), $historique)),
        ]);
    }

    #[Route('/{id}/edit', name: 'app_adherent_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, User $adherent, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(AdherentType::class, $adherent);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            $this->addFlash('success', 'Fiche mise à jour.');

            return $this->redirectToRoute('app_adherent_show', ['id' => $adherent->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('adherent/edit.html.twig', ['adherent' => $adherent, 'form' => $form]);
    }

    #[Route('/{id}', name: 'app_adherent_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, User $adherent, AdherentService $adherents): Response
    {
        if (!$this->isCsrfTokenValid('delete'.$adherent->getId(), $request->getPayload()->getString('_token'))) {
            return $this->redirectToRoute('app_adherent_show', ['id' => $adherent->getId()], Response::HTTP_SEE_OTHER);
        }

        try {
            $adherents->supprimer($adherent);
            $this->addFlash('success', 'Compte supprimé.');
        } catch (AdherentException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('app_adherent_show', ['id' => $adherent->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('app_adherent_index', [], Response::HTTP_SEE_OTHER);
    }
}
