<?php

namespace App\AI\Tools;

use App\AI\Agent\AgentContext;
use App\Repository\EmpruntRepository;
use App\Service\StatistiquesService;
use Doctrine\ORM\EntityManagerInterface;

/** Pour l'assistant : chiffres publics du catalogue (nombre de livres, d'exemplaires, par catégorie). */
final class StatistiquesCatalogueTool implements AgentToolInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private EmpruntRepository $emprunts,
        private StatistiquesService $statistiques,
    ) {
    }

    public function nom(): string
    {
        return 'statistiques_catalogue';
    }

    public function description(): string
    {
        return 'Chiffres du catalogue de la bibliothèque : nombre de livres (titres), nombre total d\'exemplaires, exemplaires disponibles, et répartition par catégorie.';
    }

    public function parametres(): array
    {
        return [];
    }

    public function taches(): array
    {
        return [AgentContext::ASSISTANT, AgentContext::BIBLIOTHECAIRE];
    }

    public function executer(AgentContext $contexte, array $arguments): array
    {
        $totaux = $this->em->createQuery('SELECT COUNT(l.id) AS titres, COALESCE(SUM(l.nbExemplaires), 0) AS exemplaires FROM App\Entity\Livre l')->getSingleResult();
        $empruntes = $this->emprunts->countEnCours();
        $parCategorie = $this->statistiques->livresParCategorie();

        return [
            'nombre_de_livres' => (int) $totaux['titres'],
            'nombre_d_exemplaires' => (int) $totaux['exemplaires'],
            'exemplaires_empruntes' => $empruntes,
            'exemplaires_disponibles' => max(0, (int) $totaux['exemplaires'] - $empruntes),
            'par_categorie' => array_map(
                fn (string $nom, int $livres) => ['categorie' => $nom, 'livres' => $livres],
                $parCategorie['labels'],
                $parCategorie['livres'],
            ),
        ];
    }
}
