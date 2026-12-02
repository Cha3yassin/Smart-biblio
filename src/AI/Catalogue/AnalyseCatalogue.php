<?php

namespace App\AI\Catalogue;

use App\AI\Llm\LlmClientInterface;
use App\AI\Llm\LlmException;
use App\Entity\DemandeEmprunt;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Outils du bibliothécaire : analyse du catalogue et conseils d'achat.
 *
 * PHP calcule les chiffres en base (requêtes DQL) ; le modèle ne fait que les lire et les commenter.
 * Il ne voit aucune donnée personnelle d'adhérent, et ne modifie rien.
 */
class AnalyseCatalogue
{
    /** Une catégorie est « sous-représentée » si elle a moins de 60 % du nombre moyen de livres par catégorie. */
    private const SEUIL_SOUS_REPRESENTE = 0.6;

    public const QUESTION_PAR_DEFAUT = 'Donne-moi une vue d\'ensemble du catalogue : répartition par catégorie, éditeurs les mieux représentés et catégories sous-représentées.';

    private const CONSIGNES_ANALYSE = <<<'TXT'
        Tu es analyste de données pour une bibliothèque universitaire. Réponds à la question en utilisant UNIQUEMENT
        le JSON des STATISTIQUES. Sois concret : cite les chiffres, classe les éléments, nomme les catégories ou les éditeurs
        concernés. Utilise des paragraphes courts ou des listes à puces « - », et **gras** pour les points clés.
        Si les statistiques ne permettent pas de répondre, dis-le. Réponds en français.
        TXT;

    private const CONSIGNES_ACHATS = <<<'TXT'
        Tu conseilles une bibliothèque universitaire sur ses prochains achats. En utilisant UNIQUEMENT le JSON des
        STATISTIQUES, repère (1) les domaines très demandés avec peu de livres, (2) les catégories sous-représentées,
        (3) les auteurs que les lecteurs empruntent souvent. Propose ensuite 4 à 6 priorités d'achat. Pour chacune :
        la priorité (**Haute**, **Moyenne** ou **Basse**), la catégorie ou le thème, une ligne de preuve tirée des chiffres,
        et — seulement si tu es certain qu'il existe — un exemple de titre, marqué « à vérifier ».
        Utilise des puces « - » et le gras pour les niveaux de priorité. Réponds en français.
        TXT;

    public function __construct(
        private EntityManagerInterface $em,
        private LlmClientInterface $llm,
        private ClockInterface $clock,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Les chiffres du catalogue, calculés en base.
     *
     * @return array<string, mixed>
     */
    public function statistiques(): array
    {
        $totaux = $this->em->createQuery('SELECT COUNT(l.id) AS livres, COALESCE(SUM(l.nbExemplaires), 0) AS exemplaires FROM App\Entity\Livre l')->getSingleResult();
        $empruntes = (int) $this->em->createQuery('SELECT COUNT(e.id) FROM App\Entity\Emprunt e WHERE e.dateRetourReelle IS NULL')->getSingleScalarResult();

        $parCategorie = $this->em->createQuery(
            'SELECT c.designation AS categorie, COUNT(l.id) AS livres FROM App\Entity\Categorie c LEFT JOIN c.livres l GROUP BY c.id ORDER BY livres DESC, c.designation ASC'
        )->getArrayResult();
        $parCategorie = array_map(fn ($r) => ['categorie' => $r['categorie'], 'livres' => (int) $r['livres']], $parCategorie);

        $editeurs = $this->em->createQuery(
            'SELECT e.nomEditeur AS editeur, COUNT(l.id) AS livres FROM App\Entity\Editeur e JOIN e.livres l GROUP BY e.id ORDER BY livres DESC, e.nomEditeur ASC'
        )->setMaxResults(8)->getArrayResult();

        $auteurs = $this->em->createQuery(
            "SELECT CONCAT(a.prenom, ' ', a.nom) AS auteur, COUNT(l.id) AS livres FROM App\Entity\Auteur a JOIN a.livres l GROUP BY a.id ORDER BY livres DESC, a.nom ASC"
        )->setMaxResults(8)->getArrayResult();

        // Livres par décennie d'édition (la date est lue en DQL, regroupée en PHP).
        $parDecennie = [];
        foreach ($this->em->createQuery('SELECT l.dateEdition AS date FROM App\Entity\Livre l WHERE l.dateEdition IS NOT NULL')->getArrayResult() as $r) {
            $decennie = (int) (floor((int) $r['date']->format('Y') / 10) * 10).'s';
            $parDecennie[$decennie] = ($parDecennie[$decennie] ?? 0) + 1;
        }
        ksort($parDecennie);

        return [
            'total_livres' => (int) $totaux['livres'],
            'total_exemplaires' => (int) $totaux['exemplaires'],
            'exemplaires_empruntes' => $empruntes,
            'exemplaires_disponibles' => max(0, (int) $totaux['exemplaires'] - $empruntes),
            'livres_par_categorie' => $parCategorie,
            'categories_sous_representees' => $this->sousRepresentees($parCategorie),
            'top_editeurs' => array_map(fn ($r) => ['editeur' => $r['editeur'], 'livres' => (int) $r['livres']], $editeurs),
            'top_auteurs' => array_map(fn ($r) => ['auteur' => $r['auteur'], 'livres' => (int) $r['livres']], $auteurs),
            'livres_par_decennie' => $parDecennie,
        ];
    }

    /** @return array{reponse: string, stats: array<string, mixed>, secours: bool} */
    public function analyser(?string $question = null): array
    {
        $question = trim((string) $question) ?: self::QUESTION_PAR_DEFAUT;
        $stats = $this->statistiques();

        return ['stats' => $stats] + $this->demander(self::CONSIGNES_ANALYSE, 'Question : '.mb_substr($question, 0, 500), $stats);
    }

    /**
     * Les chiffres utiles pour décider des achats : demande (emprunts) face à l'offre (livres).
     *
     * @return array<string, mixed>
     */
    public function statistiquesAchats(): array
    {
        $livres = [];
        foreach ($this->em->createQuery('SELECT c.designation AS categorie, COUNT(l.id) AS livres FROM App\Entity\Categorie c LEFT JOIN c.livres l GROUP BY c.id')->getArrayResult() as $r) {
            $livres[$r['categorie']] = (int) $r['livres'];
        }
        $emprunts = [];
        foreach ($this->em->createQuery('SELECT c.designation AS categorie, COUNT(e.id) AS emprunts FROM App\Entity\Emprunt e JOIN e.livre l JOIN l.categorie c GROUP BY c.id')->getArrayResult() as $r) {
            $emprunts[$r['categorie']] = (int) $r['emprunts'];
        }

        $parCategorie = [];
        foreach ($livres as $categorie => $nb) {
            $e = $emprunts[$categorie] ?? 0;
            $parCategorie[] = ['categorie' => $categorie, 'livres' => $nb, 'emprunts' => $e, 'emprunts_par_livre' => $nb ? round($e / $nb, 2) : 0];
        }
        usort($parCategorie, fn ($a, $b) => $b['emprunts_par_livre'] <=> $a['emprunts_par_livre']);

        $titres = $this->em->createQuery('SELECT l.titre AS titre, COUNT(e.id) AS emprunts FROM App\Entity\Emprunt e JOIN e.livre l GROUP BY l.id ORDER BY emprunts DESC, l.titre ASC')->setMaxResults(6)->getArrayResult();
        $auteurs = $this->em->createQuery("SELECT CONCAT(a.prenom, ' ', a.nom) AS auteur, COUNT(e.id) AS emprunts FROM App\Entity\Emprunt e JOIN e.livre l JOIN l.auteurs a GROUP BY a.id ORDER BY emprunts DESC, a.nom ASC")->setMaxResults(6)->getArrayResult();
        $demandes = (int) $this->em->createQuery('SELECT COUNT(d.id) FROM App\Entity\DemandeEmprunt d')->getSingleScalarResult();
        $demandesEnAttente = (int) $this->em->createQuery('SELECT COUNT(d.id) FROM App\Entity\DemandeEmprunt d WHERE d.statut = :s')->setParameter('s', DemandeEmprunt::EN_ATTENTE)->getSingleScalarResult();

        return [
            'par_categorie' => $parCategorie,
            'titres_les_plus_empruntes' => array_map(fn ($r) => ['titre' => $r['titre'], 'emprunts' => (int) $r['emprunts']], $titres),
            'auteurs_les_plus_empruntes' => array_map(fn ($r) => ['auteur' => $r['auteur'], 'emprunts' => (int) $r['emprunts']], $auteurs),
            'categories_sous_representees' => $this->sousRepresentees(array_map(fn ($c) => ['categorie' => $c['categorie'], 'livres' => $c['livres']], $parCategorie)),
            'demandes_d_emprunt' => ['total' => $demandes, 'en_attente' => $demandesEnAttente],
        ];
    }

    /** @return array{reponse: string, stats: array<string, mixed>, secours: bool} */
    public function conseillerAchats(): array
    {
        $stats = $this->statistiquesAchats();

        return ['stats' => $stats] + $this->demander(self::CONSIGNES_ACHATS, 'Propose les priorités d\'achat.', $stats);
    }

    /** @return array{reponse: string, secours: bool} */
    private function demander(string $consignes, string $demande, array $stats): array
    {
        try {
            $reponse = $this->llm->chat([
                ['role' => 'system', 'content' => $consignes],
                ['role' => 'user', 'content' => $demande."\n\nDate : ".$this->clock->now()->format('d/m/Y')."\n\nSTATISTIQUES :\n".json_encode($stats, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRETTY_PRINT)],
            ], ['temperature' => 0.2]);
            $texte = trim($reponse->content);
            if ('' !== $texte) {
                return ['reponse' => mb_substr($texte, 0, 4000), 'secours' => false];
            }
        } catch (LlmException $e) {
            $this->logger?->warning('Analyse du catalogue : IA indisponible', ['exception' => $e]);
        }

        return ['reponse' => 'L\'IA est indisponible pour le moment. Les chiffres ci-dessous restent à jour : ils viennent directement de la base.', 'secours' => true];
    }

    /**
     * @param list<array{categorie: string, livres: int}> $parCategorie
     *
     * @return list<array{categorie: string, livres: int, moyenne: float}>
     */
    private function sousRepresentees(array $parCategorie): array
    {
        if (!$parCategorie) {
            return [];
        }
        $moyenne = array_sum(array_column($parCategorie, 'livres')) / \count($parCategorie);

        return array_values(array_map(
            fn ($c) => $c + ['moyenne' => round($moyenne, 1)],
            array_filter($parCategorie, fn ($c) => $c['livres'] < self::SEUIL_SOUS_REPRESENTE * $moyenne),
        ));
    }
}
