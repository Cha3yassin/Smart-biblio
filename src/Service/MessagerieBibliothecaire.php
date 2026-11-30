<?php

namespace App\Service;

use App\Entity\Conversation;
use App\Entity\ConversationMessage;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * « Parler au bibliothécaire » : depuis le chat de l'assistant, l'adhérent passe la discussion à un humain.
 * Le bibliothécaire est notifié (pastille dans le menu), répond dans le même fil, et l'adhérent voit la réponse.
 * Pendant ce mode, l'IA ne répond pas : les messages de l'adhérent vont au bibliothécaire.
 */
class MessagerieBibliothecaire
{
    public const TITRE_NOUVELLE_DEMANDE = 'Demande au bibliothécaire';

    public function __construct(
        private EntityManagerInterface $em,
        private ClockInterface $clock,
    ) {
    }

    /** L'adhérent demande à parler au bibliothécaire, dans une discussion existante ou une nouvelle. */
    public function demander(User $adherent, ?Conversation $conversation = null): Conversation
    {
        $maintenant = $this->clock->now();
        if (null === $conversation) {
            $conversation = new Conversation($adherent, self::TITRE_NOUVELLE_DEMANDE, $maintenant);
            $this->em->persist($conversation);
        }
        if ($conversation->isAvecBibliothecaire()) {
            return $conversation;
        }

        $conversation->passerAuBibliothecaire();
        $this->noteDeService($conversation, 'Votre demande a été transmise au bibliothécaire. Il vous répondra ici, dans cette discussion.', $maintenant);
        $this->em->flush();

        return $conversation;
    }

    /** Message de l'adhérent pendant le mode bibliothécaire : il attend une réponse humaine. */
    public function ecrireAuBibliothecaire(Conversation $conversation, string $texte): ConversationMessage
    {
        $maintenant = $this->clock->now();
        $message = new ConversationMessage($conversation, ConversationMessage::ADHERENT, trim($texte), $maintenant);
        $this->em->persist($message);
        $conversation->marquerEnAttente();
        $conversation->toucher($maintenant);
        $this->em->flush();

        return $message;
    }

    /** Réponse du bibliothécaire, dans le fil de l'adhérent. */
    public function repondre(Conversation $conversation, User $bibliothecaire, string $texte): ConversationMessage
    {
        $maintenant = $this->clock->now();
        $message = (new ConversationMessage($conversation, ConversationMessage::BIBLIOTHECAIRE, trim($texte), $maintenant))
            ->setEcritPar($bibliothecaire);
        $this->em->persist($message);
        $conversation->marquerRepondue();
        $conversation->toucher($maintenant);
        $this->em->flush();

        return $message;
    }

    /** Fin de l'échange humain (par l'adhérent ou le bibliothécaire) : l'assistant IA reprend la main. */
    public function revenirALAssistant(Conversation $conversation, bool $parLeBibliothecaire = false): void
    {
        if (!$conversation->isAvecBibliothecaire()) {
            return;
        }
        $conversation->revenirALAssistant();
        $this->noteDeService($conversation, $parLeBibliothecaire
            ? 'Le bibliothécaire a clôturé l\'échange. L\'assistant IA répond de nouveau à vos questions.'
            : 'Vous êtes revenu à l\'assistant IA.', $this->clock->now());
        $this->em->flush();
    }

    /** L'adhérent a ouvert la discussion : la réponse du bibliothécaire n'est plus « nouvelle ». */
    public function marquerLue(Conversation $conversation): void
    {
        if ($conversation->isReponseNonLue()) {
            $conversation->marquerLueParAdherent();
            $this->em->flush();
        }
    }

    private function noteDeService(Conversation $conversation, string $texte, \DateTimeImmutable $maintenant): void
    {
        $this->em->persist(new ConversationMessage($conversation, ConversationMessage::SYSTEME, $texte, $maintenant));
        $conversation->toucher($maintenant);
    }
}
