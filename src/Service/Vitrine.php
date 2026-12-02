<?php

namespace App\Service;

use App\Entity\Livre;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Les données de la page d'accueil (la « vitrine ») : uniquement les vrais chiffres et les vrais livres
 * du catalogue. Aucune actualité ni aucun événement inventé.
 */
class Vitrine
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** @return array{livres: int, exemplaires: int, categories: int, auteurs: int, disponibles: int} */
    public function chiffres(): array
    {
        $livres = $this->em->createQuery('SELECT COUNT(l.id) AS n, COALESCE(SUM(l.nbExemplaires), 0) AS ex FROM App\Entity\Livre l')->getSingleResult();
        $empruntes = (int) $this->em->createQuery('SELECT COUNT(e.id) FROM App\Entity\Emprunt e WHERE e.dateRetourReelle IS NULL')->getSingleScalarResult();

        return [
            'livres' => (int) $livres['n'],
            'exemplaires' => (int) $livres['ex'],
            'categories' => (int) $this->em->createQuery('SELECT COUNT(c.id) FROM App\Entity\Categorie c')->getSingleScalarResult(),
            'auteurs' => (int) $this->em->createQuery('SELECT COUNT(a.id) FROM App\Entity\Auteur a')->getSingleScalarResult(),
            'disponibles' => max(0, (int) $livres['ex'] - $empruntes),
        ];
    }

    /** @return Livre[] les derniers livres ajoutés au catalogue */
    public function nouveautes(int $nombre = 8): array
    {
        return $this->em->createQuery('SELECT l, c FROM App\Entity\Livre l LEFT JOIN l.categorie c ORDER BY l.id DESC')
            ->setMaxResults($nombre)->getResult();
    }

    /** @return list<array{livre: Livre, emprunts: int}> les livres les plus empruntés (tous les emprunts, rendus compris) */
    public function plusEmpruntes(int $nombre = 8): array
    {
        $lignes = $this->em->createQuery(
            'SELECT l AS livre, COUNT(e.id) AS emprunts FROM App\Entity\Livre l JOIN l.emprunts e GROUP BY l.id ORDER BY emprunts DESC, l.titre ASC'
        )->setMaxResults($nombre)->getResult();

        return array_map(fn (array $l) => ['livre' => $l['livre'], 'emprunts' => (int) $l['emprunts']], $lignes);
    }

    /**
     * Les rayons : chaque catégorie, son nombre de livres et quelques titres pour la montrer.
     *
     * @return list<array{id: int, nom: string, livres: int, apercu: Livre[]}>
     */
    public function rayons(int $apercu = 3): array
    {
        $lignes = $this->em->createQuery(
            'SELECT c.id, c.designation AS nom, COUNT(l.id) AS livres FROM App\Entity\Categorie c LEFT JOIN c.livres l GROUP BY c.id ORDER BY livres DESC, c.designation ASC'
        )->getArrayResult();

        $rayons = [];
        foreach ($lignes as $l) {
            $rayons[] = [
                'id' => (int) $l['id'],
                'nom' => $l['nom'],
                'livres' => (int) $l['livres'],
                'apercu' => $this->em->createQuery('SELECT l FROM App\Entity\Livre l WHERE l.categorie = :c ORDER BY l.id DESC')
                    ->setParameter('c', $l['id'])->setMaxResults($apercu)->getResult(),
            ];
        }

        return $rayons;
    }

    /** @return array{nom: string, livres: int}|null l'auteur qui a le plus de livres au catalogue */
    public function auteurALaUne(): ?array
    {
        $ligne = $this->em->createQuery(
            'SELECT a.prenom, a.nom, COUNT(l.id) AS livres FROM App\Entity\Auteur a JOIN a.livres l GROUP BY a.id ORDER BY livres DESC, a.nom ASC'
        )->setMaxResults(1)->getOneOrNullResult();

        return $ligne ? ['nom' => trim($ligne['prenom'].' '.$ligne['nom']), 'livres' => (int) $ligne['livres']] : null;
    }
}
