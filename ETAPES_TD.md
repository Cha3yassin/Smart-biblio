# TD – Interrogation de données (Doctrine : find, QueryBuilder, DQL)

Projet : `mon_projet` (Symfony 8.1, Doctrine ORM 3, MySQL `mon_projet`).

---

## Étape 0 – Préparer la base

1. Démarrer MySQL (XAMPP/WAMP) puis vérifier `DATABASE_URL` dans `.env`.
2. Créer la base si besoin :
   ```bash
   php bin/console doctrine:database:create --if-not-exists
   ```

## Étape 1 – Créer les entités du diagramme

Ordre conseillé : d'abord les entités sans relation, puis `Livre` avec les relations.

```bash
php bin/console make:entity Editeur
```
- `nomEditeur` string(100), `pays` string(50), `adresse` string(255), `telephone` string(20)

```bash
php bin/console make:entity Categorie
```
- `designation` string(100), `description` text (nullable)

```bash
php bin/console make:entity Auteur
```
- `prenom` string(50), `nom` string(50), `biographie` text (nullable)

```bash
php bin/console make:entity Livre
```
- `titre` string(255)
- `nbPages` integer
- `dateEdition` date (ou datetime, voir Q7)
- `nbExemplaires` integer
- `prix` float (ou decimal)
- `isbn` string(13) **unique** (voir Q6)
- `editeur` → **relation ManyToOne** vers `Editeur` (un livre a 1 éditeur, un éditeur a * livres)
- `categorie` → **relation ManyToOne** vers `Categorie`
- `auteurs` → **relation ManyToMany** vers `Auteur` (côté inverse : `livres` dans Auteur)

## Étape 2 – Migration

```bash
php bin/console make:migration
```

```bash
php bin/console doctrine:migrations:migrate
```

## Étape 3 – Insérer des données de test

Soit via phpMyAdmin, soit avec des fixtures :

```bash
composer require --dev orm-fixtures
```

```bash
php bin/console make:fixtures LivreFixtures
```

Créer quelques éditeurs, catégories, auteurs (dont **Richard Stallman** et **Fabien Potencier**) et des livres (dont un avec `nbPages = 300`, `prix = 70` et un avec l'ISBN `9783161484100`), puis :

```bash
php bin/console doctrine:fixtures:load
```

## Étape 4 – Créer un contrôleur de test

```bash
php bin/console make:controller LivreController
```

Injecter le repository dans les actions : `public function index(LivreRepository $livreRepository): Response`.

---

## Exercice 1 – findBy(), findOneBy(), findAll()

```php
// 1) Tous les livres
$livres = $livreRepository->findAll();

// 2) Livres de 300 pages
$livres = $livreRepository->findBy(['nbPages' => 300]);

// 3) 300 pages ET prix = 70 DT
$livres = $livreRepository->findBy(['nbPages' => 300, 'prix' => 70]);

// 4) Idem, triés par titre décroissant
$livres = $livreRepository->findBy(
    ['nbPages' => 300, 'prix' => 70],
    ['titre' => 'DESC']
);

// 5) Le livre avec l'ISBN 9783161484100 (un seul résultat)
$livre = $livreRepository->findOneBy(['isbn' => '9783161484100']);
```

### Questions 6 à 9 (réponses écrites, pas de page dans le contrôleur)

**Q6 – Quel type doit avoir l'attribut `isbn` ?**

`string` (en base : `VARCHAR(13)`), et non un entier :
- un ISBN est un **identifiant**, pas une quantité : on ne fait jamais de calcul dessus ;
- il peut **commencer par 0** (un entier perdrait ce zéro) ;
- l'ancien format ISBN-10 peut se terminer par **`X`**, et on l'écrit souvent avec des tirets ;
- 13 chiffres dépassent la valeur maximale d'un `int` 32 bits (2 147 483 647).

On le déclare aussi **unique**, car deux livres ne peuvent pas avoir le même ISBN :
```php
#[ORM\Column(length: 13, unique: true)]
private ?string $isbn = null;
```

**Q7 – Exemple de valeur de `dateEdition` si le type était `datetime`**

`2019-03-15 10:30:00` (format `AAAA-MM-JJ HH:MM:SS` : une date **et** une heure).
En PHP, on lui passe un objet `\DateTime` :
```php
$livre->setDateEdition(new \DateTime('2019-03-15 10:30:00'));
```
Avec le type `date` (celui utilisé dans le projet), seule la partie `2019-03-15` est enregistrée.

**Q8 – Code pour récupérer le `nomEditeur` du livre ayant l'ISBN 9783161484100**

On récupère le livre avec `findOneBy()`, puis on suit la relation `ManyToOne` vers l'éditeur :
```php
public function nomEditeurParIsbn(LivreRepository $livreRepository): Response
{
    $livre = $livreRepository->findOneBy(['isbn' => '9783161484100']);
    $nomEditeur = $livre->getEditeur()->getNomEditeur();
    // ...
}
```
Avec les données de test, le résultat est **Eyrolles**.

**Q9 – Code pour récupérer le `nomEditeur` du livre écrit par 'Richard Stallman'**

Le nom de l'auteur est dans l'entité `Auteur`, pas dans `Livre` : on cherche donc d'abord l'auteur, puis on parcourt ses livres (relation `ManyToMany`) et on lit l'éditeur de chacun :
```php
public function nomEditeurParAuteur(AuteurRepository $auteurRepository): Response
{
    $auteur = $auteurRepository->findOneBy(['prenom' => 'Richard', 'nom' => 'Stallman']);

    foreach ($auteur->getLivres() as $livre) {
        $nomEditeur = $livre->getEditeur()->getNomEditeur();
    }
    // ...
}
```
Avec les données de test : *Free Software, Free Society* → **GNU Press**.

> Un auteur peut avoir écrit plusieurs livres, d'où la boucle : on obtient un éditeur par livre.

---

## Exercice 2 – Méthodes du Repository avec le QueryBuilder

À écrire dans `src/Repository/LivreRepository.php` :

```php
/** 1) Prix > x */
public function findByPrixSup(float $x): array
{
    return $this->createQueryBuilder('l')
        ->where('l.prix > :x')
        ->setParameter('x', $x)
        ->getQuery()
        ->getResult();
}

/** 2) Prix > x ET nbPages < y */
public function findByPrixPages(float $x, int $y): array
{
    return $this->createQueryBuilder('l')
        ->where('l.prix > :x')
        ->andWhere('l.nbPages < :y')
        ->setParameter('x', $x)
        ->setParameter('y', $y)
        ->getQuery()
        ->getResult();
}

/** 3) Les 10 premiers */
public function findByPrixPages10(float $x, int $y): array
{
    return $this->createQueryBuilder('l')
        ->where('l.prix > :x')
        ->andWhere('l.nbPages < :y')
        ->setParameter('x', $x)
        ->setParameter('y', $y)
        ->setMaxResults(10)
        ->getQuery()
        ->getResult();
}

/** 4) et 6) Triés par prix décroissant (les questions 4 et 6 du TD sont identiques) */
public function findByPrixPagesTrie(float $x, int $y): array
{
    return $this->createQueryBuilder('l')
        ->where('l.prix > :x')
        ->andWhere('l.nbPages < :y')
        ->setParameter('x', $x)
        ->setParameter('y', $y)
        ->orderBy('l.prix', 'DESC')
        ->getQuery()
        ->getResult();
}

/** 5) Les 10 premiers, triés par prix décroissant */
public function findByPrixPages10Trie(float $x, int $y): array
{
    return $this->createQueryBuilder('l')
        ->where('l.prix > :x')
        ->andWhere('l.nbPages < :y')
        ->setParameter('x', $x)
        ->setParameter('y', $y)
        ->orderBy('l.prix', 'DESC')
        ->setMaxResults(10)
        ->getQuery()
        ->getResult();
}

/** 7) Écrits par Fabien Potencier (jointure ManyToMany) */
public function findByPrixPagesAuteurTrie(float $x, int $y): array
{
    return $this->createQueryBuilder('l')
        ->join('l.auteurs', 'a')
        ->where('l.prix > :x')
        ->andWhere('l.nbPages < :y')
        ->andWhere('a.prenom = :prenom')
        ->andWhere('a.nom = :nom')
        ->setParameter('x', $x)
        ->setParameter('y', $y)
        ->setParameter('prenom', 'Fabien')
        ->setParameter('nom', 'Potencier')
        ->orderBy('l.prix', 'DESC')
        ->getQuery()
        ->getResult();
}
```

---

## Exercice 3 – Mêmes méthodes en DQL

On écrit la requête en texte avec `createQuery()`. Le DQL travaille sur les **entités et leurs propriétés**, pas sur les tables. Pour ne pas écraser les méthodes de l'exercice 2, on suffixe les noms par `Dql`.

```php
/** 1) */
public function findByPrixSupDql(float $x): array
{
    return $this->getEntityManager()
        ->createQuery('SELECT l FROM App\Entity\Livre l WHERE l.prix > :x')
        ->setParameter('x', $x)
        ->getResult();
}

/** 2) */
public function findByPrixPagesDql(float $x, int $y): array
{
    return $this->getEntityManager()
        ->createQuery('SELECT l FROM App\Entity\Livre l WHERE l.prix > :x AND l.nbPages < :y')
        ->setParameters(['x' => $x, 'y' => $y])
        ->getResult();
}

/** 3) LIMIT n'existe pas en DQL → setMaxResults() */
public function findByPrixPages10Dql(float $x, int $y): array
{
    return $this->getEntityManager()
        ->createQuery('SELECT l FROM App\Entity\Livre l WHERE l.prix > :x AND l.nbPages < :y')
        ->setParameters(['x' => $x, 'y' => $y])
        ->setMaxResults(10)
        ->getResult();
}

/** 4) et 6) */
public function findByPrixPagesTrieDql(float $x, int $y): array
{
    return $this->getEntityManager()
        ->createQuery('SELECT l FROM App\Entity\Livre l
                       WHERE l.prix > :x AND l.nbPages < :y
                       ORDER BY l.prix DESC')
        ->setParameters(['x' => $x, 'y' => $y])
        ->getResult();
}

/** 5) */
public function findByPrixPages10TrieDql(float $x, int $y): array
{
    return $this->getEntityManager()
        ->createQuery('SELECT l FROM App\Entity\Livre l
                       WHERE l.prix > :x AND l.nbPages < :y
                       ORDER BY l.prix DESC')
        ->setParameters(['x' => $x, 'y' => $y])
        ->setMaxResults(10)
        ->getResult();
}

/** 7) */
public function findByPrixPagesAuteurTrieDql(float $x, int $y): array
{
    return $this->getEntityManager()
        ->createQuery('SELECT l FROM App\Entity\Livre l
                       JOIN l.auteurs a
                       WHERE l.prix > :x AND l.nbPages < :y
                         AND a.prenom = :prenom AND a.nom = :nom
                       ORDER BY l.prix DESC')
        ->setParameters([
            'x' => $x, 'y' => $y,
            'prenom' => 'Fabien', 'nom' => 'Potencier',
        ])
        ->getResult();
}
```

> Doctrine ORM 3 : si `setParameters([...])` provoque une erreur de type, enchaîner plusieurs `->setParameter('x', $x)` à la place.

**Bonus Exercice 1 Q8 en DQL** (une seule requête au lieu de deux) :
```sql
SELECT e.nomEditeur FROM App\Entity\Livre l JOIN l.editeur e WHERE l.isbn = :isbn
```

---

## Étape finale – Lancer le projet `td/`

`td/` est un projet Symfony autonome, indépendant de `mon_projet`, avec sa propre base MySQL **`td_livres`** (voir `DATABASE_URL` dans `td/.env`). La base est déjà créée, migrée et remplie avec les données de test.

| Fichier | Rôle |
|---|---|
| `src/Entity/` | `Livre`, `Editeur`, `Categorie`, `Auteur` |
| `src/Repository/LivreRepository.php` | Exercice 2 (QueryBuilder) et Exercice 3 (méthodes `...Dql`) |
| `src/Controller/LivreController.php` | Exercice 1 (Q1 à Q5) + pages de test des exercices 2 et 3 |
| `src/DataFixtures/LivreFixtures.php` | Données de test (16 livres, dont Stallman et Potencier) |
| `templates/livre/` | Affichage des résultats |
| `migrations/Version20261029100000.php` | Création des tables |

1. Démarrer MySQL.
2. Lancer le serveur **depuis le dossier `td`** :
   ```bash
   cd C:/Users/Lenovo/Desktop/dsir2/Projphp/td
   symfony server:start
   ```
3. Ouvrir l'adresse affichée **suivie de `/livre`** (ex. `http://127.0.0.1:8000/livre`) : une page par question de l'exercice 1 (Q1 à Q5), puis `/livre/ex2` et `/livre/ex3`. La page `/` n'a pas de route : l'erreur 404 y est normale.

Pour repartir de zéro (recréer la base et les données) :
```bash
php bin/console doctrine:database:drop --force
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n
```

### Résultats attendus avec les données de test (x = 50 DT, y = 400 pages)

| Question | Résultat |
|---|---|
| Ex1 Q1 | 16 livres |
| Ex1 Q2 | 4 livres de 300 pages |
| Ex1 Q3 | 3 livres (300 pages, 70 DT) |
| Ex1 Q4 | Symfony : le guide complet → PHP 8 avancé → Doctrine ORM en pratique |
| Ex1 Q5 | Symfony : le guide complet |
| Ex2/Ex3 Q2 et Q4 | 13 livres (Q4 triés du plus cher au moins cher) |
| Ex2/Ex3 Q3 et Q5 | 10 livres (limite `setMaxResults(10)`) |
| Ex2/Ex3 Q7 | Symfony : The Fast Track (85) puis Symfony : le guide complet (70) |

Les exercices 2 et 3 doivent afficher exactement les mêmes livres : seule la façon d'écrire la requête change.
