<?php

namespace App\Enum;

/** Canal par lequel un adhérent préfère recevoir ses relances. */
enum CanalNotification: string
{
    case WhatsApp = 'whatsapp';
    case Email = 'email';

    public function libelle(): string
    {
        return match ($this) {
            self::WhatsApp => 'WhatsApp',
            self::Email => 'Email',
        };
    }
}
