<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Critères de recherche de livres, lus depuis la query string (?titre=…&auteur=…&categorie=…). */
final readonly class LivreRecherche
{
    public function __construct(
        #[Assert\Length(max: 255)]
        public ?string $titre = null,
        #[Assert\Length(max: 100)]
        public ?string $auteur = null,
        #[Assert\Positive]
        public ?int $categorie = null,
    ) {
    }

    public function estVide(): bool
    {
        return !$this->titre && !$this->auteur && !$this->categorie;
    }
}
