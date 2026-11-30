<?php

namespace App\Controller;

use App\Entity\Conversation;
use App\Entity\User;
use App\Form\ReponseBibliothecaireType;
use App\Repository\ConversationMessageRepository;
use App\Repository\ConversationRepository;
use App\Service\MessagerieBibliothecaire;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Côté bibliothécaire : les adhérents qui ont demandé à lui parler, et la réponse dans leur fil. */
#[IsGranted('ROLE_ADMIN')]
#[Route('/messages')]
final class MessagesController extends AbstractController
{
    public function __construct(
        private ConversationRepository $discussions,
        private ConversationMessageRepository $messages,
        private MessagerieBibliothecaire $messagerie,
    ) {
    }

    #[Route('', name: 'app_messages_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('messages/index.html.twig', [
            'discussions' => $this->discussions->findPourBibliothecaire(),
            'enAttente' => $this->discussions->compterEnAttente(),
        ]);
    }

    #[Route('/{id}', name: 'app_messages_show', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(Request $request, Conversation $conversation, #[CurrentUser] User $bibliothecaire): Response
    {
        $form = $this->createForm(ReponseBibliothecaireType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$conversation->isAvecBibliothecaire()) {
                // L'adhérent est revenu à l'IA : on rouvre l'échange humain pour que la réponse lui parvienne.
                $this->messagerie->demander($conversation->getAdherent(), $conversation);
            }
            $this->messagerie->repondre($conversation, $bibliothecaire, $form->get('message')->getData());

            return $this->redirect($this->generateUrl('app_messages_show', ['id' => $conversation->getId()]).'#fin', Response::HTTP_SEE_OTHER);
        }

        return $this->render('messages/show.html.twig', [
            'conversation' => $conversation,
            'messages' => $this->messages->findDeLaConversation($conversation),
            'form' => $form,
        ]);
    }

    #[Route('/{id}/cloturer', name: 'app_messages_cloturer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cloturer(Request $request, Conversation $conversation): Response
    {
        if ($this->isCsrfTokenValid('cloturer'.$conversation->getId(), $request->getPayload()->getString('_token'))) {
            $this->messagerie->revenirALAssistant($conversation, parLeBibliothecaire: true);
            $this->addFlash('success', 'Échange clôturé : l\'assistant IA répond de nouveau à cet adhérent.');
        }

        return $this->redirectToRoute('app_messages_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/etat', name: 'app_messages_etat', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function etat(Conversation $conversation): JsonResponse
    {
        return $this->json(['dernier' => $this->messages->dernierId($conversation)]);
    }
}
