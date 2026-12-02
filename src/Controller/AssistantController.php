<?php

namespace App\Controller;

use App\AI\Agent\AssistantConversationnel;
use App\Entity\Conversation;
use App\Entity\User;
use App\Exception\LimiteAssistantException;
use App\Form\QuestionAssistantType;
use App\Repository\ConversationMessageRepository;
use App\Repository\ConversationRepository;
use App\Service\MessagerieBibliothecaire;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * L'assistant fonctionne par discussions, comme dans un chat d'IA classique :
 *  - /assistant ouvre toujours une nouvelle discussion vide (un rafraîchissement repart de zéro) ;
 *  - la première question crée la discussion, puis on continue sur /assistant/{id} ;
 *  - les discussions précédentes restent dans l'historique et se rouvrent d'un clic.
 *
 * L'assistant s'ouvre surtout depuis la mascotte flottante, présente sur chaque page (mode « ?w=1 »).
 *
 * L'adhérent peut aussi « Parler au bibliothécaire » : ses messages vont alors à un humain,
 * qui répond dans la même discussion (voir MessagerieBibliothecaire).
 */
#[IsGranted('ROLE_USER')]
final class AssistantController extends AbstractController
{
    public function __construct(
        private AssistantConversationnel $assistant,
        private MessagerieBibliothecaire $messagerie,
        private ConversationRepository $discussions,
        private ConversationMessageRepository $messages,
    ) {
    }

    #[Route('/assistant', name: 'app_assistant', methods: ['GET', 'POST'])]
    public function nouvelle(Request $request, #[CurrentUser] User $user): Response
    {
        return $this->discussion($request, $user, null);
    }

    #[Route('/assistant/{id}', name: 'app_assistant_conversation', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function ouvrir(Request $request, #[CurrentUser] User $user, Conversation $conversation): Response
    {
        $this->verifierProprietaire($conversation, $user);

        return $this->discussion($request, $user, $conversation);
    }

    /** « Parler au bibliothécaire » depuis une nouvelle discussion. */
    #[Route('/assistant/bibliothecaire', name: 'app_assistant_bibliothecaire_nouvelle', methods: ['POST'])]
    public function demanderNouvelle(Request $request, #[CurrentUser] User $user): Response
    {
        if (!$this->isCsrfTokenValid('parler-bibliothecaire', $request->getPayload()->getString('_token'))) {
            return $this->redirectToRoute('app_assistant', $this->mode($request), Response::HTTP_SEE_OTHER);
        }

        return $this->versLaDiscussion($this->messagerie->demander($user), $request);
    }

    /** « Parler au bibliothécaire » dans une discussion en cours (le bibliothécaire voit aussi ce qui précède). */
    #[Route('/assistant/{id}/bibliothecaire', name: 'app_assistant_bibliothecaire', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function demander(Request $request, #[CurrentUser] User $user, Conversation $conversation): Response
    {
        $this->verifierProprietaire($conversation, $user);
        if ($this->isCsrfTokenValid('parler-bibliothecaire', $request->getPayload()->getString('_token'))) {
            $this->messagerie->demander($user, $conversation);
        }

        return $this->versLaDiscussion($conversation, $request);
    }

    #[Route('/assistant/{id}/assistant-ia', name: 'app_assistant_retour_ia', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function revenirALAssistant(Request $request, #[CurrentUser] User $user, Conversation $conversation): Response
    {
        $this->verifierProprietaire($conversation, $user);
        if ($this->isCsrfTokenValid('retour-ia'.$conversation->getId(), $request->getPayload()->getString('_token'))) {
            $this->messagerie->revenirALAssistant($conversation);
        }

        return $this->versLaDiscussion($conversation, $request);
    }

    /** Petite requête de la page toutes les quelques secondes : y a-t-il un nouveau message ? */
    #[Route('/assistant/{id}/etat', name: 'app_assistant_etat', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function etat(#[CurrentUser] User $user, Conversation $conversation): JsonResponse
    {
        $this->verifierProprietaire($conversation, $user);

        return $this->json(['dernier' => $this->messages->dernierId($conversation), 'bibliothecaire' => $conversation->isAvecBibliothecaire()]);
    }

    #[Route('/assistant/{id}/supprimer', name: 'app_assistant_supprimer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function supprimer(Request $request, #[CurrentUser] User $user, Conversation $conversation, EntityManagerInterface $em): Response
    {
        $this->verifierProprietaire($conversation, $user);
        if ($this->isCsrfTokenValid('supprimer-discussion'.$conversation->getId(), $request->getPayload()->getString('_token'))) {
            $em->remove($conversation);   // les messages suivent (ON DELETE CASCADE)
            $em->flush();
            $this->addFlash('success', 'Discussion supprimée.');
        }

        return $this->redirectToRoute('app_assistant', $this->mode($request), Response::HTTP_SEE_OTHER);
    }

    private function discussion(Request $request, User $user, ?Conversation $conversation): Response
    {
        $form = $this->createForm(QuestionAssistantType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $texte = $form->get('question')->getData();
            if ($conversation?->isAvecBibliothecaire()) {
                // Mode bibliothécaire : le message va à un humain, l'IA ne répond pas.
                $this->messagerie->ecrireAuBibliothecaire($conversation, $texte);
            } else {
                set_time_limit(180);
                try {
                    $conversation = $this->assistant->repondre($user, $texte, $conversation)->getConversation();
                } catch (LimiteAssistantException $e) {
                    $this->addFlash('warning', $e->getMessage());
                }
            }

            return $conversation
                ? $this->versLaDiscussion($conversation, $request)
                : $this->redirect($this->generateUrl('app_assistant', $this->mode($request)).'#fin', Response::HTTP_SEE_OTHER);
        }

        if ($conversation) {
            $this->messagerie->marquerLue($conversation);
        }

        return $this->render('assistant/index.html.twig', [
            'conversation' => $conversation,
            'messages' => $conversation ? $this->messages->findDeLaConversation($conversation) : [],
            'discussions' => $this->discussions->findPourAdherent($user),
            'form' => $form,
            'widget' => [] !== $this->mode($request),
        ]);
    }

    private function versLaDiscussion(Conversation $conversation, Request $request): Response
    {
        $url = $this->generateUrl('app_assistant_conversation', ['id' => $conversation->getId()] + $this->mode($request));

        return $this->redirect($url.'#fin', Response::HTTP_SEE_OTHER);
    }

    /**
     * « ?w=1 » : l'assistant est affiché dans la fenêtre de la mascotte (sans menu ni en-tête).
     * Le paramètre suit toutes les redirections pour rester dans ce mode.
     */
    private function mode(Request $request): array
    {
        return $request->query->getBoolean('w') ? ['w' => 1] : [];
    }

    /** Une discussion d'un autre adhérent n'existe pas pour vous (404, pas 403 : on ne révèle rien). */
    private function verifierProprietaire(Conversation $conversation, User $user): void
    {
        if (!$conversation->appartientA($user)) {
            throw $this->createNotFoundException();
        }
    }
}
