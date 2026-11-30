<?php

namespace App\DataFixtures;

use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\User;
use App\Enum\CanalNotification;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Comptes de test (mot de passe identique pour tous : "password") :
 *  - admin@biblio.test   → bibliothécaire (ROLE_ADMIN)
 *  - sami@biblio.test, lina@biblio.test, omar@biblio.test → adhérents (ROLE_USER)
 */
class UserFixtures extends Fixture implements DependentFixtureInterface
{
    public const MOT_DE_PASSE = 'password';

    public function __construct(private UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $this->user($manager, 'admin@biblio.test', 'Admin', 'Bibliothèque', ['ROLE_ADMIN']);
        $sami = $this->user($manager, 'sami@biblio.test', 'Sami', 'Ben Ali')->setWhatsapp('+21650000001')->setConsentementRelances(true)->setCanalPrefere(CanalNotification::WhatsApp);
        $lina = $this->user($manager, 'lina@biblio.test', 'Lina', 'Trabelsi')->setTelephone('+216 50 000 002')->setConsentementRelances(true)->setCanalPrefere(CanalNotification::Email);
        // Omar n'a pas donné son consentement : l'agent ne devra jamais le relancer automatiquement.
        $omar = $this->user($manager, 'omar@biblio.test', 'Omar', 'Jaziri')->setWhatsapp('+21650000003');

        $livres = $manager->getRepository(Livre::class)->findBy([], ['id' => 'ASC'], 6);
        $j = fn (string $modif) => new \DateTimeImmutable('today '.$modif);

        // En cours, dans les temps
        $this->emprunt($manager, $livres[0], $sami, $j('-5 days'), $j('+9 days'));
        $this->emprunt($manager, $livres[1], $lina, $j('-2 days'), $j('+12 days'));
        // En retard
        $this->emprunt($manager, $livres[2], $omar, $j('-30 days'), $j('-16 days'));
        $this->emprunt($manager, $livres[3], $sami, $j('-20 days'), $j('-6 days'));
        // Rendus (historique sur plusieurs mois pour le graphique)
        $this->emprunt($manager, $livres[4], $lina, $j('-95 days'), $j('-81 days'), $j('-85 days'));
        $this->emprunt($manager, $livres[5], $omar, $j('-60 days'), $j('-46 days'), $j('-50 days'));
        $this->emprunt($manager, $livres[0], $lina, $j('-40 days'), $j('-26 days'), $j('-28 days'));

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [LivreFixtures::class];
    }

    /** @param string[] $roles */
    private function user(ObjectManager $manager, string $email, string $prenom, string $nom, array $roles = []): User
    {
        $user = (new User())->setEmail($email)->setPrenom($prenom)->setNom($nom)->setRoles($roles);
        $user->setPassword($this->hasher->hashPassword($user, self::MOT_DE_PASSE));
        $manager->persist($user);

        return $user;
    }

    private function emprunt(ObjectManager $manager, Livre $livre, User $adherent, \DateTimeImmutable $le, \DateTimeImmutable $prevu, ?\DateTimeImmutable $rendu = null): void
    {
        $manager->persist((new Emprunt())
            ->setLivre($livre)->setAdherent($adherent)
            ->setDateEmprunt($le)->setDateRetourPrevue($prevu)->setDateRetourReelle($rendu));
    }
}
