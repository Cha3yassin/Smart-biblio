<?php

namespace App\Dto;

/**
 * Une page d'une liste : les éléments à afficher et de quoi dessiner la pagination
 * (macro ui.pagination : « 11–20 sur 34 » et les numéros de page).
 */
final readonly class Page
{
    /**
     * @param list<mixed> $elements
     */
    private function __construct(
        public array $elements,
        public int $page,
        public int $pages,
        public int $total,
        public int $debut,
        public int $fin,
    ) {
    }

    /** Découpe la liste ; une page hors limites revient à la première ou à la dernière. */
    public static function de(array $elements, int $page, int $parPage = 10): self
    {
        $total = \count($elements);
        $pages = max(1, (int) ceil($total / $parPage));
        $page = min(max(1, $page), $pages);
        $debut = ($page - 1) * $parPage;

        return new self(
            \array_slice(array_values($elements), $debut, $parPage),
            $page,
            $pages,
            $total,
            $total ? $debut + 1 : 0,
            min($debut + $parPage, $total),
        );
    }
}
