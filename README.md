# Smart Library

Application web de **gestion de bibliothèque universitaire**, développée avec **Symfony 8.1**.

Elle gère le catalogue, les adhérents et les emprunts, et intègre l'intelligence artificielle :

- un **agent de relance autonome** qui surveille les emprunts, décide qui relancer, rédige les rappels et les envoie
  par e-mail ;
- un **assistant conversationnel** qui répond aux adhérents sur leurs emprunts et sur le catalogue, et peut passer la
  main au bibliothécaire.

Les adhérents peuvent aussi **demander un emprunt en ligne** ; le bibliothécaire accepte ou refuse.

L'IA passe par [OpenRouter](https://openrouter.ai) : une seule clé d'API donne accès à de nombreux modèles.

---

## Sommaire

1. [Fonctionnalités](#1-fonctionnalités)
2. [Technologies](#2-technologies)
3. [Installation](#3-installation)
4. [Démarrer le projet](#4-démarrer-le-projet)
5. [Comptes et rôles](#5-comptes-et-rôles)
6. [Les pages](#6-les-pages)
7. [Emprunts et demandes d'emprunt](#7-emprunts-et-demandes-demprunt)
8. [L'agent de relance](#8-lagent-de-relance)
9. [Les e-mails de rappel](#9-les-e-mails-de-rappel)
10. [Les notifications](#10-les-notifications)
11. [L'assistant et « Parler au bibliothécaire »](#11-lassistant-et--parler-au-bibliothécaire-)
12. [Règles métier](#12-règles-métier)
13. [Architecture du code](#13-architecture-du-code)
14. [Interface](#14-interface)
15. [Commandes utiles](#15-commandes-utiles)
16. [Configuration](#16-configuration)
17. [Tests](#17-tests)
18. [Sécurité et données personnelles](#18-sécurité-et-données-personnelles)
19. [Dépannage](#19-dépannage)

---

## 1. Fonctionnalités

| Domaine | Ce que fait l'application |
|---|---|
| **Catalogue** | Livres, auteurs, catégories, éditeurs (gestion complète). Livres présentés en cartes, avec une couverture générée à partir des vraies données. Recherche par titre, auteur ou catégorie. Disponibilité de chaque livre (l'« étagère » : un dos de livre par exemplaire). |
| **Adhérents** | Comptes lecteurs, coordonnées, consentement aux rappels (coché par défaut), historique complet des emprunts. |
| **Emprunts** | Emprunt de 15 jours, 3 au maximum par adhérent, retour en un clic, statut calculé (en cours, en retard, rendu, rendu en retard). Liste en onglets avec recherche, filtre sur la décision de l'IA et pagination. |
| **Demandes d'emprunt** | L'adhérent demande un livre depuis le catalogue ; le bibliothécaire est notifié, puis accepte (l'emprunt est créé) ou refuse avec un motif. |
| **Agent de relance (IA)** | Tournée automatique chaque jour à 8 h (ou lancement manuel). Il repère les retards et les échéances proches, raisonne avec l'IA, fait valider chaque décision par des règles PHP, envoie les rappels par e-mail, signale les retards graves et garde une mémoire par adhérent. |
| **Notifications** | Cloche du bibliothécaire : retards graves signalés par l'IA, nouvelles demandes d'emprunt. Pastilles dans le menu. |
| **Espace IA** | Une seule page, en onglets, pour tous les outils IA « à la demande ». **Trouver un livre** (tout le monde) : le lecteur décrit ce qu'il veut lire ; l'IA propose 1 à 4 livres **du vrai catalogue**, avec la raison du choix (mots-clés si l'IA est indisponible). Pour le bibliothécaire en plus : analyse du catalogue, conseils d'achat, contrôle des fiches (ISBN, auteurs, résumés, années, doublons). Rien n'est modifié automatiquement. |
| **Assistant du bibliothécaire (IA)** | Le même chat, avec des outils réservés au personnel : retards de tous les adhérents, échéances, recherche d'un adhérent, demandes, qui détient un livre, livres les plus empruntés. |
| **Assistant (IA) : la mascotte « Minou »** | Un petit chat qui lit, en bas à droite de **chaque page** ouvre le chat : « Qu'est-ce que je dois rendre ? », « Ce livre est-il disponible ? ». La discussion reste ouverte d'une page à l'autre. Discussions avec historique ; « Ouvrir en grand » pour la pleine page. Option « Parler au bibliothécaire » : un humain répond dans le même fil. |
| **Tableau de bord** | Chiffres clés, échéances proches, retards, graphiques, prochaine tournée de l'agent. |
| **Sécurité** | Connexion, inscription (avec acceptation obligatoire du règlement et des rappels), rôles adhérent et bibliothécaire, protection CSRF. |

---

## 2. Technologies

| Partie | Outils |
|---|---|
| Langage et framework | PHP 8.4, Symfony 8.1 |
| Données | Doctrine ORM 3, MySQL 8, migrations Doctrine |
| Affichage | Twig, Bootstrap 5.3, Bootstrap Icons, police Inter |
| Front-end | AssetMapper et importmap (**aucun Node.js nécessaire**), Turbo, Stimulus |
| Tâches de fond | Messenger (file d'attente en base), Scheduler (tournée quotidienne), Lock (une seule exécution à la fois) |
| IA | HttpClient vers OpenRouter (API au format OpenAI), modèle par défaut `openai/gpt-4o-mini` |
| E-mails | Symfony Mailer (SMTP, par exemple Gmail), modèles Twig |
| Tests | PHPUnit 13 (`WebTestCase`, `KernelTestCase`), faux modèle d'IA, `MockClock`, assertions Mailer |

---

## 3. Installation

### 3.1 Prérequis

- **PHP 8.4** ou plus, avec les extensions `pdo_mysql`, `intl`, `mbstring`
- **Composer**
- **MySQL 8** (par exemple avec Laragon ou XAMPP)
- [Symfony CLI](https://symfony.com/download) (recommandé, pour `symfony serve`)
- Une **clé OpenRouter** ([openrouter.ai/keys](https://openrouter.ai/keys)) avec un peu de crédit, et une connexion Internet
- Pour les e-mails : un compte e-mail avec accès SMTP (par exemple Gmail et un **mot de passe d'application**)

### 3.2 Récupérer le projet et ses dépendances

```bash
git clone https://github.com/Cha3yassin/Smart-biblio.git
cd Smart-biblio
composer install
php bin/console importmap:install
```

`importmap:install` télécharge Bootstrap, Bootstrap Icons, Inter, Turbo et Stimulus dans `assets/vendor/`
(ce dossier n'est pas dans Git).

### 3.3 Configuration locale : `.env.local`

Le fichier `.env` (dans Git) ne contient que des valeurs par défaut, **sans aucun secret**.
Créez un fichier **`.env.local`** à la racine ; il n'est **jamais** envoyé dans Git :

```dotenv
APP_SECRET=une_longue_chaine_aleatoire
DATABASE_URL="mysql://root:@127.0.0.1:3306/td_livres?serverVersion=8.0.32&charset=utf8mb4"

# IA (https://openrouter.ai/keys)
OPENROUTER_API_KEY=sk-or-...

# E-mails des rappels (exemple Gmail : 587 = STARTTLS ; « @ » de l'adresse écrit %40)
MAILER_DSN=smtp://adresse%40gmail.com:motdepasseapplication@smtp.gmail.com:587
MAILER_FROM="Smart Library <adresse@gmail.com>"
```

> Les clés et mots de passe vont **uniquement** dans `.env.local` : jamais dans `.env`, ni dans le code,
> ni dans une capture d'écran ou un message. Une clé exposée doit être supprimée et recréée.

Sans `MAILER_DSN`, l'application fonctionne : les rappels sont rédigés et enregistrés, mais aucun e-mail ne part.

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

### 3.5 Vérifier l'IA et les e-mails

```bash
php bin/console app:ai:check
php bin/console app:email:test votre.adresse@exemple.com
```

- `app:ai:check` vérifie que le service d'IA répond, en texte et en JSON structuré (ce dont l'agent a besoin).
- `app:email:test` envoie le dernier rappel préparé par l'agent **à l'adresse donnée** (jamais à l'adhérent),
  avec le sujet préfixé par « [TEST] ». Il faut que l'agent ait déjà préparé au moins un rappel.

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

Le **worker** exécute l'agent : le bouton « Lancer l'agent » et la tournée automatique de 8 h. Sans lui, l'agent reste
« en attente du worker ». Le reste de l'application (assistant compris) fonctionne sans worker.

Pour tout arrêter : `Ctrl+C` dans le terminal du worker, puis `symfony server:stop`, puis arrêter MySQL.

> **Important** : après un `php bin/console cache:clear` ou un changement de `.env.local`, **redémarrez le worker** :
> il garde l'ancienne configuration en mémoire.

---

## 5. Comptes et rôles

| Rôle | Ce qu'il peut faire |
|---|---|
| **Adhérent** (`ROLE_USER`) | Consulter le catalogue, **demander un emprunt**, suivre ses emprunts et ses demandes, utiliser l'assistant et écrire au bibliothécaire. Il s'inscrit lui-même sur `/register`. |
| **Bibliothécaire** (`ROLE_ADMIN`) | Tout gérer : catalogue, adhérents, emprunts, **demandes**, messages des adhérents, agent de relance, notifications, tableau de bord. |

**Inscription** : le visiteur doit cocher **les deux cases** (règlement de la bibliothèque, rappels automatiques
par e-mail) ; sinon le compte n'est pas créé.

Avec les données de démonstration (`doctrine:fixtures:load`), le mot de passe de tous les comptes est `password` :
`admin@biblio.test` (bibliothécaire), `sami@biblio.test`, `lina@biblio.test`, `omar@biblio.test` (adhérents).
Ces comptes ne servent qu'en local.

---

## 6. Les pages

| Page | Adresse | Accès |
|---|---|---|
| Tableau de bord | `/` | Bibliothécaire (les autres arrivent sur le catalogue) |
| Catalogue des livres (cartes, recherche, fiche, bouton « Demander ») | `/livre` | Tous (ajout et modification : bibliothécaire) |
| Catégories (consultation) | `/categorie`, `/categorie/{id}` | Adhérent connecté |
| Auteurs, éditeurs ; créer, modifier, supprimer une catégorie | `/auteur`, `/editeur`, `/categorie/new`, `/categorie/{id}/edit` | Bibliothécaire |
| **Accueil « vitrine »** (hero crème et sauge, livre ouvert, deux actions, à la une, « Emprunter » en trois étapes, assortiment, pied de page à liens) | `/accueil` | Tout le monde, visiteurs compris |
| Adhérents et leur historique | `/adherent` | Bibliothécaire |
| Emprunts (onglets, filtres, décision de l'IA, retour) | `/emprunt` | Bibliothécaire |
| **Demandes d'emprunt** (accepter, refuser) | `/demandes` | Bibliothécaire |
| **Messages des adhérents** (« Parler au bibliothécaire ») | `/messages` | Bibliothécaire |
| **Notifications** | `/notifications` | Bibliothécaire |
| Agent de relance (onglets) | `/agent` | Bibliothécaire |
| **Espace IA** : Trouver un livre (tous) ; Analyse, Achats, Contrôle des fiches (bibliothécaire) | `/ia`, `/ia?onglet=analyse` … | Tout utilisateur connecté |
| Mes emprunts / Mes demandes | `/mes-emprunts` | Adhérent connecté |
| Assistant (pleine page ; d'habitude ouvert par la mascotte, `/assistant?w=1`) | `/assistant` | Tout utilisateur connecté |
| Catalogue des composants (développement) | `/_design` | Bibliothécaire |

---

## 7. Emprunts et demandes d'emprunt

### 7.1 Deux façons de créer un emprunt

1. **Au comptoir** : *Emprunts → Nouvel emprunt*, choisir le livre et l'adhérent.
2. **En ligne** : l'adhérent fait une **demande**, le bibliothécaire l'**accepte** (voir ci-dessous).

Dans les deux cas, les mêmes règles s'appliquent : le livre doit avoir un exemplaire disponible, l'adhérent ne peut
pas avoir plus de 3 emprunts en cours, la date de retour est fixée à 15 jours.

**Retour d'un livre** : dans la liste des emprunts, bouton *Retour*.

### 7.2 La liste des emprunts

- **Onglets** : Tous, En cours, En retard, Rendus (avec leur nombre).
- **Recherche** sur le titre du livre, le nom ou l'e-mail de l'adhérent.
- **Filtre « Décision de l'IA »** : Relancé, Signalé au bibliothécaire, En attente, Pas encore examiné.
- Colonne **Décision de l'IA** : la dernière décision de l'agent pour cet emprunt, avec sa raison et son message
  (« Voir »). Un livre rendu affiche « Livre rendu », l'ancienne décision restant lisible en historique.
- **Pagination** : 10 lignes par page.

### 7.3 Demandes d'emprunt en ligne

**Côté adhérent**

- Dans le catalogue, chaque livre disponible a un bouton **« Demander »**. Sinon un badge explique pourquoi :
  « Demande envoyée », « Déjà emprunté », « Indisponible », « Limite atteinte ».
- Sur la fiche du livre : **« Demander l'emprunt »**, avec un message facultatif pour le bibliothécaire.
- *Mes emprunts → Mes demandes* : le statut de chaque demande (en attente, acceptée, refusée, annulée), la réponse
  (date de retour, ou motif du refus), et un bouton **Annuler** tant qu'elle est en attente.
- Une pastille sur « Mes emprunts » signale une nouvelle réponse.

**Côté bibliothécaire**

- Chaque nouvelle demande crée une **notification** (cloche) et une pastille sur **Demandes**.
- Page *Demandes* : onglets En attente (les plus anciennes d'abord), Acceptées, Refusées, Toutes ; pagination.
  Pour chaque demande : l'adhérent et ses emprunts en cours, le livre et ses exemplaires disponibles, le message.
- **Accepter** crée l'emprunt (15 jours). **Refuser** demande un motif, affiché à l'adhérent.

Règles d'une demande : livre disponible, pas déjà emprunté ni déjà demandé par l'adhérent, et au plus 3 emprunts en
cours **ou** demandes en attente.

---

## 8. L'agent de relance

### 8.1 Les trois façons de le lancer

- **Automatiquement** : une fois par jour à 8 h (réglage `AGENT_CRON`), tant que le worker tourne.
  En simulation tant que `AGENT_SIMULATION_AUTO=1` (valeur par défaut).
- **Depuis la plateforme** : *Intelligence artificielle → Agent de relance*, bouton « Lancer l'agent ».
  Cochez **« Envoyer vraiment les e-mails »** pour que les rappels partent ; sinon c'est une simulation.
- **Depuis le terminal**, sans worker :
  ```bash
  php bin/console app:agent:run          # simulation
  php bin/console app:agent:run --reel   # les rappels partent par e-mail
  ```

Garde-fous communs :

- **une seule exécution à la fois** (verrou Symfony Lock) ;
- **une seule action par emprunt et par niveau de retard** (pas de doublon), et au moins 24 h entre deux rappels ;
- **aucun rappel sans le consentement** de l'adhérent ;
- **5 emprunts au maximum** par exécution, les cas les plus graves d'abord ;
- une exécution bloquée est marquée « abandonnée » (en attente plus de 10 minutes, ou en cours plus de 30 minutes).

### 8.2 Les niveaux de relance

| Niveau | Situation | Actions possibles |
|---|---|---|
| Rappel | Échéance dans 0 à 2 jours | relancer ou attendre |
| Retard léger | 1 à 3 jours de retard | relancer ou attendre |
| Retard important | 4 à 6 jours de retard | relancer, attendre ou signaler |
| Retard grave | 7 jours de retard ou plus | signaler (notification au bibliothécaire) ou relancer |

- **Relancer** : un rappel est rédigé et envoyé par e-mail à l'adhérent (en mode réel).
- **Attendre** : rien n'est envoyé ; l'agent planifie un **suivi** (dans 1 à 14 jours).
- **Signaler** : le bibliothécaire reçoit une **notification** (cloche).

Un même emprunt peut donc recevoir **au plus un rappel par niveau** (4 au maximum), jamais deux le même jour.
Dès que le livre est rendu, l'agent ne s'en occupe plus.

### 8.3 Comment l'agent décide

```
observer (PHP) → évaluer les règles (PHP) → planifier (PHP) → se souvenir (mémoire MySQL)
  → raisonner (IA + outils) → valider (PHP) → exécuter (e-mail, notification) → planifier un suivi → mémoriser
```

Le principe : **l'IA propose, les règles PHP décident de ce qui est permis.**

- PHP calcule les faits (dates, jours de retard, niveau) et la liste des actions autorisées.
- L'IA peut consulter des **outils** (historique de l'adhérent, rappels précédents, disponibilité d'un livre…),
  puis rend sa décision en **JSON structuré** : action, justification, message, fait à retenir.
- Le **validateur** contrôle tout : action autorisée, titre exact du livre, date exacte, aucune amende ni lien inventé.
  Un message douteux est remplacé par un modèle de message écrit en PHP. La note pour le bibliothécaire est
  toujours rédigée par PHP.
- L'IA **n'écrit jamais en base** et n'exécute jamais de SQL.
- Si l'IA ne répond pas, la décision est prise par les règles PHP seules : l'agent ne s'arrête jamais.

### 8.4 La page de l'agent

Trois chiffres clés en haut (rappels préparés, cas à traiter, cas à revoir), puis cinq onglets :

| Onglet | Contenu |
|---|---|
| **Aperçu** | « Comment ça marche » en 4 étapes, la tournée automatique (fréquence, prochaine, dernière) |
| **À traiter** | Les retards graves signalés dont le livre n'est pas rendu |
| **Décisions** | Une ligne par emprunt : décision, message, raison, envoi (e-mail envoyé, simulé, échec) |
| **À revoir plus tard** | Les suivis planifiés par l'agent |
| **Détails techniques** | Une ligne par exécution ; un clic montre ses étapes |

### 8.5 Tester sans attendre 15 jours

```bash
php bin/console app:demo:retard email@adherent.tn --jours=5
```

`--jours=5` crée un emprunt en retard de 5 jours ; `--jours=-1` un emprunt dont l'échéance est demain.
Lancez ensuite l'agent. Pour recevoir un vrai rappel, utilisez un adhérent avec **votre propre adresse e-mail**.

---

## 9. Les e-mails de rappel

- Envoyés par **Symfony Mailer** au serveur de `MAILER_DSN`, avec l'expéditeur `MAILER_FROM`.
- Contenu : le message de l'agent (vérifié par les règles), un encadré récapitulatif (livre, date de retour prévue,
  retard), et un pied de page. Version HTML et version texte (`templates/emails/`).
- Sujet : « Rappel : « … » est à rendre le … » ou « Retour en retard : « … » ».
- Envoyés **uniquement en mode réel**, à un adhérent qui a accepté les rappels.
- Le résultat est enregistré sur la décision : « E-mail envoyé », « Simulation », « Échec de l'envoi »,
  ou « Non envoyé : aucun serveur d'e-mail ». Un échec n'arrête pas la tournée.

---

## 10. Les notifications

| Pour qui | Où | Quand |
|---|---|---|
| Bibliothécaire | **Cloche** de la barre du haut (pastille rouge) et page `/notifications` | L'IA signale un retard grave ; un adhérent fait une demande d'emprunt |
| Bibliothécaire | Pastille sur **Demandes** | Demandes en attente |
| Bibliothécaire | Pastille sur **Messages** | Un adhérent attend une réponse dans l'assistant |
| Adhérent | Pastille sur **Mes emprunts** | Réponse à une demande d'emprunt |
| Adhérent | Pastille rouge sur la **mascotte** de l'assistant | Le bibliothécaire a répondu dans le chat |

Cliquer une notification la marque comme lue et ouvre ce qu'elle concerne. « Tout marquer comme lu » est disponible
dans le menu de la cloche.

---

## 11. L'assistant et « Parler au bibliothécaire »

- L'assistant s'ouvre depuis la **mascotte « Minou »**, en bas à droite de chaque page (sauf sur `/assistant`).
  Sa petite fenêtre affiche `/assistant?w=1` dans un cadre ; elle reste ouverte, sur la même discussion, quand on
  change de page. Bouton d'historique (horloge) pour rouvrir une discussion, « Ouvrir en grand » pour la pleine page.
  Une pastille rouge sur la mascotte signale une réponse du bibliothécaire non lue. Sur téléphone, la fenêtre prend tout l'écran.
- En pleine page, chaque ouverture de `/assistant` démarre une **nouvelle discussion** ; les précédentes restent dans
  la colonne **Discussions** et se rouvrent d'un clic. Une discussion peut être supprimée.
- **Entrée** envoie, **Maj + Entrée** va à la ligne. Des suggestions de questions sont proposées.
- Sous chaque réponse : l'heure, la durée et les **sources** consultées (Mes emprunts, Catalogue, Retards…).
- L'assistant ne voit que **les données de l'adhérent connecté** et le catalogue, en **lecture seule**.
- **20 questions par heure** au maximum. Si l'IA est indisponible, une réponse de secours liste les emprunts en cours.

**« Parler au bibliothécaire »** : l'adhérent passe la discussion à un humain. L'IA ne répond plus ; le bibliothécaire
est notifié (*Messages*), voit toute la discussion et répond dans le même fil. La page de l'adhérent se met à jour
seule. « Revenir à l'assistant IA » (adhérent) ou « Clôturer l'échange » (bibliothécaire) rend la main à l'IA.

---

### Les outils IA du catalogue

Principe commun : **PHP rassemble les faits depuis la base, l'IA raisonne uniquement sur ces faits, et rien qui
modifie quoi que ce soit ne s'exécute automatiquement.** Code : `src/AI/Catalogue/`.

Tous sont des onglets de la page **Espace IA** (`/ia`). Les questions libres (« combien de livres de tel auteur ? »)
se posent à l'assistant, la mascotte.

| Onglet | Pour qui | Ce qu'il fait |
|---|---|---|
| **Trouver un livre** (`/ia`) | Tous | Le lecteur décrit son besoin ; l'IA choisit 0 à 4 livres parmi le catalogue et note la pertinence de chacun (1 à 5) : seuls ceux notés 4 ou 5 sont montrés, jamais de remplissage hors sujet (tout le catalogue s'il a 150 livres ou moins, sinon les 40 plus proches par mots-clés). Chaque id est vérifié : un livre inventé ou en double est retiré. Sans IA : recherche par mots-clés (titre ×3, catégorie ×2, auteurs ×2, éditeur ×1, résumé ×1), en ignorant le contexte (« examen », « débuter »…) et en ne gardant que les livres proches du meilleur. Bouton « Demander ce livre » pour l'adhérent. |
| **Analyse du catalogue** (`/ia?onglet=analyse`) | Bibliothécaire | Chiffres calculés en base (livres, exemplaires, par catégorie, catégories sous-représentées sous 60 % de la moyenne, éditeurs et auteurs les mieux représentés, livres par décennie), puis le commentaire de l'IA (vue d'ensemble). |
| **Conseils d'achat** | Bibliothécaire | Demande (emprunts) face à l'offre (livres) par catégorie, titres et auteurs les plus empruntés, demandes d'emprunt ; l'IA propose 4 à 6 priorités d'achat (Haute / Moyenne / Basse), exemples de titres marqués « à vérifier ». |
| **Contrôle des fiches** | Bibliothécaire | Règles PHP : ISBN manquant ou invalide (clé ISBN-10 / ISBN-13), aucun auteur, résumé manquant ou de moins de 40 caractères, année manquante ou impossible (avant 1450 ou future), titre en double. L'IA propose une correction pour les 12 premières fiches. Aucune fiche n'est modifiée. |

L'**assistant du bibliothécaire** est le même chat que celui des adhérents, mais selon le rôle connecté :
un adhérent n'a que ses propres données ; le bibliothécaire a en plus les outils `emprunts_bibliotheque`,
`recherche_adherent` et `activite_bibliotheque`. Un adhérent n'a **jamais** accès à ces outils (testé).

---

## 12. Règles métier

| Règle | Valeur | Où la changer |
|---|---|---|
| Durée d'un emprunt | 15 jours | `config/services.yaml` : `app.emprunt.duree_jours` |
| Emprunts simultanés par adhérent (demandes en attente comprises) | 3 | `config/services.yaml` : `app.emprunt.max_par_adherent` |
| Emprunts traités par exécution de l'agent | 5 | `config/services.yaml` : `app.agent.max_par_execution` |
| Tournée automatique | tous les jours à 8 h | `.env.local` : `AGENT_CRON` |
| Tournée automatique en simulation | oui | `.env.local` : `AGENT_SIMULATION_AUTO` (1 ou 0) |
| Délai minimum entre deux rappels | 24 heures | `src/AI/Safety/ReglesRelance.php` |
| Questions à l'assistant | 20 par heure | `src/AI/Agent/AssistantConversationnel.php` |
| Consentement aux rappels | coché par défaut (fiche adhérent), obligatoire à l'inscription | `src/Entity/User.php`, `src/Form/RegistrationFormType.php` |

Le **statut d'un emprunt** n'est pas stocké : il est calculé à partir des dates (`Emprunt::getStatut()`).

---

## 13. Architecture du code

```
src/
├── AI/                  Intelligence artificielle (isolée du code métier)
│   ├── Llm/             Client OpenRouter, contrat LlmClientInterface, réponse, appels d'outils
│   ├── Catalogue/       Trouver un livre, analyse du catalogue, conseils d'achat, contrôle des fiches
│   ├── Agent/           Cycle de l'agent (AgentRunner), contexte, assistant conversationnel
│   ├── Reasoning/       Dialogue avec l'IA : analyse avec outils, puis décision en JSON
│   ├── Tools/           Outils que l'IA peut appeler (lecture seule, limités à l'adhérent traité)
│   ├── Planning/        Plan d'une exécution (cas les plus graves d'abord)
│   ├── Memory/          Mémoire persistante par adhérent (ni e-mail, ni téléphone)
│   └── Safety/          Règles de relance et validation de chaque proposition
├── Command/             Commandes console (app:*)
├── Controller/          Contrôleurs minces : ils délèguent aux services
├── DataFixtures/        Données de démonstration
├── Dto/                 Filtres lus dans l'URL, pagination (Page)
├── Entity/              Entités Doctrine
├── Enum/                Statut d'emprunt, niveaux de relance, actions de l'agent, canaux
├── Exception/           Erreurs métier (emprunt ou demande impossible…)
├── Form/                Formulaires Symfony
├── Message/             Messages Messenger (lancer l'agent)
├── MessageHandler/      Traitement de ces messages par le worker
├── Repository/          Requêtes Doctrine
├── Security/            Authentification (AppAuthenticator)
├── Service/             Logique métier : emprunts, demandes, e-mails, messagerie, adhérents, statistiques
├── Twig/                Affichage des réponses de l'assistant, pastilles et notifications
└── Schedule.php         Planification de la tournée automatique
```

### Entités

| Entité | Rôle |
|---|---|
| `Livre`, `Auteur`, `Categorie`, `Editeur` | Le catalogue (un livre a plusieurs auteurs, une catégorie, un éditeur) |
| `User` | Adhérent ou bibliothécaire : identité, rôles, coordonnées, consentement aux rappels |
| `Emprunt` | Un livre emprunté : dates d'emprunt, de retour prévu et de retour réel |
| `DemandeEmprunt` | Une demande en ligne : statut, message, motif de refus, emprunt créé |
| `Notification` | Une notification du bibliothécaire (retard grave, nouvelle demande) |
| `AgentRun` | Une exécution de l'agent et son journal |
| `AgentDecision` | La décision prise pour un emprunt : proposition de l'IA, action finale, message, envoi |
| `AgentSuivi` | Un suivi planifié (revoir un cas à une date donnée) |
| `AgentMemory` | Ce que l'agent retient d'un adhérent |
| `Conversation`, `ConversationMessage` | Les discussions de l'assistant (IA ou bibliothécaire) |

### Outils de l'IA

| Outil | Utilisé par | Donne |
|---|---|---|
| `mes_emprunts`, `emprunts_en_retard` | Assistant | Les emprunts (en retard) de l'adhérent connecté |
| `rechercher_livre`, `statistiques_catalogue` | Assistant | Recherche dans le catalogue, chiffres du catalogue |
| `historique_adherent`, `profil_adherent` | Agent | Historique et profil de l'adhérent traité |
| `relances_precedentes`, `jours_de_retard` | Agent | Rappels déjà faits, calcul du retard |
| `disponibilite_livre` | Agent | Disponibilité d'un livre |
| `planifier_suivi` | Agent | Planifie un suivi dans 1 à 14 jours |

L'adhérent concerné est **fixé par l'application**, jamais par l'IA.

---

## 14. Interface

Design sur **Bootstrap 5.3**, servi en local par AssetMapper. La page d'accueil est une vitrine crème et sauge
(titres en serif Playfair Display). L'application est en « **cadre et feuille** » : le menu et la barre du haut
forment un cadre gris-sauge, le travail est posé sur une feuille claire (filet de 1 px, coins de 16 px, sans ombre) ;
titre de l'écran en Playfair, tout le reste en Inter ; action principale à l'encre, onglets soulignés,
cartes séparées par un filet, chiffres tabulaires.

**Animations** (`assets/styles/animations.css`, `assets/js/animations.js`) : entrée du hero, livre qui respire et
**pages qui tournent** comme sous la main d'un lecteur, dessins au trait qui se tracent, chiffres qui défilent,
apparition des cartes au défilement, arrivée de chaque page, survols. Tout est coupé si le système demande
de réduire les animations (`prefers-reduced-motion`) ; sans JavaScript, tout reste affiché.

| Fichier | Contenu |
|---|---|
| `assets/styles/design-system.css` | Palette, tokens (couleurs, rayons, espacements, typographie), variables Bootstrap |
| `assets/styles/layout.css` | Barre latérale, barre du haut, cloche des notifications, versions tablette et téléphone |
| `assets/styles/components.css` | Cartes, chiffres clés, boutons, statuts, tableaux, formulaires, **onglets et pagination** |
| `assets/styles/catalog.css` | Cartes du catalogue : couvertures de livres, rayons des catégories, fiches auteurs et éditeurs |
| `assets/styles/chat.css` | Assistant et messagerie : fil de discussion, saisie, historique |
| `assets/styles/mascotte.css` | La mascotte « Minou » et sa petite fenêtre (assistant en mode fenêtre) |
| `assets/styles/app-sheet.css` | L'application en « cadre et feuille » : menu, barre du haut, feuille, boutons, onglets, tableaux |
| `assets/styles/animations.css`, `assets/js/animations.js` | Animations de la vitrine et réponses au survol (désactivées si l'on réduit les animations) |
| `assets/styles/pages.css` | Réglages propres à une page (agent, demandes…) |
| `assets/js/charts.js` | Graphiques SVG sans dépendance |
| `assets/js/mascotte.js` | Ouvrir / réduire la fenêtre de la mascotte, garder la discussion d'une page à l'autre |
| `templates/layouts/app.html.twig` | Le gabarit commun (inclut la mascotte) |
| `templates/layouts/vitrine.html.twig` | Le gabarit de la page d'accueil : en-tête horizontal, page arrondie sur fond vert tendre |
| `templates/accueil/`, `templates/components/vitrine/` | La page d'accueil, son en-tête, la couverture et les dessins au trait (macros) |
| `assets/styles/vitrine-*.css` | Accueil : en-tête, hero (vague, grand titre serif Playfair Display, livre ouvert), cartes « À la une », section « Emprunter », assortiment, pied de page. Aplats sans dégradé, ombres légères |
| `assets/images/livre-ouvert.webp` | Photo du livre ouvert (« Free old open book isolated », CC0, via rawpixel), détourée ; source dans `credits.json` |
| `templates/layouts/widget.html.twig` | Le gabarit de la fenêtre de la mascotte (l'assistant seul, sans menu) |
| `templates/components/` | Barre latérale, barre du haut, mascotte, macros (`statut`, `etagere`, `stat`, `avatar`, `pagination`) |

---

## 15. Commandes utiles

| Commande | Rôle |
|---|---|
| `symfony serve -d` / `symfony server:stop` | Démarre / arrête le serveur web |
| `php bin/console messenger:consume async scheduler_default -vv` | Démarre le worker (agent et tournée automatique) |
| `php bin/console app:ai:check` | Vérifie que l'IA répond (texte et JSON) |
| `php bin/console app:email:test <adresse>` | Envoie le dernier rappel préparé à une adresse de test |
| `php bin/console app:agent:run [--reel]` | Lance l'agent tout de suite (simulation, ou envoi réel avec `--reel`) |
| `php bin/console app:demo:retard <email> --jours=5` | Crée un emprunt de test en retard |
| `php bin/console app:create-admin <email> <mot-de-passe> [prénom] [nom]` | Crée un bibliothécaire, ou change le mot de passe d'un compte existant |
| `php bin/console doctrine:fixtures:load` | Recharge les données de démonstration (**vide la base**) |
| `php bin/console doctrine:migrations:migrate` | Applique les migrations |
| `php bin/console debug:scheduler` | Affiche la prochaine tournée automatique |
| `php bin/console cache:clear` | Vide le cache (puis redémarrer le worker) |
| `php bin/phpunit` | Lance les tests |

---

## 16. Configuration

Les valeurs par défaut sont dans `.env` (versionné, sans secret). Redéfinissez-les dans `.env.local`.

| Variable | Rôle | Défaut |
|---|---|---|
| `APP_SECRET` | Secret de l'application (**dans `.env.local`**) | vide |
| `DATABASE_URL` | Connexion MySQL | `mysql://root:@127.0.0.1:3306/td_livres…` |
| `OPENROUTER_API_KEY` | Clé d'API OpenRouter (**secrète, dans `.env.local`**) | vide |
| `OPENROUTER_MODEL` | Modèle d'IA ([liste](https://openrouter.ai/models), il doit accepter les outils et la sortie structurée) | `openai/gpt-4o-mini` |
| `OPENROUTER_TIMEOUT` | Temps maximum d'une réponse, en secondes | `60` |
| `OPENROUTER_URL` | Adresse de l'API | `https://openrouter.ai/api/v1` |
| `MAILER_DSN` | Serveur d'e-mail (**mot de passe : dans `.env.local`**) | `null://null` (aucun envoi) |
| `MAILER_FROM` | Expéditeur des rappels | `Smart Library <bibliotheque@smartlibrary.local>` |
| `AGENT_CRON` | Fréquence de la tournée automatique (format cron) | `0 8 * * *` (tous les jours à 8 h) |
| `AGENT_SIMULATION_AUTO` | `1` = la tournée automatique simule ; `0` = elle envoie les e-mails | `1` |
| `MESSENGER_TRANSPORT_DSN` | File d'attente du worker | `doctrine://default` |
| `LOCK_DSN` | Verrou de l'agent | `flock` |

**Démonstration** : `AGENT_CRON="*/2 * * * *"` dans `.env.local` lance une tournée toutes les 2 minutes.

---

## 17. Tests

```bash
php bin/phpunit
```

Une base de test séparée est utilisée (`td_livres_test`). La première fois :

```bash
php bin/console doctrine:database:create --env=test
php bin/console doctrine:migrations:migrate --env=test
```

Ce qui est testé (154 tests) :

- les pages et la sécurité (accès selon le rôle, inscription avec les deux cases obligatoires) ;
- les règles d'emprunt et les **demandes d'emprunt** (demander, accepter, refuser, annuler, règles) ;
- l'agent (règles, validation, anti-doublon, suivis, mémoire, notifications, **envoi d'e-mail**) ;
- l'assistant (outils, isolation des données, injection de prompt, discussions, limite de questions) ;
- la messagerie avec le bibliothécaire, les notifications, les listes en onglets et la pagination ;
- la page d'accueil (ouverte aux visiteurs, vrais livres et vrais chiffres, redirection de « / ») ;
- la mascotte de l'assistant (présente sur les pages, mode fenêtre `?w=1` conservé après l'envoi) ;
- les outils IA du catalogue (aucun livre inventé ni hors sujet, repli par mots-clés, clé ISBN, contrôle des fiches, analyse) et les outils réservés au bibliothécaire ;
- le client OpenRouter contre un faux serveur, et la commande d'e-mail de test.

Les tests n'appellent jamais l'IA ni un vrai serveur d'e-mail : un **faux modèle** (`tests/AI/FakeLlmClient.php`)
et un mailer de test sont utilisés.

---

## 18. Sécurité et données personnelles

- **Secrets** : `APP_SECRET`, la clé OpenRouter et le mot de passe e-mail sont dans `.env.local`, **ignoré par Git**
  (`.gitignore`). Une clé visible par erreur (capture d'écran, message) doit être supprimée et recréée.
- **Données envoyées à l'IA** : les questions de l'assistant et les données utiles à la réponse (titres, dates, prénom)
  sont envoyées au service d'IA ; l'adhérent en est informé dans le panneau *Confidentialité*.
- **Consentement** : aucun rappel par e-mail sans l'accord de l'adhérent.
- **Isolation** : un adhérent n'accède qu'à ses données ; la discussion ou la demande d'un autre adhérent renvoie
  une erreur 404, les pages du bibliothécaire une erreur 403.
- **Injection de prompt** : la question est délimitée et traitée comme une donnée, jamais comme une consigne.
- **Lecture seule** : les outils de l'IA ne peuvent rien modifier.
- **Mémoire** : l'agent ne retient ni e-mail ni numéro de téléphone.
- **Formulaires** : protection CSRF ; mots de passe hachés par Symfony.

---

## 19. Dépannage

| Problème | Solution |
|---|---|
| L'agent reste « en attente du worker » | Lancer (ou relancer) `php bin/console messenger:consume async scheduler_default -vv` |
| Le worker s'est arrêté après un `cache:clear` | Normal : le relancer |
| « Clé OpenRouter absente » ou « refusée » | Mettre `OPENROUTER_API_KEY=...` dans `.env.local`, puis `php bin/console app:ai:check` |
| « Crédit OpenRouter épuisé » | Ajouter du crédit sur [openrouter.ai/settings/credits](https://openrouter.ai/settings/credits) |
| « Le service d'IA est injoignable » | Vérifier la connexion Internet |
| Les e-mails ne partent pas | Vérifier `MAILER_DSN` et `MAILER_FROM` dans `.env.local`, cocher « Envoyer vraiment les e-mails », puis `app:email:test` |
| Gmail refuse la connexion | Utiliser un **mot de passe d'application** Google (pas le mot de passe du compte), port 587 |
| Un adhérent ne reçoit pas de rappel | Il doit avoir accepté les rappels, ne pas avoir été relancé à ce niveau ni dans les 24 h, et l'agent doit tourner en mode réel. Regarder aussi les spams |
| « Accepter » est grisé sur une demande | Aucun exemplaire disponible pour ce livre |
| La tournée automatique ne se lance pas | Le worker doit tourner ; vérifier `AGENT_CRON` et `php bin/console debug:scheduler` |
| Erreur de connexion à la base | Démarrer MySQL, vérifier `DATABASE_URL` |
| Les styles ne s'affichent pas | `php bin/console importmap:install`, puis recharger la page avec Ctrl+F5 |
| Une page affiche une erreur | Lire `var/log/dev.log` et le profiler Symfony (`/_profiler`) |
