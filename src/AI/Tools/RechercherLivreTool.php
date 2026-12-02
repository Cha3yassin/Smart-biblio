<?php

namespace App\AI\Tools;

use App\AI\Agent\AgentContext;
use App\Dto\LivreRecherche;
use App\Repository\LivreRepository;
use App\Service\EmpruntService;

/** Pour l'assistant : chercher un livre du catalogue (données publiques) et dire s'il est disponible. */
final class RechercherLivreTool implements AgentToolInterface
{
    private const MAX_RESULTATS = 5;

    public function __construct(
        private LivreRepository $livres,
        private EmpruntService $empruntService,
    ) {
    }

    public function nom(): string
    {
        return 'rechercher_livre';
    }

    public function description(): string
    {
        return 'Cherche des livres du catalogue par titre (ou partie du titre) et indique combien d\'exemplaires sont disponibles.';
    }

    public function parametres(): array
    {
        return [
            'titre' => ['type' => 'string', 'description' => 'Titre ou mot du titre à chercher'],
        ];
    }

    public function taches(): array
    {
        return [AgentContext::ASSISTANT, AgentContext::BIBLIOTHECAIRE];
    }

    public function executer(AgentContext $contexte, array $arguments): array
    {
        $titre = mb_substr(trim((string) ($arguments['titre'] ?? '')), 0, 100);
        if (mb_strlen($titre) < 2) {
            throw new \InvalidArgumentException('Donne au moins 2 caractères du titre à chercher.');
        }

        // Même recherche que la page Livres : requête paramétrée, aucune requête écrite par le LLM.
        $trouves = \array_slice($this->livres->rechercher(new LivreRecherche(titre: $titre)), 0, self::MAX_RESULTATS);

        return [
            'recherche' => $titre,
            'nombre' => \count($trouves),
            'livres' => array_map(fn ($l) => [
                'titre' => $l->getTitre(),
                'auteurs' => implode(', ', array_map(fn ($a) => $a->getPrenom().' '.$a->getNom(), $l->getAuteurs()->toArray())),
                'categorie' => $l->getCategorie()?->getDesignation(),
                'exemplaires_disponibles' => $this->empruntService->exemplairesDisponibles($l),
            ], $trouves),
        ];
    }
}
