<?php

namespace App\AI\Tools;

use App\AI\Agent\AgentContext;
use App\Entity\AgentDecision;
use App\Enum\ActionAgent;
use App\Repository\AgentDecisionRepository;

/**
 * Mémoire des décisions de l'agent pour cet adhérent.
 * Les comptes sont séparés pour que le modèle ne confonde pas une ATTENTE (rien envoyé)
 * avec une RELANCE (message rédigé pour l'adhérent).
 */
final class RelancesPrecedentesTool implements AgentToolInterface
{
    public function __construct(private AgentDecisionRepository $decisions)
    {
    }

    public function nom(): string
    {
        return 'relances_precedentes';
    }

    public function description(): string
    {
        return 'Décisions déjà prises par l\'agent pour cet adhérent : nombre de messages réellement adressés à l\'adhérent, nombre d\'attentes (aucun message), nombre de signalements au bibliothécaire, et le détail des dernières décisions.';
    }

    public function parametres(): array
    {
        return [];
    }

    public function taches(): array
    {
        return [AgentContext::RELANCE];
    }

    public function executer(AgentContext $contexte, array $arguments): array
    {
        $decisions = $this->decisions->findPourAdherent($contexte->adherent, 10);
        $compter = fn (ActionAgent $a) => \count(array_filter($decisions, fn (AgentDecision $d) => $a === $d->getAction()));

        return [
            'messages_adresses_a_l_adherent' => $compter(ActionAgent::Relancer),
            'attentes_sans_message' => $compter(ActionAgent::Attendre),
            'signalements_au_bibliothecaire' => $compter(ActionAgent::Escalader),
            'note' => 'Une attente n\'est PAS une relance : aucun message n\'a été adressé à l\'adhérent dans ce cas.',
            'dernieres_decisions' => array_map(fn (AgentDecision $d) => [
                'date' => $d->getCreeLe()->format('d/m/Y'),
                'livre' => $d->getEmprunt()->getLivre()->getTitre(),
                'decision' => match ($d->getAction()) {
                    ActionAgent::Relancer => 'message adressé à l\'adhérent',
                    ActionAgent::Attendre => 'attente, aucun message envoyé',
                    ActionAgent::Escalader => 'cas signalé au bibliothécaire, aucun message à l\'adhérent',
                },
                'message' => ActionAgent::Relancer === $d->getAction() ? $d->getMessage() : null,
            ], \array_slice($decisions, 0, 5)),
        ];
    }
}
