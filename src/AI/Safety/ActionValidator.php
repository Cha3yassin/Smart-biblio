<?php

namespace App\AI\Safety;

use App\AI\Agent\Situation;
use App\Enum\ActionAgent;
use App\Enum\NiveauRelance;

/**
 * Garde-fou entre le LLM et l'application : toute proposition passe ici.
 * Une action interdite est remplacée, un message douteux est remplacé par un modèle PHP.
 */
class ActionValidator
{
    private const MESSAGE_MIN = 20;
    private const MESSAGE_MAX = 700;

    /** Le LLM n'a pas à inventer d'amendes, de liens ou de champs à compléter. */
    private const MOTS_INTERDITS = '/\b(amende|pénalité|penalite|frais|euros?|€|dinars?|dt|tnd|https?:|www\.)/iu';

    /**
     * @param array<mixed>|null $proposition réponse JSON du LLM, ou null s'il n'a pas répondu
     */
    public function valider(Situation $situation, ?array $proposition): DecisionValidee
    {
        if (null === $proposition) {
            $action = $situation->actionParDefaut();

            return new DecisionValidee(null, $action, 'Modèle indisponible : décision prise par les règles PHP (première action autorisée pour ce niveau).', $this->messageModele($situation, $action), 'repli');
        }

        $corrections = [];
        $proposee = ActionAgent::tryFrom((string) ($proposition['action'] ?? ''));
        $action = $proposee;
        if (null === $proposee) {
            $corrections[] = sprintf('action « %s » inconnue, remplacée par « %s »', (string) ($proposition['action'] ?? ''), $situation->actionParDefaut()->value);
            $action = $situation->actionParDefaut();
        } elseif (!$situation->permet($proposee)) {
            $corrections[] = sprintf('action « %s » refusée (non autorisée : %s), remplacée par « %s »', $proposee->value, implode(' ; ', $situation->contraintes) ?: 'hors des règles de ce niveau', $situation->actionParDefaut()->value);
            $action = $situation->actionParDefaut();
        }

        $justification = trim((string) ($proposition['justification'] ?? ''));
        if ('' === $justification) {
            $justification = 'Aucune justification fournie par le modèle.';
        }

        $message = null;
        if (ActionAgent::Escalader === $action) {
            // La note pour le bibliothécaire est toujours rédigée par PHP, à partir de la base :
            // ce n'est pas une correction de l'IA, juste la façon de construire cette note.
            $message = $this->messageModele($situation, $action);
        } elseif (ActionAgent::Attendre !== $action) {
            $message = trim((string) ($proposition['message'] ?? ''));
            $probleme = $action === $proposee ? $this->problemeMessage($situation, $message) : 'action modifiée par la validation';
            if (null !== $probleme) {
                $corrections[] = 'message remplacé par le modèle PHP : '.$probleme;
                $message = $this->messageModele($situation, $action);
            }
        }

        return new DecisionValidee($proposee, $action, $justification, $message, 'llm', $corrections);
    }

    private function problemeMessage(Situation $situation, string $message): ?string
    {
        $longueur = mb_strlen($message);

        return match (true) {
            $longueur < self::MESSAGE_MIN => 'message vide ou trop court',
            $longueur > self::MESSAGE_MAX => 'message trop long',
            (bool) preg_match('/[\[\]{}<>]/', $message) => 'le message contient des champs non remplis ([…], {…})',
            (bool) preg_match(self::MOTS_INTERDITS, $message) => 'le message invente une sanction, un montant ou un lien',
            !str_contains(self::normaliser($message), self::normaliser($situation->emprunt->getLivre()->getTitre())) => 'le titre exact du livre n\'apparaît pas',
            default => null,
        };
    }

    /** Message sûr, construit uniquement à partir des données de la base. */
    public function messageModele(Situation $situation, ActionAgent $action): ?string
    {
        $e = $situation->emprunt;
        $prenom = $e->getAdherent()->getPrenom();
        $titre = $e->getLivre()->getTitre();
        $date = $e->getDateRetourPrevue()->format('d/m/Y');

        if (ActionAgent::Escalader === $action) {
            return sprintf('À traiter : %s (%s) n\'a pas rendu « %s », attendu le %s (%d jours de retard).', $e->getAdherent()->getNomComplet(), $e->getAdherent()->getEmail(), $titre, $date, $situation->joursDeRetard);
        }
        if (ActionAgent::Attendre === $action) {
            return null;
        }

        return match ($situation->niveau) {
            NiveauRelance::Rappel => sprintf('Bonjour %s, petit rappel : le livre « %s » est à rendre le %s. Merci et bonne lecture ! La bibliothèque', $prenom, $titre, $date),
            NiveauRelance::Retard1 => sprintf('Bonjour %s, le livre « %s » devait être rendu le %s. Pourriez-vous le rapporter dès que possible ? Merci, la bibliothèque', $prenom, $titre, $date),
            default => sprintf('Bonjour %s, le livre « %s » est en retard de %d jours (retour prévu le %s). Merci de le rapporter rapidement ou de nous contacter. La bibliothèque', $prenom, $titre, $situation->joursDeRetard, $date),
        };
    }

    private static function normaliser(string $texte): string
    {
        $texte = mb_strtolower($texte);
        $texte = str_replace(['’', '«', '»', '"'], ["'", '', '', ''], $texte);

        return preg_replace('/\s+/u', ' ', $texte);
    }
}
