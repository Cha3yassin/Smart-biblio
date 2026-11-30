<?php

namespace App\Tests\Entity;

use App\Entity\Emprunt;
use App\Enum\StatutEmprunt;
use PHPUnit\Framework\TestCase;

/** Règles de calcul de l'emprunt : statut, retard, jours restants (sans base de données). */
class EmpruntTest extends TestCase
{
    private const AUJOURDHUI = '2026-11-20';

    private function emprunt(string $le, string $prevu, ?string $rendu = null): Emprunt
    {
        return (new Emprunt())
            ->setDateEmprunt(new \DateTimeImmutable($le))
            ->setDateRetourPrevue(new \DateTimeImmutable($prevu))
            ->setDateRetourReelle($rendu ? new \DateTimeImmutable($rendu) : null);
    }

    private function jour(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::AUJOURDHUI.' 15:30');
    }

    public function testEnCoursAvantEcheance(): void
    {
        $e = $this->emprunt('2026-11-10', '2026-11-25');

        self::assertSame(StatutEmprunt::EnCours, $e->getStatut($this->jour()));
        self::assertSame(0, $e->getJoursDeRetard($this->jour()));
        self::assertSame(5, $e->getJoursRestants($this->jour()));
    }

    public function testLeJourDeLEcheanceNestPasEnRetard(): void
    {
        $e = $this->emprunt('2026-11-05', self::AUJOURDHUI);

        self::assertSame(StatutEmprunt::EnCours, $e->getStatut($this->jour()));
        self::assertSame(0, $e->getJoursRestants($this->jour()));
    }

    public function testExempleDuCahierDesCharges(): void
    {
        // Emprunté le 1er novembre, à rendre le 16 : le 20, il a 4 jours de retard.
        $e = $this->emprunt('2026-11-01', '2026-11-16');

        self::assertSame(StatutEmprunt::EnRetard, $e->getStatut($this->jour()));
        self::assertSame(4, $e->getJoursDeRetard($this->jour()));
        self::assertSame(-4, $e->getJoursRestants($this->jour()));
    }

    public function testRenduATemps(): void
    {
        $e = $this->emprunt('2026-11-01', '2026-11-16', '2026-11-15');

        self::assertSame(StatutEmprunt::Rendu, $e->getStatut($this->jour()));
        self::assertSame(0, $e->getJoursDeRetard($this->jour()));
        self::assertNull($e->getJoursRestants($this->jour()));
    }

    public function testRenduEnRetardGardeLeRetardFige(): void
    {
        $e = $this->emprunt('2026-11-01', '2026-11-16', '2026-11-18');

        self::assertSame(StatutEmprunt::RenduEnRetard, $e->getStatut($this->jour()));
        self::assertSame(2, $e->getJoursDeRetard($this->jour()));
    }
}
