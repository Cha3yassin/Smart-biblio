<?php

namespace App\Repository;

use App\Dto\LivreRecherche;
use App\Entity\Auteur;
use App\Entity\Livre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Livre>
 */
class LivreRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Livre::class);
    }

    // ==================================================================
    // Exercice 2 : constructeur de requêtes (QueryBuilder)
    // ==================================================================

    /**
     * 1) Livres dont le prix est supérieur à $x
     *
     * @return Livre[]
     */
    public function findByPrixSup(float $x): array
    {
        return $this->createQueryBuilder('l')
            ->andWhere('l.prix > :x')
            ->setParameter('x', $x)
            ->getQuery()
            ->getResult()
        ;
    }

    /**
     * 2) Prix > $x et nombre de pages < $y
     *
     * @return Livre[]
     */
    public function findByPrixPages(float $x, int $y): array
    {
        return $this->createQueryBuilder('l')
            ->andWhere('l.prix > :x')
            ->andWhere('l.nbPages < :y')
            ->setParameter('x', $x)
            ->setParameter('y', $y)
            ->getQuery()
            ->getResult()
        ;
    }

    /**
     * 3) Les dix premiers livres : prix > $x et pages < $y
     *
     * @return Livre[]
     */
    public function findByPrixPages10(float $x, int $y): array
    {
        return $this->createQueryBuilder('l')
            ->andWhere('l.prix > :x')
            ->andWhere('l.nbPages < :y')
            ->setParameter('x', $x)
            ->setParameter('y', $y)
            ->setMaxResults(10)
            ->getQuery()
            ->getResult()
        ;
    }

    /**
     * 4) et 6) Prix > $x et pages < $y, triés par prix décroissant
     * (les questions 4 et 6 de l'énoncé sont identiques)
     *
     * @return Livre[]
     */
    public function findByPrixPagesTrie(float $x, int $y): array
    {
        return $this->createQueryBuilder('l')
            ->andWhere('l.prix > :x')
            ->andWhere('l.nbPages < :y')
            ->setParameter('x', $x)
            ->setParameter('y', $y)
            ->orderBy('l.prix', 'DESC')
            ->getQuery()
            ->getResult()
        ;
    }

    /**
     * 5) Les dix premiers : prix > $x et pages < $y, triés par prix décroissant
     *
     * @return Livre[]
     */
    public function findByPrixPages10Trie(float $x, int $y): array
    {
        return $this->createQueryBuilder('l')
            ->andWhere('l.prix > :x')
            ->andWhere('l.nbPages < :y')
            ->setParameter('x', $x)
            ->setParameter('y', $y)
            ->orderBy('l.prix', 'DESC')
            ->setMaxResults(10)
            ->getQuery()
            ->getResult()
        ;
    }

    /**
     * 7) Prix > $x, pages < $y, écrits par Fabien Potencier, triés par prix décroissant
     *
     * @return Livre[]
     */
    public function findByPrixPagesAuteurTrie(float $x, int $y): array
    {
        return $this->createQueryBuilder('l')
            ->join('l.auteurs', 'a')
            ->andWhere('l.prix > :x')
            ->andWhere('l.nbPages < :y')
            ->andWhere('a.prenom = :prenom')
            ->andWhere('a.nom = :nom')
            ->setParameter('x', $x)
            ->setParameter('y', $y)
            ->setParameter('prenom', 'Fabien')
            ->setParameter('nom', 'Potencier')
            ->orderBy('l.prix', 'DESC')
            ->getQuery()
            ->getResult()
        ;
    }

    // ==================================================================
    // Exercice 3 : mêmes requêtes en DQL
    // ==================================================================

    /**
     * 1) DQL : prix > $x
     *
     * @return Livre[]
     */
    public function findByPrixSupDql(float $x): array
    {
        return $this->getEntityManager()
            ->createQuery('SELECT l FROM App\Entity\Livre l WHERE l.prix > :x')
            ->setParameter('x', $x)
            ->getResult()
        ;
    }

    /**
     * 2) DQL : prix > $x et pages < $y
     *
     * @return Livre[]
     */
    public function findByPrixPagesDql(float $x, int $y): array
    {
        return $this->getEntityManager()
            ->createQuery('SELECT l FROM App\Entity\Livre l WHERE l.prix > :x AND l.nbPages < :y')
            ->setParameter('x', $x)
            ->setParameter('y', $y)
            ->getResult()
        ;
    }

    /**
     * 3) DQL : les dix premiers (LIMIT n'existe pas en DQL → setMaxResults)
     *
     * @return Livre[]
     */
    public function findByPrixPages10Dql(float $x, int $y): array
    {
        return $this->getEntityManager()
            ->createQuery('SELECT l FROM App\Entity\Livre l WHERE l.prix > :x AND l.nbPages < :y')
            ->setParameter('x', $x)
            ->setParameter('y', $y)
            ->setMaxResults(10)
            ->getResult()
        ;
    }

    /**
     * 4) et 6) DQL : triés par prix décroissant
     *
     * @return Livre[]
     */
    public function findByPrixPagesTrieDql(float $x, int $y): array
    {
        return $this->getEntityManager()
            ->createQuery(
                'SELECT l FROM App\Entity\Livre l
                 WHERE l.prix > :x AND l.nbPages < :y
                 ORDER BY l.prix DESC'
            )
            ->setParameter('x', $x)
            ->setParameter('y', $y)
            ->getResult()
        ;
    }

    /**
     * 5) DQL : les dix premiers, triés par prix décroissant
     *
     * @return Livre[]
     */
    public function findByPrixPages10TrieDql(float $x, int $y): array
    {
        return $this->getEntityManager()
            ->createQuery(
                'SELECT l FROM App\Entity\Livre l
                 WHERE l.prix > :x AND l.nbPages < :y
                 ORDER BY l.prix DESC'
            )
            ->setParameter('x', $x)
            ->setParameter('y', $y)
            ->setMaxResults(10)
            ->getResult()
        ;
    }

    /**
     * 7) DQL : écrits par Fabien Potencier, triés par prix décroissant
     *
     * @return Livre[]
     */
    public function findByPrixPagesAuteurTrieDql(float $x, int $y): array
    {
        return $this->getEntityManager()
            ->createQuery(
                'SELECT l FROM App\Entity\Livre l
                 JOIN l.auteurs a
                 WHERE l.prix > :x AND l.nbPages < :y
                   AND a.prenom = :prenom AND a.nom = :nom
                 ORDER BY l.prix DESC'
            )
            ->setParameter('x', $x)
            ->setParameter('y', $y)
            ->setParameter('prenom', 'Fabien')
            ->setParameter('nom', 'Potencier')
            ->getResult()
        ;
    }

    /**
     * Recherche par titre (contient), nom/prénom d'auteur (contient) et catégorie.
     *
     * @return Livre[]
     */
    public function rechercher(LivreRecherche $criteres): array
    {
        $qb = $this->createQueryBuilder('l')
            ->leftJoin('l.categorie', 'c')->addSelect('c')
            ->orderBy('l.titre', 'ASC');

        if ($criteres->titre) {
            $qb->andWhere('LOWER(l.titre) LIKE LOWER(:titre)')
                ->setParameter('titre', '%'.addcslashes($criteres->titre, '%_').'%');
        }

        if ($criteres->auteur) {
            $sub = $this->getEntityManager()->createQueryBuilder()
                ->select('1')
                ->from(Auteur::class, 'a')
                ->join('a.livres', 'la')
                ->where('la = l')
                ->andWhere("LOWER(CONCAT(a.prenom, ' ', a.nom)) LIKE LOWER(:auteur)");
            $qb->andWhere($qb->expr()->exists($sub->getDQL()))
                ->setParameter('auteur', '%'.addcslashes($criteres->auteur, '%_').'%');
        }

        if ($criteres->categorie) {
            $qb->andWhere('c.id = :categorie')->setParameter('categorie', $criteres->categorie);
        }

        return $qb->getQuery()->getResult();
    }
}
