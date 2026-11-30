<?php

namespace App\Controller;

use App\Dto\Page;
use App\Entity\Notification;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Les notifications du bibliothécaire : la cloche de la barre du haut et la page qui les liste toutes. */
#[IsGranted('ROLE_ADMIN')]
#[Route('/notifications')]
final class NotificationController extends AbstractController
{
    public function __construct(
        private NotificationRepository $notifications,
        private EntityManagerInterface $em,
        private ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'app_notifications', methods: ['GET'])]
    public function index(#[MapQueryParameter] int $page = 1): Response
    {
        return $this->render('notification/index.html.twig', [
            'page' => Page::de($this->notifications->findRecentes(), $page, 10),
            'nonLues' => $this->notifications->compterNonLues(),
        ]);
    }

    /** Ouvrir une notification : elle est marquée comme lue, puis on va sur l'emprunt concerné. */
    #[Route('/{id}', name: 'app_notification_ouvrir', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function ouvrir(Notification $notification): Response
    {
        $notification->marquerLue($this->clock->now());
        $this->em->flush();

        return match (true) {
            null !== $notification->getDemande() => $this->redirectToRoute('app_demandes'),
            null !== $notification->getEmprunt() => $this->redirectToRoute('app_emprunt_show', ['id' => $notification->getEmprunt()->getId()]),
            default => $this->redirectToRoute('app_notifications'),
        };
    }

    #[Route('/tout-lire', name: 'app_notifications_tout_lire', methods: ['POST'])]
    public function toutLire(Request $request): Response
    {
        if ($this->isCsrfTokenValid('notifications-tout-lire', $request->getPayload()->getString('_token'))) {
            $this->notifications->marquerToutesLues($this->clock->now());
        }

        return $this->redirect($request->headers->get('referer') ?: $this->generateUrl('app_notifications'), Response::HTTP_SEE_OTHER);
    }
}
