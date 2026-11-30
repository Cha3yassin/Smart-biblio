<?php

namespace App\Enum;

/**
 * État d'un emprunt. Il est calculé à partir des dates (Emprunt::getStatut()),
 * jamais stocké : ainsi il ne peut pas devenir faux avec le temps.
 */
enum StatutEmprunt: string
{
    case EnCours = 'en_cours';
    case EnRetard = 'en_retard';
    case Rendu = 'rendu';
    case RenduEnRetard = 'rendu_en_retard';

    public function libelle(): string
    {
        return match ($this) {
            self::EnCours => 'En cours',
            self::EnRetard => 'En retard',
            self::Rendu => 'Rendu',
            self::RenduEnRetard => 'Rendu en retard',
        };
    }

    /** Classe CSS Bootstrap 3 du badge (label-…). */
    public function couleur(): string
    {
        return match ($this) {
            self::EnCours => 'warning',
            self::EnRetard => 'danger',
            self::Rendu => 'success',
            self::RenduEnRetard => 'default',
        };
    }
}
