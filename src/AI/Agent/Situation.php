<?php

namespace App\AI\Agent;

use App\Entity\Emprunt;
use App\Enum\ActionAgent;
use App\Enum\NiveauRelance;

/**
 * Ce que l'agent sait d'un emprunt avant de décider. Tout est calculé en PHP :
 * le LLM reçoit ces faits, il ne les calcule jamais.
 */
final readonly class Situation
{
    /**
     * @param list<ActionAgent> $actionsPermises actions que les règles autorisent (liste blanche)
     * @param list<string>      $contraintes     pourquoi certaines actions sont interdites
     */
    public function __construct(
        public Emprunt $emprunt,
        public NiveauRelance $niveau,
        public int $joursDeRetard,
        public ?int $joursRestants,
        public array $actionsPermises,
        public ?string $canal,
        public array $contraintes = [],
    ) {
    }

    public function permet(ActionAgent $action): bool
    {
        return \in_array($action, $this->actionsPermises, true);
    }

    /** Action retenue si le LLM ne répond pas ou propose une action interdite. */
    public function actionParDefaut(): ActionAgent
    {
        return $this->actionsPermises[0];
    }

    /** Faits transmis au LLM (sans email ni téléphone : il n'en a pas besoin). */
    public function faits(): array
    {
        $e = $this->emprunt;

        return [
            'adherent_prenom' => $e->getAdherent()->getPrenom(),
            'livre_titre' => $e->getLivre()->getTitre(),
            'date_emprunt' => $e->getDateEmprunt()->format('d/m/Y'),
            'date_retour_prevue' => $e->getDateRetourPrevue()->format('d/m/Y'),
            'jours_de_retard' => $this->joursDeRetard,
            'jours_avant_echeance' => $this->joursRestants,
            'niveau' => $this->niveau->value.' ('.$this->niveau->libelle().')',
            'actions_autorisees' => array_map(fn (ActionAgent $a) => $a->value, $this->actionsPermises),
            'contraintes' => $this->contraintes,
            'canal_de_contact' => $this->canal ?? 'aucun (adhérent non contactable)',
        ];
    }
}
