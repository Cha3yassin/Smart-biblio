<?php

namespace App\Enum;

/**
 * Niveau de la situation d'un emprunt, calculé en PHP (jamais par le LLM).
 * Il détermine quelles actions l'agent a le droit de proposer.
 */
enum NiveauRelance: string
{
    case Rappel = 'rappel';          // échéance dans 0 à 2 jours
    case Retard1 = 'retard_1';       // 1 à 3 jours de retard
    case Retard2 = 'retard_2';       // 4 à 6 jours de retard
    case Escalade = 'escalade';      // 7 jours de retard ou plus

    public static function pour(int $joursDeRetard, ?int $joursRestants): ?self
    {
        return match (true) {
            $joursDeRetard >= 7 => self::Escalade,
            $joursDeRetard >= 4 => self::Retard2,
            $joursDeRetard >= 1 => self::Retard1,
            null !== $joursRestants && $joursRestants >= 0 && $joursRestants <= 2 => self::Rappel,
            default => null,
        };
    }

    public function libelle(): string
    {
        return match ($this) {
            self::Rappel => 'Rappel avant échéance',
            self::Retard1 => 'Retard léger',
            self::Retard2 => 'Retard important',
            self::Escalade => 'Retard grave',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::Rappel => 'info',
            self::Retard1 => 'warning',
            self::Retard2, self::Escalade => 'danger',
        };
    }
}
