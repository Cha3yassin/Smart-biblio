<?php

namespace App\AI\Tools;

use App\AI\Agent\AgentContext;

/**
 * Informations utiles sur l'adhérent, sans données personnelles inutiles :
 * le LLM ne reçoit ni email, ni téléphone, ni adresse.
 */
final class ProfilAdherentTool implements AgentToolInterface
{
    public function nom(): string
    {
        return 'profil_adherent';
    }

    public function description(): string
    {
        return 'Prénom de l\'adhérent, consentement aux relances et canal de contact disponible.';
    }

    public function parametres(): array
    {
        return [];
    }

    public function taches(): array
    {
        return [AgentContext::RELANCE, AgentContext::ASSISTANT];
    }

    public function executer(AgentContext $contexte, array $arguments): array
    {
        $a = $contexte->adherent;

        return [
            'prenom' => $a->getPrenom(),
            'accepte_les_relances' => $a->hasConsentementRelances(),
            'canal_prefere' => $a->getCanalPrefere()?->libelle(),
            'canal_utilisable' => $contexte->situation?->canal,
        ];
    }
}
