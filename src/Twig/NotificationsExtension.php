<?php

namespace App\Twig;

use App\Entity\Notification;
use App\Entity\User;
use App\Repository\ConversationRepository;
use App\Repository\DemandeEmpruntRepository;
use App\Repository\NotificationRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

/**
 * Pastilles et notifications affichées dans le gabarit commun :
 * messages qui attendent le bibliothécaire, réponses non lues de l'adhérent, cloche du bibliothécaire.
 */
final class NotificationsExtension
{
    public function __construct(
        private ConversationRepository $discussions,
        private NotificationRepository $notifications,
        private DemandeEmpruntRepository $demandes,
        private Security $security,
    ) {
    }

    #[AsTwigFunction('messages_en_attente')]
    public function messagesEnAttente(): int
    {
        return $this->security->isGranted('ROLE_ADMIN') ? $this->discussions->compterEnAttente() : 0;
    }

    #[AsTwigFunction('reponses_non_lues')]
    public function reponsesNonLues(): int
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->discussions->compterReponsesNonLues($user) : 0;
    }

    /** Demandes d'emprunt à traiter (pastille « Demandes » du bibliothécaire). */
    #[AsTwigFunction('demandes_en_attente')]
    public function demandesEnAttente(): int
    {
        return $this->security->isGranted('ROLE_ADMIN') ? $this->demandes->compterEnAttente() : 0;
    }

    /** Réponses à ses demandes que l'adhérent n'a pas encore vues (pastille « Mes emprunts »). */
    #[AsTwigFunction('demandes_reponses_non_vues')]
    public function demandesReponsesNonVues(): int
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->demandes->compterReponsesNonVues($user) : 0;
    }

    /** Nombre de notifications non lues (pastille de la cloche), pour le bibliothécaire seulement. */
    #[AsTwigFunction('notifications_non_lues')]
    public function notificationsNonLues(): int
    {
        return $this->security->isGranted('ROLE_ADMIN') ? $this->notifications->compterNonLues() : 0;
    }

    /**
     * Les dernières notifications, pour le menu de la cloche.
     *
     * @return Notification[]
     */
    #[AsTwigFunction('notifications_recentes')]
    public function notificationsRecentes(int $limite = 5): array
    {
        return $this->security->isGranted('ROLE_ADMIN') ? $this->notifications->findRecentes($limite) : [];
    }
}
