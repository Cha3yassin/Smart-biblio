<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Filtres de la liste des emprunts, lus depuis la query string
 * (?onglet=en-retard&q=yassin&ia=escalader&page=2).
 */
final readonly class EmpruntFiltre
{
    public const ONGLETS = ['tous', 'en-cours', 'en-retard', 'rendus'];
    /** Décision de l'IA : une action de l'agent, ou « aucune » (jamais examiné par l'agent). */
    public const DECISIONS_IA = ['relancer', 'escalader', 'attendre', 'aucune'];

    public function __construct(
        #[Assert\Choice(choices: self::ONGLETS)]
        public string $onglet = 'tous',
        #[Assert\Length(max: 100)]
        public ?string $q = null,
        #[Assert\Choice(choices: self::DECISIONS_IA)]
        public ?string $ia = null,
        #[Assert\Positive]
        public int $page = 1,
    ) {
    }

    public function estFiltre(): bool
    {
        return (bool) $this->q || (bool) $this->ia;
    }

    /** Les paramètres à garder dans les liens (pagination, onglets). */
    public function parametres(array $changer = []): array
    {
        return array_filter(array_merge(['onglet' => $this->onglet, 'q' => $this->q, 'ia' => $this->ia], $changer), fn ($v) => null !== $v && '' !== $v);
    }
}
