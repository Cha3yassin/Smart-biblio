<?php

namespace App\Service;

use App\Entity\AgentDecision;
use App\Enum\NiveauRelance;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Envoie par e-mail le rappel rédigé par l'agent (après validation par les règles).
 *
 * L'envoi est immédiat (pas de file d'attente) : l'agent tourne déjà en arrière-plan, et il doit savoir
 * tout de suite si l'e-mail est parti, pour l'enregistrer dans sa décision.
 * Serveur d'e-mail : MAILER_DSN (dans .env.local). Expéditeur : MAILER_FROM.
 */
class EmailRelance
{
    /** Valeur par défaut de Symfony : aucun serveur configuré, rien ne part. */
    private const AUCUN_SERVEUR = 'null://null';

    public function __construct(
        private MailerInterface $mailer,
        #[Autowire(env: 'MAILER_DSN')]
        private string $dsn,
        #[Autowire(env: 'MAILER_FROM')]
        private string $expediteur,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /** Un vrai serveur d'e-mail est-il configuré ? Sinon, inutile de prétendre avoir envoyé. */
    public function estConfigure(): bool
    {
        return '' !== trim($this->dsn) && self::AUCUN_SERVEUR !== trim($this->dsn);
    }

    /**
     * @throws EnvoiImpossibleException si le serveur refuse l'e-mail ou est injoignable
     */
    public function envoyer(AgentDecision $decision, ?string $testA = null): void
    {
        $emprunt = $decision->getEmprunt();
        $adherent = $emprunt->getAdherent();

        // $testA : e-mail de test, envoyé à cette adresse au lieu de l'adhérent (commande app:email:test).
        $email = (new TemplatedEmail())
            ->from(Address::create($this->expediteur))
            ->to($testA ? new Address($testA) : new Address($adherent->getEmail(), $adherent->getNomComplet()))
            ->subject(($testA ? '[TEST] ' : '').$this->sujet($decision))
            ->htmlTemplate('emails/relance.html.twig')
            ->textTemplate('emails/relance.txt.twig')
            ->context([
                'decision' => $decision,
                'emprunt' => $emprunt,
                'adherent' => $adherent,
            ]);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            $this->logger?->error('Relance : e-mail non envoyé', ['exception' => $e, 'emprunt' => $emprunt->getId()]);

            throw new EnvoiImpossibleException('Le serveur d\'e-mail a refusé l\'envoi : '.$e->getMessage(), previous: $e);
        }
    }

    private function sujet(AgentDecision $decision): string
    {
        $titre = $decision->getEmprunt()->getLivre()->getTitre();

        return NiveauRelance::Rappel === $decision->getNiveau()
            ? sprintf('Rappel : « %s » est à rendre le %s', $titre, $decision->getEmprunt()->getDateRetourPrevue()->format('d/m/Y'))
            : sprintf('Retour en retard : « %s »', $titre);
    }
}
