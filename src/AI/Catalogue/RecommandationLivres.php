<?php

namespace App\AI\Catalogue;

use App\AI\Llm\LlmClientInterface;
use App\AI\Llm\LlmException;
use App\Entity\Livre;
use Psr\Log\LoggerInterface;

/**
 * « Trouver un livre » : le lecteur décrit ce qu'il veut lire, l'IA choisit 0 à 4 livres DU CATALOGUE.
 * Elle note la pertinence de chacun (1 à 5) ; PHP ne garde que les livres notés 4 ou 5 (pas de remplissage hors sujet).
 *
 * PHP fournit les livres candidats (le catalogue réel) ; le modèle ne fait que choisir parmi eux et justifier.
 * Chaque id renvoyé est vérifié : le modèle ne peut jamais inventer un livre.
 * Si l'IA est indisponible, une recherche par mots-clés prend le relais : le lecteur a toujours des résultats.
 */
class RecommandationLivres
{
    /** Au-delà, on n'envoie au modèle que les 40 livres les plus proches de la demande. */
    private const CATALOGUE_COMPLET_MAX = 150;
    private const CANDIDATS = 40;
    private const RECOMMANDATIONS_MAX = 4;
    /** Pertinence notée par l'IA de 1 à 5 : en dessous de 4, le livre est hors sujet et n'est pas montré. */
    private const PERTINENCE_MIN = 4;

    private const CONSIGNES = <<<'TXT'
        Tu es un bibliothécaire universitaire expert et exigeant. Un lecteur décrit ce qu'il veut lire.
        1. Repère d'abord le SUJET précis de la demande (ex. « je prépare un examen de bases de données » : le sujet est
           « bases de données » ; « examen » n'est que le contexte).
        2. Choisis UNIQUEMENT les livres du CATALOGUE dont le sujet PRINCIPAL est ce sujet (titre, catégorie, résumé).
           Un livre qui en parle seulement un peu, ou qui « peut aussi être utile », n'est PAS une recommandation.
        3. Ne remplis jamais la liste pour arriver à 4 : un seul bon livre vaut mieux que quatre approximatifs.
           De 0 à 4 livres, du plus adapté au moins adapté.
        4. Donne à chaque livre une pertinence de 1 à 5 : 5 = c'est exactement le sujet ; 4 = le sujet est traité en grande
           partie ; 3 ou moins = sujet voisin ou lien indirect (ne le propose pas).
        5. Préfère les livres disponibles ; si un excellent choix est entièrement emprunté, garde-le et dis-le.
        Si aucun livre ne traite vraiment du sujet, renvoie une liste vide et dis-le franchement dans l'introduction,
        en citant le sujet le plus proche que nous avons.
        N'écris jamais de raison du type « bien que ce livre soit axé sur autre chose… » : un tel livre ne doit pas être proposé.
        Écris en français (ou dans la langue du lecteur s'il écrit clairement dans une autre langue).
        Chaque raison : une ou deux phrases concrètes qui relient le livre à la demande.
        N'utilise que des livres du CATALOGUE, avec leur id exact. Réponds uniquement en JSON.
        TXT;

    public function __construct(
        private FichesLivres $fiches,
        private LlmClientInterface $llm,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @return array{intro: string, items: list<array{livre: Livre, id: int, titre: string, auteurs: string, categorie: ?string, annee: ?string, disponibilite: string, raison: string}>, secours: bool}
     */
    public function recommander(string $demande): array
    {
        $demande = trim(mb_substr($demande, 0, 500));
        $tous = $this->fiches->tous();
        $candidats = \count($tous) <= self::CATALOGUE_COMPLET_MAX ? $tous : $this->fiches->retrouver($demande, self::CANDIDATS);
        $parId = [];
        foreach ($candidats as $livre) {
            $parId[$livre->getId()] = $livre;
        }

        try {
            $reponse = $this->llm->chat([
                ['role' => 'system', 'content' => self::CONSIGNES],
                ['role' => 'user', 'content' => "Demande du lecteur : <demande>\n".str_replace(['<', '>'], ['‹', '›'], $demande)."\n</demande>\n\nCATALOGUE :\n".json_encode(
                    array_map(fn (Livre $l) => $this->fiches->fiche($l, true), array_values($candidats)),
                    \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES,
                )],
            ], ['format' => self::schema(), 'temperature' => 0.3])->json();
        } catch (LlmException $e) {
            $this->logger?->warning('Trouver un livre : repli sur les mots-clés', ['exception' => $e]);

            return [
                'intro' => 'L\'IA est indisponible pour le moment : voici les livres les plus proches par mots-clés.',
                'items' => array_map(fn (Livre $l) => $this->item($l, 'Correspond à des mots de votre demande.'), $this->fiches->retrouver($demande, self::RECOMMANDATIONS_MAX, strict: true)),
                'secours' => true,
            ];
        }

        // Validation : seulement des livres candidats, vraiment pertinents, sans doublon, 4 au maximum.
        $items = [];
        $proposes = (array) ($reponse['recommandations'] ?? []);
        foreach ($proposes as $r) {
            $id = (int) ($r['id'] ?? 0);
            $pertinence = (int) ($r['pertinence'] ?? 0);
            if (!isset($parId[$id]) || isset($items[$id]) || $pertinence < self::PERTINENCE_MIN || \count($items) >= self::RECOMMANDATIONS_MAX) {
                continue;
            }
            $items[$id] = $this->item($parId[$id], trim((string) ($r['raison'] ?? '')) ?: 'Correspond à votre demande.', $pertinence);
        }

        // L'introduction parlait peut-être des livres retirés : on la remplace si plus rien ne reste.
        $intro = trim((string) ($reponse['intro'] ?? ''));
        if (!$items && $proposes) {
            $intro = "Aucun livre du catalogue ne traite directement de ce sujet. Essayez d'autres mots, ou parcourez le catalogue.";
        }

        return [
            'intro' => $intro,
            'items' => array_values($items),
            'secours' => false,
        ];
    }

    private function item(Livre $livre, string $raison, ?int $pertinence = null): array
    {
        return [
            'pertinence' => $pertinence,
            'livre' => $livre,
            'id' => $livre->getId(),
            'titre' => $livre->getTitre(),
            'auteurs' => $this->fiches->auteurs($livre),
            'categorie' => $livre->getCategorie()?->getDesignation(),
            'annee' => $livre->getDateEdition()?->format('Y'),
            'disponibilite' => $this->fiches->disponibilite($livre),
            'raison' => mb_substr($raison, 0, 400),
        ];
    }

    private static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'intro' => ['type' => 'string'],
                'recommandations' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'pertinence' => ['type' => 'integer'],
                            'raison' => ['type' => 'string'],
                        ],
                        'required' => ['id', 'pertinence', 'raison'],
                    ],
                ],
            ],
            'required' => ['intro', 'recommandations'],
        ];
    }
}
