<?php

namespace App\AI\Safety;

use App\AI\Agent\Situation;
use App\Entity\Emprunt;
use App\Enum\ActionAgent;
use App\Enum\CanalNotification;
use App\Enum\NiveauRelance;
use App\Repository\AgentDecisionRepository;
use App\Repository\AgentSuiviRepository;

/**
 * Règles métier déterministes : quels emprunts traiter, et quelles actions sont permises.
 * Le LLM ne peut jamais sortir de ce cadre.
 */
class ReglesRelance
{
    /** Délai minimum entre deux relances au même adhérent. */
    public const DELAI_ENTRE_RELANCES_HEURES = 24;

    public function __construct(
        private AgentDecisionRepository $decisions,
        private AgentSuiviRepository $suivis,
    ) {
    }

    /**
     * @return Situation|string la situation à soumettre au LLM, ou la raison pour laquelle on ignore cet emprunt
     */
    public function evaluer(Emprunt $emprunt, \DateTimeImmutable $maintenant): Situation|string
    {
        if (!$emprunt->isEnCours()) {
            return 'livre déjà rendu';
        }

        $retard = $emprunt->getJoursDeRetard($maintenant);
        $restants = $emprunt->getJoursRestants($maintenant);
        $niveau = NiveauRelance::pour($retard, $restants);
        if (null === $niveau) {
            return 'échéance encore lointaine';
        }

        // Suivi planifié : l'agent a décidé de revoir ce cas plus tard, on respecte cette date.
        $suivi = $this->suivis->enAttentePour($emprunt);
        if (null !== $suivi && $suivi->getPrevuLe() > $maintenant->setTime(0, 0)) {
            return sprintf('suivi prévu le %s (%s)', $suivi->getPrevuLe()->format('d/m/Y'), $suivi->getRaison());
        }

        // Anti-doublon : une seule action par emprunt et par niveau.
        if ($this->decisions->dejaTraite($emprunt, $niveau)) {
            return sprintf('déjà traité au niveau « %s »', $niveau->libelle());
        }

        $actions = match ($niveau) {
            NiveauRelance::Rappel, NiveauRelance::Retard1 => [ActionAgent::Relancer, ActionAgent::Attendre],
            NiveauRelance::Retard2 => [ActionAgent::Relancer, ActionAgent::Escalader, ActionAgent::Attendre],
            NiveauRelance::Escalade => [ActionAgent::Escalader, ActionAgent::Relancer],
        };
        $contraintes = [];

        $adherent = $emprunt->getAdherent();
        $canal = $this->canal($emprunt);
        if (!$adherent->hasConsentementRelances()) {
            $contraintes[] = 'l\'adhérent n\'a pas accepté les relances automatiques : interdiction de le contacter';
            $canal = null;
        }

        $derniere = $this->decisions->derniereRelance($adherent);
        if (null !== $canal && null !== $derniere && $derniere > $maintenant->modify(sprintf('-%d hours', self::DELAI_ENTRE_RELANCES_HEURES))) {
            $contraintes[] = sprintf('l\'adhérent a déjà été relancé il y a moins de %d h', self::DELAI_ENTRE_RELANCES_HEURES);
            $canal = null;
        }

        if (null === $canal) {
            $actions = array_values(array_filter($actions, fn (ActionAgent $a) => ActionAgent::Relancer !== $a));
            if (!\in_array(ActionAgent::Escalader, $actions, true) && NiveauRelance::Rappel !== $niveau) {
                // Personne ne peut prévenir l'adhérent : on laisse au moins la possibilité de signaler le cas.
                $actions[] = ActionAgent::Escalader;
            }
            if (!\in_array(ActionAgent::Attendre, $actions, true)) {
                $actions[] = ActionAgent::Attendre;
            }
        }

        return new Situation($emprunt, $niveau, $retard, $restants, $actions, $canal?->value, $contraintes);
    }

    /** Pour l'instant, les rappels partent uniquement par e-mail (WhatsApp n'est pas branché). */
    private function canal(Emprunt $emprunt): ?CanalNotification
    {
        return '' !== (string) $emprunt->getAdherent()->getEmail() ? CanalNotification::Email : null;
    }
}
