<?php

namespace App\DataFixtures;

use App\Entity\Auteur;
use App\Entity\Categorie;
use App\Entity\Editeur;
use App\Entity\Livre;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class LivreFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        $eyrolles = $this->editeur($manager, 'Eyrolles', 'France', '61 bd Saint-Germain, Paris', '+33 1 44 41 11 11');
        $dunod = $this->editeur($manager, 'Dunod', 'France', '11 rue Paul Bert, Malakoff', '+33 1 41 23 66 00');
        $gnuPress = $this->editeur($manager, 'GNU Press', 'USA', '51 Franklin Street, Boston', '+1 617 542 5942');
        $cpu = $this->editeur($manager, 'Centre de Publication Universitaire', 'Tunisie', 'Campus universitaire, Tunis', '+216 71 000 000');

        $web = $this->categorie($manager, 'Développement web', 'PHP, Symfony, frameworks web');
        $libre = $this->categorie($manager, 'Logiciel libre', 'Philosophie et histoire du logiciel libre');
        $bd = $this->categorie($manager, 'Bases de données', null);

        $potencier = $this->auteur($manager, 'Fabien', 'Potencier', 'Créateur du framework Symfony.');
        $stallman = $this->auteur($manager, 'Richard', 'Stallman', 'Fondateur du projet GNU et de la FSF.');
        $charfi = $this->auteur($manager, 'Faiez', 'Charfi', null);

        // Livres choisis pour que chaque question de l'exercice 1 ait un résultat
        $this->livre($manager, 'Symfony : le guide complet', 300, '2019-03-15', 12, 70, '9783161484100', $eyrolles, $web, [$potencier]);
        $this->livre($manager, 'Doctrine ORM en pratique', 300, '2018-06-01', 5, 70, '9782100000001', $dunod, $bd, [$charfi]);
        $this->livre($manager, 'PHP 8 avancé', 300, '2021-01-10', 8, 70, '9782212000002', $eyrolles, $web, [$charfi]);
        $this->livre($manager, 'Apprendre MySQL', 300, '2017-09-20', 3, 45, '9782100000003', $dunod, $bd, []);
        $this->livre($manager, 'Free Software, Free Society', 224, '2002-10-01', 4, 55, '9781882114986', $gnuPress, $libre, [$stallman]);
        $this->livre($manager, 'Symfony : The Fast Track', 380, '2020-11-05', 10, 85, '9782212000004', $eyrolles, $web, [$potencier]);
        $this->livre($manager, 'Symfony 7 en production', 450, '2024-02-12', 6, 95, '9782212000005', $eyrolles, $web, [$potencier]);
        $this->livre($manager, 'Les composants Symfony', 250, '2022-05-30', 7, 40, '9782212000006', $eyrolles, $web, [$potencier]);

        // Livres supplémentaires pour voir l'effet de setMaxResults(10)
        for ($i = 1; $i <= 8; ++$i) {
            $this->livre($manager, "Livre de test $i", 100 + $i * 30, '2023-01-0'.min($i, 9), $i, 50 + $i * 5, sprintf('97899000000%02d', $i), $cpu, $web, []);
        }

        $manager->flush();
    }

    private function editeur(ObjectManager $manager, string $nom, string $pays, string $adresse, string $telephone): Editeur
    {
        $editeur = (new Editeur())
            ->setNomEditeur($nom)
            ->setPays($pays)
            ->setAdresse($adresse)
            ->setTelephone($telephone);
        $manager->persist($editeur);

        return $editeur;
    }

    private function categorie(ObjectManager $manager, string $designation, ?string $description): Categorie
    {
        $categorie = (new Categorie())
            ->setDesignation($designation)
            ->setDescription($description);
        $manager->persist($categorie);

        return $categorie;
    }

    private function auteur(ObjectManager $manager, string $prenom, string $nom, ?string $biographie): Auteur
    {
        $auteur = (new Auteur())
            ->setPrenom($prenom)
            ->setNom($nom)
            ->setBiographie($biographie);
        $manager->persist($auteur);

        return $auteur;
    }

    /**
     * @param Auteur[] $auteurs
     */
    private function livre(ObjectManager $manager, string $titre, int $nbPages, string $dateEdition, int $nbExemplaires, float $prix, string $isbn, Editeur $editeur, Categorie $categorie, array $auteurs): void
    {
        $livre = (new Livre())
            ->setTitre($titre)
            ->setNbPages($nbPages)
            ->setDateEdition(new \DateTime($dateEdition))
            ->setNbExemplaires($nbExemplaires)
            ->setPrix($prix)
            ->setIsbn($isbn)
            ->setEditeur($editeur)
            ->setCategorie($categorie);

        foreach ($auteurs as $auteur) {
            $auteur->addLivre($livre);
        }

        $manager->persist($livre);
    }
}
