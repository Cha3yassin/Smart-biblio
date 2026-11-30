<?php

namespace App\Tests\Twig;

use App\Twig\ChatFormatter;
use PHPUnit\Framework\TestCase;

class ChatFormatterTest extends TestCase
{
    private function f(string $texte): string
    {
        return (new ChatFormatter())->format($texte);
    }

    public function testGrasItaliqueEtParagraphes(): void
    {
        self::assertSame(
            '<p>Le livre <em>Apprendre MySQL</em> est <strong>disponible</strong>.</p><p>Bonne lecture !</p>',
            $this->f("Le livre *Apprendre MySQL* est **disponible**.\n\nBonne lecture !"),
        );
    }

    public function testListes(): void
    {
        self::assertSame(
            '<p>Vos emprunts :</p><ul><li>PHP 8 avancé</li><li>Apprendre MySQL</li></ul>',
            $this->f("Vos emprunts :\n- PHP 8 avancé\n- Apprendre MySQL"),
        );
        self::assertSame('<ol><li>Un</li><li>Deux</li></ol>', $this->f("1. Un\n2. Deux"));
    }

    public function testLeHtmlDuModeleEstToujoursEchappe(): void
    {
        $html = $this->f('<script>alert(1)</script> et **<img src=x onerror=alert(1)>**');

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testUnAsteriqueIsoleNestPasDeLItalique(): void
    {
        self::assertSame('<p>3 * 4 = 12</p>', $this->f('3 * 4 = 12'));
    }
}
