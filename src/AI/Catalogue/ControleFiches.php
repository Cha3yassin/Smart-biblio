<?php

namespace App\AI\Catalogue;

use App\AI\Llm\LlmClientInterface;
use App\AI\Llm\LlmException;
use App\Entity\Livre;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Contrôle des fiches du catalogue.
 *
 * Des règles PHP repèrent les problèmes (ISBN invalide ou manquant, pas d'auteur, résumé absent ou trop court,
 * année absente ou impossible, titre en double). L'IA propose ensuite une correction pour au plus 12 fiches.
 * Rien n'est modifié en base : le bibliothécaire décide et corrige lui-même.
 */
class ControleFiches
{
    private const RESUME_MIN = 40;
    private const ANNEE_MIN = 1450;   // invention de l'imprimerie
    private const FICHES_POUR_L_IA = 12;

    private const CONSIGNES = <<<'TXT'
        Tu es assistant de catalogage dans une bibliothèque universitaire. Pour chaque fiche signalée, propose une
        correction concrète, en français. Tu peux rédiger un meilleur résumé (2 ou 3 phrases) quand le titre, les auteurs
        et la catégorie te donnent assez d'éléments pour le faire sans risque d'erreur. Pour un ISBN ou une année,
        n'invente rien : écris « à vérifier sur le livre ou auprès de l'éditeur ». Réponds uniquement en JSON.
        TXT;

    public function __construct(
        private FichesLivres $fiches,
        private LlmClientInterface $llm,
        private ClockInterface $clock,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @return array{nombre: int, total: int, items: list<array{livre: Livre, id: int, titre: string, auteurs: string, categorie: ?string, problemes: list<string>, suggestion: ?string}>, secours: bool}
     */
    public function controler(): array
    {
        $tous = $this->fiches->tous();
        $items = [];
        foreach ($this->problemes($tous) as $id => [$livre, $problemes]) {
            $items[$id] = [
                'livre' => $livre,
                'id' => $id,
                'titre' => $livre->getTitre(),
                'auteurs' => $this->fiches->auteurs($livre),
                'categorie' => $livre->getCategorie()?->getDesignation(),
                'problemes' => $problemes,
                'suggestion' => null,
            ];
        }

        $secours = false;
        if ($items) {
            try {
                foreach ($this->suggestions(\array_slice($items, 0, self::FICHES_POUR_L_IA, true)) as $id => $suggestion) {
                    $items[$id]['suggestion'] = $suggestion;
                }
            } catch (LlmException $e) {
                // Sans IA, les problèmes trouvés par les règles restent affichés.
                $this->logger?->warning('Contrôle des fiches : IA indisponible', ['exception' => $e]);
                $secours = true;
            }
        }

        return ['nombre' => \count($items), 'total' => \count($tous), 'items' => array_values($items), 'secours' => $secours];
    }

    /**
     * Les problèmes de chaque livre, trouvés par des règles (sans IA).
     *
     * @param Livre[] $livres
     *
     * @return array<int, array{0: Livre, 1: list<string>}>
     */
    public function problemes(array $livres): array
    {
        $titres = [];
        foreach ($livres as $livre) {
            $cle = FichesLivres::normaliser(trim((string) $livre->getTitre()));
            $titres[$cle] = ($titres[$cle] ?? 0) + 1;
        }
        $anneeMax = (int) $this->clock->now()->format('Y');

        $resultat = [];
        foreach ($livres as $livre) {
            $p = [];
            $isbn = (string) $livre->getIsbn();
            if ('' === trim($isbn)) {
                $p[] = 'ISBN manquant';
            } elseif (!self::isbnValide($isbn)) {
                $p[] = 'ISBN invalide (la clé de contrôle ne correspond pas)';
            }
            if ($livre->getAuteurs()->isEmpty()) {
                $p[] = 'Aucun auteur';
            }
            $resume = trim((string) $livre->getResume());
            if ('' === $resume) {
                $p[] = 'Résumé manquant';
            } elseif (mb_strlen($resume) < self::RESUME_MIN) {
                $p[] = sprintf('Résumé trop court (%d caractères)', mb_strlen($resume));
            }
            $annee = $livre->getDateEdition() ? (int) $livre->getDateEdition()->format('Y') : null;
            if (null === $annee) {
                $p[] = 'Année d\'édition manquante';
            } elseif ($annee < self::ANNEE_MIN || $annee > $anneeMax) {
                $p[] = sprintf('Année d\'édition impossible (%d)', $annee);
            }
            if (($titres[FichesLivres::normaliser(trim((string) $livre->getTitre()))] ?? 0) > 1) {
                $p[] = 'Titre en double dans le catalogue';
            }
            if ($p) {
                $resultat[$livre->getId()] = [$livre, $p];
            }
        }

        return $resultat;
    }

    /** Vérifie la clé de contrôle d'un ISBN-10 ou ISBN-13 (tirets et espaces ignorés). */
    public static function isbnValide(string $isbn): bool
    {
        $isbn = strtoupper(str_replace(['-', ' '], '', $isbn));

        if (13 === \strlen($isbn) && ctype_digit($isbn)) {
            $somme = 0;
            for ($i = 0; $i < 12; ++$i) {
                $somme += (int) $isbn[$i] * (0 === $i % 2 ? 1 : 3);
            }

            return (10 - $somme % 10) % 10 === (int) $isbn[12];
        }

        if (10 === \strlen($isbn) && ctype_digit(substr($isbn, 0, 9)) && (ctype_digit($isbn[9]) || 'X' === $isbn[9])) {
            $somme = 0;
            for ($i = 0; $i < 10; ++$i) {
                $somme += ('X' === $isbn[$i] ? 10 : (int) $isbn[$i]) * (10 - $i);
            }

            return 0 === $somme % 11;
        }

        return false;
    }

    /**
     * @param array<int, array{livre: Livre, problemes: list<string>}> $items
     *
     * @return array<int, string> suggestion par id (seulement pour les fiches envoyées)
     *
     * @throws LlmException
     */
    private function suggestions(array $items): array
    {
        $fiches = array_values(array_map(fn ($i) => $this->fiches->fiche($i['livre'], true) + ['isbn' => $i['livre']->getIsbn(), 'problemes' => $i['problemes']], $items));

        $reponse = $this->llm->chat([
            ['role' => 'system', 'content' => self::CONSIGNES],
            ['role' => 'user', 'content' => "FICHES SIGNALÉES :\n".json_encode($fiches, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES)],
        ], ['format' => [
            'type' => 'object',
            'properties' => ['corrections' => ['type' => 'array', 'items' => [
                'type' => 'object',
                'properties' => ['id' => ['type' => 'integer'], 'suggestion' => ['type' => 'string']],
                'required' => ['id', 'suggestion'],
            ]]],
            'required' => ['corrections'],
        ], 'temperature' => 0.2])->json();

        $suggestions = [];
        foreach ((array) ($reponse['corrections'] ?? []) as $c) {
            $id = (int) ($c['id'] ?? 0);
            if (isset($items[$id]) && '' !== trim((string) ($c['suggestion'] ?? ''))) {
                $suggestions[$id] = mb_substr(trim((string) $c['suggestion']), 0, 800);
            }
        }

        return $suggestions;
    }
}
