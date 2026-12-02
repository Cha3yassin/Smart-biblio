<?php

namespace App\AI\Catalogue;

use App\Entity\Livre;
use App\Repository\LivreRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Le catalogue vu par l'IA.
 *
 * Principe commun à tous les outils IA du catalogue : PHP rassemble les faits depuis la base,
 * le modèle raisonne UNIQUEMENT sur ces faits, et rien qui modifie quoi que ce soit ne s'exécute automatiquement.
 *
 *  - retrouver() : recherche par mots-clés, sans IA (repli quand l'IA est indisponible, ou pour réduire la liste) ;
 *  - fiche()     : la fiche compacte d'un livre, telle qu'elle est envoyée au modèle.
 */
class FichesLivres
{
    /** Mots trop courants pour aider à trouver un livre. */
    private const MOTS_VIDES = [
        'les', 'des', 'une', 'pour', 'sur', 'avec', 'dans', 'par', 'est', 'qui', 'que', 'quoi', 'mon', 'mes', 'ton', 'tes',
        'son', 'ses', 'nos', 'vos', 'leur', 'leurs', 'cette', 'ces', 'aux', 'pas', 'plus', 'tres', 'bien', 'bon', 'bonne',
        'livre', 'livres', 'lire', 'lecture', 'quelque', 'chose', 'recommande', 'recommander', 'recommandez', 'conseille',
        'conseiller', 'conseillez', 'veux', 'voudrais', 'aimerais', 'aime', 'cherche', 'besoin', 'sujet', 'parle', 'parlent',
        'sorte', 'genre', 'peux', 'pouvez', 'moi', 'nous', 'vous', 'faire', 'avoir', 'etre', 'comme', 'aussi', 'tout', 'tous',
        // Le contexte de la demande, pas son sujet (« je prépare un examen de bases de données » : le sujet est « bases de données »).
        'prepare', 'preparer', 'prepa', 'examen', 'examens', 'partiel', 'concours', 'reviser', 'revision', 'cours', 'semestre',
        'apprendre', 'comprendre', 'debuter', 'debutant', 'debutants', 'niveau', 'avance', 'expert', 'clair', 'simple',
        'semaine', 'semaines', 'jours', 'bientot', 'demain', 'master', 'licence', 'etudiant', 'etudes',
        'the', 'and', 'for', 'book', 'books', 'read', 'something', 'recommend', 'about', 'with', 'want',
    ];

    /** @var array<int, int>|null exemplaires empruntés par id de livre (chargé une fois) */
    private ?array $empruntes = null;

    public function __construct(
        private LivreRepository $livres,
        private EntityManagerInterface $em,
    ) {
    }

    /** @return Livre[] tous les livres, par titre */
    public function tous(): array
    {
        return $this->livres->findBy([], ['titre' => 'ASC']);
    }

    /**
     * Les livres qui correspondent le mieux aux mots de la demande.
     * Score : titre ×3, catégorie ×2, auteurs ×2, éditeur ×1, résumé ×1 (nombre d'occurrences).
     * Si rien ne correspond, renvoie les premiers livres du catalogue ; en mode $strict, rien
     * (et seulement les livres à au moins 40 % du meilleur score).
     *
     * @return Livre[]
     */
    public function retrouver(string $demande, int $limite = 10, bool $strict = false): array
    {
        $mots = self::mots($demande);
        $tous = $this->tous();
        if (!$mots) {
            return $strict ? [] : \array_slice($tous, 0, $limite);
        }

        $scores = [];
        foreach ($tous as $i => $livre) {
            $champs = [
                3 => $livre->getTitre(),
                2 => [$livre->getCategorie()?->getDesignation(), $this->auteurs($livre)],
                1 => [$livre->getEditeur()?->getNomEditeur(), $livre->getResume()],
            ];
            $score = 0;
            foreach ($champs as $poids => $textes) {
                foreach ((array) $textes as $texte) {
                    $texte = self::normaliser((string) $texte);
                    foreach ($mots as $mot) {
                        $score += $poids * substr_count($texte, $mot);
                    }
                }
            }
            if ($score > 0) {
                $scores[$i] = $score;
            }
        }

        if (!$scores) {
            return $strict ? [] : \array_slice($tous, 0, $limite);
        }
        arsort($scores);

        // Strict : seulement les livres vraiment proches (au moins 40 % du meilleur score), jamais de remplissage.
        if ($strict) {
            $seuil = 0.4 * reset($scores);
            $scores = array_filter($scores, fn (int $s) => $s >= $seuil);
        }

        return array_map(fn (int $i) => $tous[$i], \array_slice(array_keys($scores), 0, $limite));
    }

    /**
     * Fiche compacte d'un livre pour le modèle (les valeurs vides sont retirées).
     *
     * @return array<string, mixed>
     */
    public function fiche(Livre $livre, bool $complete = false): array
    {
        $resume = (string) $livre->getResume();
        $max = $complete ? 400 : 220;

        return array_filter([
            'id' => $livre->getId(),
            'titre' => $livre->getTitre(),
            'auteurs' => $this->auteurs($livre),
            'categorie' => $livre->getCategorie()?->getDesignation(),
            'editeur' => $livre->getEditeur()?->getNomEditeur(),
            'annee' => $livre->getDateEdition()?->format('Y'),
            'disponibilite' => $this->disponibilite($livre),
            'resume' => mb_strlen($resume) > $max ? rtrim(mb_substr($resume, 0, $max - 1)).'…' : $resume,
        ], fn ($v) => null !== $v && '' !== $v);
    }

    public function auteurs(Livre $livre): string
    {
        return implode(', ', array_map(fn ($a) => trim($a->getPrenom().' '.$a->getNom()), $livre->getAuteurs()->toArray()));
    }

    public function exemplairesDisponibles(Livre $livre): int
    {
        return max(0, (int) $livre->getNbExemplaires() - ($this->empruntes()[$livre->getId()] ?? 0));
    }

    public function disponibilite(Livre $livre): string
    {
        $dispo = $this->exemplairesDisponibles($livre);

        return $dispo > 0
            ? sprintf('%d exemplaire%s disponible%s sur %d', $dispo, $dispo > 1 ? 's' : '', $dispo > 1 ? 's' : '', $livre->getNbExemplaires())
            : 'tous les exemplaires sont empruntés';
    }

    /** @return list<string> les mots utiles d'une demande : minuscules, sans accents, plus de 2 lettres, sans mots vides */
    public static function mots(string $texte): array
    {
        $mots = preg_split('/[^a-z0-9]+/', self::normaliser($texte), -1, \PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($mots, fn (string $m) => \strlen($m) > 2 && !\in_array($m, self::MOTS_VIDES, true))));
    }

    /** Minuscules et sans accents, pour comparer « Réseaux » et « reseaux ». */
    public static function normaliser(string $texte): string
    {
        $texte = mb_strtolower($texte);

        return strtr($texte, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe', 'æ' => 'ae', '’' => "'",
        ]);
    }

    /** @return array<int, int> */
    private function empruntes(): array
    {
        if (null === $this->empruntes) {
            $this->empruntes = [];
            $lignes = $this->em->createQuery('SELECT IDENTITY(e.livre) AS livre, COUNT(e.id) AS n FROM App\Entity\Emprunt e WHERE e.dateRetourReelle IS NULL GROUP BY e.livre')->getArrayResult();
            foreach ($lignes as $l) {
                $this->empruntes[(int) $l['livre']] = (int) $l['n'];
            }
        }

        return $this->empruntes;
    }
}
