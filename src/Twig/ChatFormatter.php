<?php

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Met en forme une réponse de l'assistant pour l'affichage.
 * Sécurité : tout le texte est d'abord échappé ; seule une mise en forme minimale est ensuite
 * reconstruite (**gras**, *italique*, listes « - », « • » ou « 1. », retours à la ligne).
 * Une réponse du modèle ne peut donc jamais injecter de HTML dans la page.
 */
final class ChatFormatter
{
    #[AsTwigFilter('chat_format', isSafe: ['html'])]
    public function format(string $texte): string
    {
        $lignes = preg_split('/\R/u', trim(htmlspecialchars($texte, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8')));
        $html = '';
        $liste = null; // 'ul' ou 'ol' quand une liste est ouverte

        foreach ($lignes as $ligne) {
            $ligne = trim($ligne);

            if (preg_match('/^(?:[-•*]|(\d+)[.)])\s+(.+)$/u', $ligne, $m)) {
                $type = '' !== $m[1] ? 'ol' : 'ul';
                if ($liste !== $type) {
                    $html .= ($liste ? "</$liste>" : '')."<$type>";
                    $liste = $type;
                }
                $html .= '<li>'.$this->enLigne($m[2]).'</li>';
                continue;
            }

            if ($liste) {
                $html .= "</$liste>";
                $liste = null;
            }
            $html .= '' === $ligne ? '' : '<p>'.$this->enLigne($ligne).'</p>';
        }

        return $html.($liste ? "</$liste>" : '');
    }

    private function enLigne(string $texte): string
    {
        $texte = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $texte);

        return preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/u', '<em>$1</em>', $texte);
    }
}
