<?php

namespace App\Tests\Service;

use App\Entity\Editeur;
use App\Entity\Livre;
use App\Entity\User;
use App\Exception\EmpruntImpossibleException;
use App\Repository\EmpruntRepository;
use App\Service\EmpruntService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

class EmpruntServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private MockClock $clock;
    private EmpruntService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->clock = new MockClock('2026-03-01 10:00:00');
        // Max 2 emprunts par adhérent, 14 jours
        $this->service = new EmpruntService($this->em, self::getContainer()->get(EmpruntRepository::class), $this->clock, 2, 14);
    }

    public function testEmprunterCalculeLesDatesEtDecrementeLaDisponibilite(): void
    {
        $livre = $this->livre(2);
        $adherent = $this->adherent();

        $emprunt = $this->service->emprunter($livre, $adherent);

        self::assertNotNull($emprunt->getId());
        self::assertSame('2026-03-01', $emprunt->getDateEmprunt()->format('Y-m-d'));
        self::assertSame('2026-03-15', $emprunt->getDateRetourPrevue()->format('Y-m-d'));
        self::assertSame(1, $this->service->exemplairesDisponibles($livre));
    }

    public function testRefuseQuandPlusAucunExemplaire(): void
    {
        $livre = $this->livre(1);
        $this->service->emprunter($livre, $this->adherent());

        $this->expectException(EmpruntImpossibleException::class);
        $this->service->emprunter($livre, $this->adherent());
    }

    public function testRefuseAuDelaDeLaLimiteParAdherent(): void
    {
        $adherent = $this->adherent();
        $this->service->emprunter($this->livre(5), $adherent);
        $this->service->emprunter($this->livre(5), $adherent);

        $this->expectException(EmpruntImpossibleException::class);
        $this->expectExceptionMessageMatches('/maximum/');
        $this->service->emprunter($this->livre(5), $adherent);
    }

    public function testRetourLibereLExemplaireEtNePeutPasEtreFaitDeuxFois(): void
    {
        $livre = $this->livre(1);
        $emprunt = $this->service->emprunter($livre, $this->adherent());

        $this->clock->modify('+3 days');
        $this->service->retourner($emprunt);

        self::assertSame('2026-03-04', $emprunt->getDateRetourReelle()->format('Y-m-d'));
        self::assertTrue($this->service->estDisponible($livre));

        $this->expectException(EmpruntImpossibleException::class);
        $this->service->retourner($emprunt);
    }

    public function testEnRetardListeSeulementLesEmpruntsNonRendusEchus(): void
    {
        $retard = $this->service->emprunter($this->livre(1), $this->adherent());
        $rendu = $this->service->emprunter($this->livre(1), $this->adherent());
        $this->service->retourner($rendu);

        $this->clock->modify('+20 days');
        $ids = array_map(fn ($e) => $e->getId(), $this->service->enRetard());

        self::assertContains($retard->getId(), $ids);
        self::assertNotContains($rendu->getId(), $ids);
    }

    private function livre(int $exemplaires): Livre
    {
        $editeur = (new Editeur())->setNomEditeur('Éditeur test')->setPays('TN')->setAdresse('Tunis')->setTelephone('0');
        $livre = (new Livre())
            ->setTitre('Livre '.uniqid())
            ->setIsbn(substr(str_pad((string) random_int(0, PHP_INT_MAX), 13, '0'), 0, 13))
            ->setNbPages(100)
            ->setPrix(10)
            ->setNbExemplaires($exemplaires)
            ->setDateEdition(new \DateTime('2020-01-01'))
            ->setEditeur($editeur);
        $this->em->persist($editeur);
        $this->em->persist($livre);
        $this->em->flush();

        return $livre;
    }

    private function adherent(): User
    {
        $user = (new User())->setEmail(uniqid().'@test.local')->setNom('Test')->setPrenom('Adhérent')->setPassword('x');
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
