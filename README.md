# Smart Library

Application web de **gestion de bibliothèque universitaire**, développée avec **Symfony 8.1**.
Elle gère le catalogue, les adhérents et les emprunts, et intègre deux fonctions d'intelligence artificielle :

- un **agent de relance autonome** qui surveille les emprunts, décide qui relancer et rédige les messages ;
- un **assistant conversationnel** qui répond aux adhérents sur leurs emprunts et sur le catalogue.

L'IA passe par [OpenRouter](https://openrouter.ai) : une seule clé d'API donne accès à de nombreux modèles.

---

## Sommaire

1. [Fonctionnalités](#1-fonctionnalités)
2. [Technologies](#2-technologies)
3. [Installation](#3-installation)
4. [Démarrer le projet](#4-démarrer-le-projet)
5. [Comptes et rôles](#5-comptes-et-rôles)
6. [Utilisation](#6-utilisation)
7. [L'agent de relance](#7-lagent-de-relance)
8. [L'assistant](#8-lassistant)
9. [Règles métier](#9-règles-métier)
10. [Architecture du code](#10-architecture-du-code)
11. [Interface](#11-interface)
12. [Commandes utiles](#12-commandes-utiles)
13. [Configuration](#13-configuration)
14. [Tests](#14-tests)
15. [Sécurité et données personnelles](#15-sécurité-et-données-personnelles)
16. [Dépannage](#16-dépannage)

---

## 1. Fonctionnalités

| Domaine | Ce que fait l'application |
|---|---|
| **Catalogue** | Livres, auteurs, catégories et éditeurs (CRUD complet). Livres présentés en cartes avec une couverture générée à partir des vraies données. Recherche par titre, auteur ou catégorie. Disponibilité de chaque livre (« étagère » : un dos de livre par exemplaire). |
| **Adhérents** | Comptes lecteurs, coordonnées, consentement aux relances, canal préféré, historique complet des emprunts. |
| **Emprunts** | Emprunt de 15 jours, 3 emprunts au maximum par adhérent, retour en un clic, statut calculé (en cours, en retard, rendu, rendu en retard). |
| **Tableau de bord** | Chiffres clés, échéances proches, retards, graphiques, prochaine tournée de l'agent et dernière décision. |
| **Agent de relance** | Tournée automatique une fois par jour, à 8 h (ou lancement manuel) : il repère les retards et les échéances proches, raisonne avec l'IA, fait valider chaque décision par des règles PHP, planifie des suivis et garde une mémoire par adhérent. |
| **Assistant** | Chat pour l'adhérent connecté : « Qu'est-ce que je dois rendre ? », « Ce livre est-il disponible ? ». Discussions séparées avec historique, comme un chat d'IA classique. Lecture seule, limité à ses propres données. |
| **Sécurité** | Connexion, inscription, rôles `ROLE_USER` (adhérent) et `ROLE_ADMIN` (bibliothécaire), protection CSRF. |

---

## 2. Technologies

| Partie | Outils |
|---|---|
| Langage et framework | PHP 8.4, Symfony 8.1 |
| Données | Doctrine ORM 3, MySQL 8, migrations Doctrine |
| Affichage | Twig, Bootstrap 5.3, Bootstrap Icons, police Inter |
| Front-end | AssetMapper et importmap (**aucun Node.js nécessaire**), Turbo, Stimulus |
| Tâches de fond | Messenger (file d'attente en base), Scheduler (tournées automatiques), Lock (une seule exécution à la fois) |
| IA | HttpClient vers OpenRouter (API au format OpenAI), modèle par défaut `openai/gpt-4o-mini` |
| Tests | PHPUnit 13 (`WebTestCase`, `KernelTestCase`), faux modèle d'IA, `MockClock` |

---

## 3. Installation

### 3.1 Prérequis

- **PHP 8.4** ou plus, avec les extensions `pdo_mysql`, `intl`, `mbstring`
- **Composer**
- **MySQL 8** (par exemple avec Laragon ou XAMPP)
- [Symfony CLI](https://symfony.com/download) (recommandé, pour `symfony serve`)
- Une **clé OpenRouter** ([openrouter.ai/keys](https://openrouter.ai/keys)) avec un peu de crédit, et une connexion Internet

### 3.2 Récupérer les dépendances

```bash
composer install
```

Les fichiers front-end (Bootstrap, Bootstrap Icons, Inter, Turbo, Stimulus) sont déjà dans `assets/vendor/`.
S'ils manquent :

```bash
php bin/console importmap:install
```

### 3.3 Configuration locale

Créer un fichier **`.env.local`** à la racine (il n'est jamais commité) :

```dotenv
APP_SECRET=une_longue_chaine_aleatoire
DATABASE_URL="mysql://root:@127.0.0.1:3306/td_livres?serverVersion=8.0.32&charset=utf8mb4"
OPENROUTER_API_KEY=sk-or-...
```

> La clé d'API est **secrète** : elle va uniquement dans `.env.local`, jamais dans `.env` (qui est versionné),
> ni dans une capture d'écran ou un message.

### 3.4 Base de données

```bash
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate
```

Ensuite, au choix :

- **Données de démonstration** (livres, auteurs, adhérents, emprunts). **Attention : cela vide la base.**
  ```bash
  php bin/console doctrine:fixtures:load
  ```
- **Base vide**, avec seulement le compte du bibliothécaire :
  ```bash
  php bin/console app:create-admin admin@exemple.tn "MotDePasse" Prénom Nom
  ```

### 3.5 Vérifier l'IA

```bash
php bin/console app:ai:check
```

La commande vérifie trois choses : le service répond et le modèle existe, le modèle répond en français, et
il sait répondre en JSON structuré (ce dont l'agent a besoin).

---

## 4. Démarrer le projet

À chaque fois que vous voulez utiliser l'application :

1. **Démarrer MySQL** (Laragon : *Start All*, ou XAMPP : *Start* sur MySQL).
2. **Démarrer le serveur web**, dans le dossier du projet :
   ```bash
   symfony serve -d
   ```
3. **Démarrer le worker**, dans un second terminal **laissé ouvert** :
   ```bash
   php bin/console messenger:consume async scheduler_default -vv
   ```
4. Ouvrir **http://127.0.0.1:8000** et se connecter.

Le worker exécute l'agent : le bouton « Lancer l'agent » et les tournées automatiques. Sans lui, l'agent reste
« en attente du worker ». L'assistant, lui, fonctionne sans worker.

Pour tout arrêter : `Ctrl+C` dans le terminal du worker, puis `symfony server:stop`, puis arrêter MySQL.

> **Important** : après un `php bin/console cache:clear` ou un changement de `.env.local`, il faut
> **redémarrer le worker**. Il garde l'ancienne configuration en mémoire.

---

## 5. Comptes et rôles

| Rôle | Ce qu'il peut faire |
|---|---|
| **Adhérent** (`ROLE_USER`) | Consulter le catalogue, voir ses emprunts (*Mes emprunts*), utiliser l'assistant. Il s'inscrit lui-même sur `/register`. |
| **Bibliothécaire** (`ROLE_ADMIN`) | Tout ce que fait l'adhérent, plus : gérer le catalogue, les adhérents et les emprunts, voir le tableau de bord et l'agent de relance. |

Avec les données de démonstration (`doctrine:fixtures:load`), le mot de passe de tous les comptes est `password` :

| Email | Rôle |
|---|---|
| `admin@biblio.test` | Bibliothécaire |
| `sami@biblio.test`, `lina@biblio.test`, `omar@biblio.test` | Adhérents |

Ces comptes sont décrits en tête de `src/DataFixtures/UserFixtures.php`. Ils ne servent qu'en local.

---

## 6. Utilisation

| Page | Adresse | Accès |
|---|---|---|
| Tableau de bord | `/` | Bibliothécaire (les autres visiteurs arrivent sur le catalogue) |
| Livres (recherche, cartes, fiche) | `/livre` | Tous, même sans compte (ajout et modification : bibliothécaire) |
| Auteurs, catégories, éditeurs | `/auteur`, `/categorie`, `/editeur` | Bibliothécaire |
| Adhérents et leur historique | `/adherent` | Bibliothécaire |
| Emprunts (nouvel emprunt, retour) | `/emprunt` | Bibliothécaire |
| Mes emprunts | `/mes-emprunts` | Adhérent connecté |
| Assistant | `/assistant` | Adhérent connecté |
| Agent de relance | `/agent` | Bibliothécaire |
| Catalogue des composants (développement) | `/_design` | Bibliothécaire |

**Enregistrer un emprunt** : *Emprunts → Nouvel emprunt*, choisir le livre et l'adhérent. La date de retour
est calculée automatiquement (15 jours). L'application refuse l'emprunt si le livre n'a plus d'exemplaire
disponible ou si l'adhérent a déjà 3 emprunts en cours.

**Enregistrer un retour** : dans la liste des emprunts, bouton *Retour*.

---

## 7. L'agent de relance

### 7.1 Les trois façons de le lancer

- **Automatiquement** : une fois par jour à 8 h (réglage `AGENT_CRON`), tant que le worker tourne. En simulation tant que `AGENT_SIMULATION_AUTO=1`.
- **Depuis la plateforme** : menu *Intelligence artificielle → Agent de relance*, bouton « Lancer l'agent ».
  La page se met à jour seule pendant l'exécution.
- **Depuis le terminal**, sans worker :
  ```bash
  php bin/console app:agent:run
  ```

Les trois modes ont les mêmes garde-fous :

- **une seule exécution à la fois** (verrou Symfony Lock) ;
- **une seule action par emprunt et par niveau de retard** (anti-doublon), et au moins 24 h entre deux relances ;
- **aucune relance sans le consentement** de l'adhérent ;
- **5 emprunts au maximum** traités par exécution, les cas les plus graves d'abord ;
- une exécution bloquée est marquée « abandonnée » (en attente depuis plus de 10 minutes, ou en cours depuis
  plus de 30 minutes).

### 7.2 Les niveaux de relance

| Niveau | Situation | Actions possibles |
|---|---|---|
| Rappel | Échéance dans 0 à 2 jours | relancer ou attendre |
| Retard 1 | 1 à 3 jours de retard | relancer ou attendre |
| Retard 2 | 4 à 6 jours de retard | relancer, attendre ou escalader |
| Escalade | 7 jours de retard ou plus | escalader (note pour le bibliothécaire) ou relancer |

- **Relancer** : un message est rédigé pour l'adhérent.
- **Attendre** : rien n'est envoyé ; l'agent planifie un **suivi** (dans 1 à 14 jours).
- **Escalader** : une note résume le cas pour le bibliothécaire, sur la page de l'agent.

### 7.3 Comment l'agent décide

```
observer (PHP) → évaluer les règles (PHP) → planifier (PHP) → se souvenir (mémoire MySQL)
  → raisonner (IA + outils) → valider (PHP) → exécuter → planifier un suivi → mémoriser
```

Le principe : **l'IA propose, les règles PHP décident de ce qui est permis.**

- PHP calcule les faits (dates, jours de retard, niveau) et la liste des actions autorisées.
- L'IA peut consulter des **outils** (historique de l'adhérent, relances précédentes, disponibilité d'un livre…),
  puis rend sa décision en **JSON structuré** : action, justification, message, fait à retenir.
- Le **validateur** contrôle tout : action autorisée, titre exact du livre, date exacte, aucune amende ni lien
  inventé. Un message douteux est remplacé par un modèle de message écrit en PHP.
- L'IA **n'écrit jamais en base** et n'exécute jamais de SQL.
- Si l'IA ne répond pas, la décision est prise par les règles PHP seules : l'agent ne s'arrête jamais.

Chaque exécution est journalisée sur la page de l'agent : déclencheur, durée, décisions, corrections du
validateur, suivis planifiés.

### 7.4 Mode simulation

Pour l'instant, l'agent fonctionne en **simulation** : il décide et rédige, mais **n'envoie aucun message**.
Les messages restent visibles dans le journal de l'agent.

### 7.5 Tester sans attendre 15 jours

Créer un emprunt antidaté pour un adhérent :

```bash
php bin/console app:demo:retard sami@biblio.test --jours=5
```

`--jours=5` crée un emprunt en retard de 5 jours ; `--jours=-1` crée un emprunt dont l'échéance est demain.
Lancer ensuite l'agent depuis la plateforme.

---

## 8. L'assistant

- Chaque ouverture de `/assistant` démarre une **nouvelle discussion**. Les discussions précédentes restent
  dans la colonne **Discussions** (Aujourd'hui, Hier, 7 derniers jours, Plus ancien) : un clic en rouvre une.
  Une discussion peut être supprimée (icône corbeille).
- **Entrée** envoie le message, **Maj + Entrée** va à la ligne. Des suggestions de questions sont proposées.
- Sous chaque réponse : l'heure, la durée et les **sources** consultées (Mes emprunts, Catalogue, Retards…).
- L'assistant ne voit que **les données de l'adhérent connecté** et le catalogue. Il est en **lecture seule** :
  pour emprunter, rendre ou prolonger un livre, il faut passer au comptoir.
- **20 questions par heure** au maximum par adhérent.
- Si l'IA est indisponible, une **réponse de secours** liste les emprunts en cours de l'adhérent.

---

## 9. Règles métier

| Règle | Valeur | Où la changer |
|---|---|---|
| Durée d'un emprunt | 15 jours | `config/services.yaml` : `app.emprunt.duree_jours` |
| Emprunts simultanés par adhérent | 3 | `config/services.yaml` : `app.emprunt.max_par_adherent` |
| Emprunts traités par exécution de l'agent | 5 | `config/services.yaml` : `app.agent.max_par_execution` |
| Fréquence des tournées automatiques | une fois par jour, à 8 h | `.env` / `.env.local` : `AGENT_CRON` |
| Délai minimum entre deux relances | 24 heures | `src/AI/Safety/ReglesRelance.php` |
| Questions à l'assistant | 20 par heure | `src/AI/Agent/AssistantConversationnel.php` |

Le **statut d'un emprunt** n'est pas stocké : il est calculé à partir des dates (`Emprunt::getStatut()`),
pour ne jamais être périmé.

---

## 10. Architecture du code

```
src/
├── AI/                  Intelligence artificielle (isolée du code métier)
│   ├── Llm/             Client OpenRouter, contrat LlmClientInterface, réponse, appels d'outils
│   ├── Agent/           Cycle de l'agent (AgentRunner), contexte, assistant conversationnel
│   ├── Reasoning/       Dialogue avec l'IA : analyse avec outils, puis décision en JSON
│   ├── Tools/           Outils que l'IA peut appeler (lecture seule, limités à l'adhérent traité)
│   ├── Planning/        Plan d'une exécution (cas les plus graves d'abord)
│   ├── Memory/          Mémoire persistante par adhérent (ni email, ni téléphone)
│   └── Safety/          Règles de relance et validation de chaque proposition
├── Command/             Commandes console (app:*)
├── Controller/          Contrôleurs minces : ils délèguent aux services
├── DataFixtures/        Données de démonstration
├── Dto/                 Objets de recherche et de formulaire
├── Entity/              Entités Doctrine
├── Enum/                Statut d'emprunt, niveaux de relance, actions de l'agent, canaux
├── Form/                Formulaires Symfony
├── Message/             Messages Messenger (lancer l'agent)
├── MessageHandler/      Traitement de ces messages par le worker
├── Repository/          Requêtes Doctrine
├── Security/            Authentification (AppAuthenticator)
├── Service/             Logique métier : emprunts, adhérents, statistiques
├── Twig/                Filtre d'affichage des réponses de l'assistant
└── Schedule.php         Planification des tournées automatiques
```

### Entités

| Entité | Rôle |
|---|---|
| `Livre`, `Auteur`, `Categorie`, `Editeur` | Le catalogue (un livre a plusieurs auteurs, une catégorie, un éditeur) |
| `User` | Adhérent ou bibliothécaire : identité, rôles, coordonnées, consentement aux relances |
| `Emprunt` | Un livre emprunté par un adhérent : dates d'emprunt, de retour prévu et de retour réel |
| `AgentRun` | Une exécution de l'agent et son journal |
| `AgentDecision` | La décision prise pour un emprunt : proposition de l'IA, action finale, message, corrections |
| `AgentSuivi` | Un suivi planifié (revoir un cas à une date donnée) |
| `AgentMemory` | Ce que l'agent retient d'un adhérent |
| `Conversation`, `ConversationMessage` | Les discussions de l'assistant et leurs messages |

### Outils de l'IA

| Outil | Utilisé par | Donne |
|---|---|---|
| `mes_emprunts` | Assistant | Les emprunts en cours de l'adhérent connecté |
| `emprunts_en_retard` | Assistant | Ses emprunts en retard |
| `rechercher_livre` | Assistant | Recherche dans le catalogue, avec disponibilité |
| `statistiques_catalogue` | Assistant | Nombre de livres, catégories |
| `historique_adherent`, `profil_adherent` | Agent | Historique et profil de l'adhérent traité |
| `relances_precedentes`, `jours_de_retard` | Agent | Relances déjà faites, calcul du retard |
| `disponibilite_livre` | Agent | Disponibilité d'un livre |
| `planifier_suivi` | Agent | Planifie un suivi dans 1 à 14 jours |

L'adhérent concerné est **fixé par l'application**, jamais par l'IA : même si le modèle demande les données
d'un autre adhérent, l'outil l'ignore.

---

## 11. Interface

Design « **Modern Library Glass** » sur **Bootstrap 5.3**, servi en local par AssetMapper.

| Fichier | Contenu |
|---|---|
| `assets/styles/design-system.css` | Palette, tokens (couleurs, rayons, espacements, typographie), variables Bootstrap |
| `assets/styles/layout.css` | Barre latérale, barre du haut, versions tablette et téléphone |
| `assets/styles/components.css` | Cartes, chiffres clés, boutons, statuts, tableaux, formulaires, étagère, panneaux IA |
| `assets/styles/catalog.css` | Cartes du catalogue : couvertures de livres, rayons des catégories, fiches auteurs et éditeurs |
| `assets/styles/chat.css` | Assistant : fil de discussion, saisie, historique des discussions |
| `assets/styles/pages.css` | Réglages propres à une page |
| `assets/js/charts.js` | Graphiques SVG sans dépendance |
| `templates/layouts/app.html.twig` | Le gabarit commun (toutes les pages l'utilisent via `base.html.twig`) |
| `templates/components/` | Barre latérale, barre du haut, macros (`statut`, `etagere`, `stat`, `avatar`) |

Palette : Paper Mist `#D9E5DD`, Knowledge Blue `#8CB8C8`, Deep Library Teal `#294C55`, Ivory Paper `#F3F1E9`,
Ink Blue `#243746`, Sage `#A6B8A5`.

---

## 12. Commandes utiles

| Commande | Rôle |
|---|---|
| `symfony serve -d` | Démarre le serveur web en arrière-plan |
| `symfony server:stop` | Arrête le serveur web |
| `php bin/console messenger:consume async scheduler_default -vv` | Démarre le worker (agent et tournées automatiques) |
| `php bin/console app:ai:check` | Vérifie que l'IA répond (texte et JSON) |
| `php bin/console app:agent:run` | Lance l'agent tout de suite, dans le terminal |
| `php bin/console app:demo:retard <email> --jours=5` | Crée un emprunt de test en retard |
| `php bin/console app:create-admin <email> <mot-de-passe> [prénom] [nom]` | Crée un bibliothécaire, ou promeut un compte existant |
| `php bin/console doctrine:fixtures:load` | Recharge les données de démonstration (**vide la base**) |
| `php bin/console doctrine:migrations:migrate` | Applique les migrations |
| `php bin/console debug:scheduler` | Affiche la prochaine tournée automatique |
| `php bin/console cache:clear` | Vide le cache (puis redémarrer le worker) |
| `php bin/phpunit` | Lance les tests |

---

## 13. Configuration

Les valeurs par défaut sont dans `.env`. Pour les changer sur votre machine, les redéfinir dans `.env.local`.

| Variable | Rôle | Défaut |
|---|---|---|
| `DATABASE_URL` | Connexion MySQL | `mysql://root:@127.0.0.1:3306/td_livres…` |
| `OPENROUTER_API_KEY` | Clé d'API OpenRouter (**secrète**, seulement dans `.env.local`) | vide |
| `OPENROUTER_MODEL` | Modèle utilisé par l'agent et l'assistant | `openai/gpt-4o-mini` |
| `OPENROUTER_TIMEOUT` | Temps maximum d'une réponse, en secondes | `60` |
| `OPENROUTER_URL` | Adresse de l'API | `https://openrouter.ai/api/v1` |
| `AGENT_CRON` | Fréquence des tournées automatiques (format cron) | `0 8 * * *` (tous les jours à 8 h) |
| `AGENT_SIMULATION_AUTO` | `1` = les tournées automatiques simulent ; `0` = les rappels partent vraiment par e-mail | `1` |
| `MESSENGER_TRANSPORT_DSN` | File d'attente du worker | `doctrine://default` |
| `LOCK_DSN` | Verrou de l'agent | `flock` |

**Changer de modèle d'IA** : choisir un modèle sur [openrouter.ai/models](https://openrouter.ai/models) qui
accepte les **outils** (*tools*) et la **sortie structurée** (*structured outputs*), mettre son nom dans
`OPENROUTER_MODEL`, puis lancer `php bin/console app:ai:check`.

**Démonstration** : `AGENT_CRON="*/2 * * * *"` dans `.env.local` lance une tournée toutes les 2 minutes.

---

## 14. Tests

```bash
php bin/phpunit
```

Une base de test séparée est utilisée (`td_livres_test`). La première fois :

```bash
php bin/console doctrine:database:create --env=test
php bin/console doctrine:migrations:migrate --env=test
```

Ce qui est testé :

- les pages et la sécurité (accès selon le rôle, redirection vers la connexion) ;
- les règles d'emprunt (durée, limite de 3, disponibilité, retours, retards) ;
- l'agent (règles de relance, validation, anti-doublon, suivis, mémoire, abandon des exécutions bloquées) ;
- l'assistant (outils, isolation des données, injection de prompt, discussions, limite de questions) ;
- le client OpenRouter contre un faux serveur (requête, outils, JSON, messages d'erreur).

Les tests de l'IA utilisent un **faux modèle** (`tests/AI/FakeLlmClient.php`) : aucun appel réseau, aucune clé.

---

## 15. Sécurité et données personnelles

- **Secrets** : la clé d'API et `APP_SECRET` vont dans `.env.local` (non versionné). Une clé visible par
  erreur (capture d'écran, message) doit être supprimée et recréée sur [openrouter.ai/keys](https://openrouter.ai/keys).
- **Données envoyées à l'IA** : les questions de l'assistant et les données utiles à la réponse (titres,
  dates, prénom) sont envoyées au service d'IA. L'adhérent en est informé dans le panneau *Confidentialité*.
- **Isolation** : l'assistant n'accède qu'aux données de l'adhérent connecté ; une discussion d'un autre
  adhérent renvoie une erreur 404.
- **Injection de prompt** : la question est délimitée et traitée comme une donnée, jamais comme une consigne.
- **Lecture seule** : les outils de l'IA ne peuvent rien modifier.
- **Mémoire** : l'agent ne retient ni email ni numéro de téléphone.
- **Formulaires** : protection CSRF ; mots de passe hachés par Symfony.

---

## 16. Dépannage

| Problème | Solution |
|---|---|
| L'agent reste « en attente du worker » | Lancer (ou relancer) `php bin/console messenger:consume async scheduler_default -vv` |
| Le worker s'est arrêté après un `cache:clear` | Normal : le relancer |
| « Clé OpenRouter absente » ou « refusée » | Mettre `OPENROUTER_API_KEY=...` dans `.env.local`, puis `php bin/console app:ai:check` |
| « Crédit OpenRouter épuisé » | Ajouter du crédit sur [openrouter.ai/settings/credits](https://openrouter.ai/settings/credits) |
| « Modèle introuvable sur OpenRouter » | Vérifier le nom dans `OPENROUTER_MODEL` ([liste des modèles](https://openrouter.ai/models)) |
| « Le service d'IA est injoignable » | Vérifier la connexion Internet |
| « n'a pas répondu en 60 s » | Choisir un modèle plus rapide, ou augmenter `OPENROUTER_TIMEOUT` dans `.env.local` |
| L'assistant donne une « réponse de secours » | L'IA n'a pas répondu : voir le message dans `var/log/dev.log`, puis `app:ai:check` |
| Erreur de connexion à la base | Démarrer MySQL, vérifier `DATABASE_URL` |
| Les tournées automatiques ne se lancent pas | Le worker doit tourner ; vérifier `AGENT_CRON` et `php bin/console debug:scheduler` |
| Une page affiche une erreur | Lire `var/log/dev.log` et le profiler Symfony (`/_profiler`) |
