<?php

namespace App\Tests\Repository;

use App\Entity\Editeur;
use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\User;
use App\Repository\EmpruntRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class EmpruntRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private EmpruntRepository $repo;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->repo = self::getContainer()->get(EmpruntRepository::class);
    }

    public function testDureeDEmpruntConfigureeA15Jours(): void
    {
        self::assertSame(15, self::getContainer()->getParameter('app.emprunt.duree_jours'));
    }

    public function testEcheancesProchesNeGardeQueLesEmpruntsEnCoursDansLaFenetre(): void
    {
        // Une date lointaine pour ne pas croiser les données des autres tests.
        $aujourdhui = new \DateTimeImmutable('2031-06-10');
        $adherent = $this->adherent();

        $dansDeuxJours = $this->emprunt($adherent, '2031-05-28', '2031-06-12');
        $aujourdhuiMeme = $this->emprunt($adherent, '2031-05-26', '2031-06-10');
        $tropLoin = $this->emprunt($adherent, '2031-06-05', '2031-06-20');
        $dejaRendu = $this->emprunt($adherent, '2031-05-28', '2031-06-11', '2031-06-01');
        $enRetard = $this->emprunt($adherent, '2031-05-20', '2031-06-04');

        $ids = array_map(fn (Emprunt $e) => $e->getId(), $this->repo->findEcheancesProches($aujourdhui, 2));

        self::assertContains($dansDeuxJours->getId(), $ids);
        self::assertContains($aujourdhuiMeme->getId(), $ids);
        self::assertNotContains($tropLoin->getId(), $ids);
        self::assertNotContains($dejaRendu->getId(), $ids);
        self::assertNotContains($enRetard->getId(), $ids);
    }

    public function testHistoriqueAdherentDuPlusRecentAuPlusAncien(): void
    {
        $adherent = $this->adherent();
        $ancien = $this->emprunt($adherent, '2031-01-01', '2031-01-16', '2031-01-10');
        $recent = $this->emprunt($adherent, '2031-03-01', '2031-03-16');
        $this->emprunt($this->adherent(), '2031-02-01', '2031-02-16'); // autre adhérent

        $historique = $this->repo->findHistoriqueAdherent($adherent);

        self::assertSame([$recent->getId(), $ancien->getId()], array_map(fn (Emprunt $e) => $e->getId(), $historique));
    }

    private function adherent(): User
    {
        $u = (new User())->setEmail(uniqid('h', true).'@test.local')->setNom('Test')->setPrenom('Repo')->setPassword('x');
        $this->em->persist($u);

        return $u;
    }

    private function emprunt(User $adherent, string $le, string $prevu, ?string $rendu = null): Emprunt
    {
        $editeur = (new Editeur())->setNomEditeur('Ed')->setPays('TN')->setAdresse('Tunis')->setTelephone('0');
        $livre = (new Livre())->setTitre('Livre '.uniqid())->setIsbn(substr(str_pad((string) random_int(0, PHP_INT_MAX), 13, '0'), 0, 13))
            ->setNbPages(10)->setPrix(1)->setNbExemplaires(3)->setDateEdition(new \DateTime('2020-01-01'))->setEditeur($editeur);
        $e = (new Emprunt())->setLivre($livre)->setAdherent($adherent)
            ->setDateEmprunt(new \DateTimeImmutable($le))->setDateRetourPrevue(new \DateTimeImmutable($prevu))
            ->setDateRetourReelle($rendu ? new \DateTimeImmutable($rendu) : null);
        $this->em->persist($editeur);
        $this->em->persist($livre);
        $this->em->persist($e);
        $this->em->flush();

        return $e;
    }
}
