<?php

namespace App\AI\Planning;

use App\AI\Agent\Situation;
use App\Enum\NiveauRelance;

/**
 * Établit le plan d'action d'une exécution AVANT d'agir :
 *  - quels emprunts traiter, et lesquels ignorer (avec la raison) ;
 *  - dans quel ordre (les cas les plus graves d'abord) ;
 *  - quelles actions sont permises et quels outils sont utiles pour chaque cas.
 * Le plan est déterministe (PHP) : le LLM agit ensuite à l'intérieur de ce cadre.
 */
class Planificateur
{
    private const PRIORITE = [
        NiveauRelance::Escalade->value => 4,
        NiveauRelance::Retard2->value => 3,
        NiveauRelance::Retard1->value => 2,
        NiveauRelance::Rappel->value => 1,
    ];

    /**
     * @param array<string, Situation|string> $evaluations libellé de l'emprunt => situation, ou raison d'ignorer
     *
     * @return array{etapes: list<array<string, mixed>>, ignores: list<array{emprunt: string, raison: string}>, situations: list<Situation>}
     */
    public function planifier(array $evaluations, int $plafond): array
    {
        $situations = [];
        $ignores = [];
        foreach ($evaluations as $libelle => $evaluation) {
            if (\is_string($evaluation)) {
                $ignores[] = ['emprunt' => $libelle, 'raison' => $evaluation];
            } else {
                $situations[] = $evaluation;
            }
        }

        // Les cas les plus graves d'abord ; à gravité égale, le plus gros retard d'abord.
        usort($situations, fn (Situation $a, Situation $b) => [self::PRIORITE[$b->niveau->value], $b->joursDeRetard] <=> [self::PRIORITE[$a->niveau->value], $a->joursDeRetard]);

        $reportes = \array_slice($situations, $plafond);
        $situations = \array_slice($situations, 0, $plafond);
        foreach ($reportes as $s) {
            $ignores[] = ['emprunt' => self::libelle($s), 'raison' => sprintf('reporté à la prochaine exécution (plafond de %d décisions)', $plafond)];
        }

        $etapes = [];
        foreach ($situations as $i => $s) {
            $etapes[] = [
                'ordre' => $i + 1,
                'emprunt' => self::libelle($s),
                'niveau' => $s->niveau->libelle(),
                'jours_de_retard' => $s->joursDeRetard,
                'actions_permises' => array_map(fn ($a) => $a->value, $s->actionsPermises),
                'outils_conseilles' => $this->outilsConseilles($s),
                'contraintes' => $s->contraintes,
            ];
        }

        return ['etapes' => $etapes, 'ignores' => $ignores, 'situations' => $situations];
    }

    /** @return list<string> */
    private function outilsConseilles(Situation $s): array
    {
        $outils = ['relances_precedentes'];
        if ($s->joursDeRetard > 0) {
            $outils[] = 'historique_adherent';
            $outils[] = 'disponibilite_livre';
        }
        if (\in_array($s->niveau, [NiveauRelance::Retard2, NiveauRelance::Escalade], true)) {
            $outils[] = 'emprunts_en_retard';
        }
        if (null === $s->canal) {
            $outils[] = 'planifier_suivi';
        }

        return $outils;
    }

    public static function libelle(Situation $s): string
    {
        return sprintf('« %s » – %s (emprunt n°%d)', $s->emprunt->getLivre()->getTitre(), $s->emprunt->getAdherent()->getNomComplet(), $s->emprunt->getId());
    }
}
