<?php

namespace App\Enum;

/** Liste blanche des actions que l'agent peut proposer. Toute autre valeur est refusée. */
enum ActionAgent: string
{
    case Relancer = 'relancer';      // envoyer un message à l'adhérent
    case Attendre = 'attendre';      // ne rien envoyer pour l'instant
    case Escalader = 'escalader';    // signaler le cas au bibliothécaire

    public function libelle(): string
    {
        return match ($this) {
            self::Relancer => 'Relancer l\'adhérent',
            self::Attendre => 'Attendre',
            self::Escalader => 'Signaler au bibliothécaire',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::Relancer => 'primary',
            self::Attendre => 'default',
            self::Escalader => 'danger',
        };
    }
}
