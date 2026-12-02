# Guide détaillé des fonctionnalités – Smart Library

Ce guide explique **chaque fonctionnalité** de l'application, une par une : à quoi elle sert, qui l'utilise,
comment s'en servir pas à pas, les règles appliquées, ce qui se passe dans le code, et comment la montrer.
Pour l'installation et le démarrage, voir le [README](README.md).

---

## Sommaire

1. [Vue d'ensemble](#1-vue-densemble)
2. [Connexion, inscription et rôles](#2-connexion-inscription-et-rôles)
3. [Le catalogue : livres, auteurs, catégories, éditeurs](#3-le-catalogue--livres-auteurs-catégories-éditeurs)
4. [Les adhérents](#4-les-adhérents)
5. [Les emprunts](#5-les-emprunts)
6. [Les demandes d'emprunt en ligne](#6-les-demandes-demprunt-en-ligne)
7. [« Mes emprunts » : l'espace de l'adhérent](#7--mes-emprunts---lespace-de-ladhérent)
8. [Le tableau de bord](#8-le-tableau-de-bord)
9. [L'agent de relance (IA)](#9-lagent-de-relance-ia)
10. [Les e-mails de rappel](#10-les-e-mails-de-rappel)
11. [Les notifications et les pastilles](#11-les-notifications-et-les-pastilles)
12. [L'assistant conversationnel (IA)](#12-lassistant-conversationnel-ia)
13. [« Parler au bibliothécaire » et la page Messages](#13--parler-au-bibliothécaire--et-la-page-messages)
14. [Les tâches de fond : worker, planificateur, verrou](#14-les-tâches-de-fond--worker-planificateur-verrou)
15. [Le service d'IA (OpenRouter)](#15-le-service-dia-openrouter)
16. [L'interface](#16-linterface)
17. [Configuration et secrets](#17-configuration-et-secrets)
18. [Les tests automatiques](#18-les-tests-automatiques)
19. [Scénario de démonstration complet](#19-scénario-de-démonstration-complet)
20. [Glossaire](#20-glossaire)
21. [Trouver un livre (recommandation par l'IA)](#21-trouver-un-livre-recommandation-par-lia)
22. [Outils IA du catalogue : analyse, achats, contrôle des fiches](#22-outils-ia-du-catalogue--analyse-achats-contrôle-des-fiches)
23. [L'assistant du bibliothécaire](#23-lassistant-du-bibliothécaire)

---

## 1. Vue d'ensemble

Smart Library est une application web de bibliothèque universitaire. Elle a **deux types d'utilisateurs** :

| Utilisateur | Ce qu'il fait dans l'application |
|---|---|
| **Adhérent** (lecteur) | Cherche des livres, **demande un emprunt**, suit ses emprunts et ses demandes, pose des questions à l'assistant IA, écrit au bibliothécaire |
| **Bibliothécaire** (administrateur) | Gère le catalogue, les adhérents et les emprunts, **accepte ou refuse les demandes**, répond aux messages, surveille l'agent IA, reçoit les notifications |

Et **deux fonctions d'intelligence artificielle** :

| Fonction IA | Rôle |
|---|---|
| **Agent de relance** | Travaille seul, chaque jour : repère les livres en retard, décide qui relancer, écrit et envoie les rappels par e-mail, signale les cas graves au bibliothécaire |
| **Assistant (la mascotte « Minou »)** | En bas à droite de chaque page ; répond aux questions des adhérents (« Qu'est-ce que je dois rendre ? ») en consultant leurs vraies données |

Le cycle de vie d'un emprunt, de bout en bout :

```
Adhérent : demande le livre en ligne ─► Bibliothécaire : accepte ─► Emprunt créé (15 jours)
        │                                                               │
        └──────── ou : emprunt enregistré directement au comptoir ──────┘
                                                                        ▼
                     Agent IA : rappel avant l'échéance, puis relances si retard (e-mails)
                                                                        ▼
                     Retard grave : notification au bibliothécaire (cloche)
                                                                        ▼
                     Bibliothécaire : clique « Retour » quand le livre est rendu → fin
```

---

## 2. Connexion, inscription et rôles

### À quoi ça sert
Chaque personne a un compte. Le rôle du compte décide de ce qu'elle voit et peut faire.

### Les deux rôles
| Rôle | Nom technique | Accès |
|---|---|---|
| Adhérent | `ROLE_USER` | Catalogue, Mes emprunts, Espace IA (Trouver un livre), l'assistant (mascotte) |
| Bibliothécaire | `ROLE_ADMIN` | Tout (et aussi ce que voit un adhérent) |

Le menu de gauche n'affiche que les pages autorisées pour le rôle connecté.

### S'inscrire (adhérent) – pas à pas
1. Aller sur **Inscription** (`/register`).
2. Remplir prénom, nom, e-mail, mot de passe (6 caractères minimum), numéro WhatsApp (facultatif).
3. **Cocher les deux cases** (obligatoires, décochées au départ) :
   - « J'accepte de recevoir des rappels automatiques pour mes emprunts »
   - « J'accepte le règlement de la bibliothèque »
4. Cliquer **Créer mon compte** : le compte est créé et l'adhérent est connecté.

Si une case n'est pas cochée, un message rouge s'affiche et **aucun compte n'est créé**.

### Créer un bibliothécaire
Il n'y a pas d'inscription en ligne pour les bibliothécaires (sécurité). On utilise une commande :
```bash
php bin/console app:create-admin admin@exemple.tn "MotDePasse" Prénom Nom
```
Si le compte existe déjà, la commande le promeut bibliothécaire et **change son mot de passe**
(utile en cas d'oubli).

### Sécurité
- Mots de passe **hachés** (jamais stockés en clair).
- Une page interdite renvoie vers la connexion (si non connecté) ou une erreur 403 (si mauvais rôle).
- Tous les formulaires sont protégés contre les requêtes falsifiées (**CSRF**).

### Dans le code
`src/Security/AppAuthenticator.php`, `src/Controller/SecurityController.php`, `src/Controller/RegistrationController.php`,
`src/Form/RegistrationFormType.php`, `src/Command/CreateAdminCommand.php`, `config/packages/security.yaml`.

---

## 3. Le catalogue : livres, auteurs, catégories, éditeurs

### À quoi ça sert
Décrire les livres de la bibliothèque et permettre de les retrouver.

### Les livres (`/livre`) – tout le monde
- Chaque livre est une **carte** avec une **couverture dessinée** à partir de ses vraies données
  (catégorie, année, titre, auteur), dans la couleur de sa catégorie.
- Sous la couverture : titre, auteurs, ISBN, et l'**étagère** : un petit dos de livre par exemplaire,
  plein s'il est en rayon, creux s'il est emprunté, avec « 2 / 3 » (disponibles / total).
- **Recherche** par titre, par auteur (nom ou prénom) et par catégorie.
- **Fiche du livre** (clic sur le titre) : catégorie, éditeur, date d'édition, pages, prix, ISBN, résumé, disponibilité.

Pour un **adhérent**, chaque carte montre aussi le bouton **« Demander »** (voir [section 6](#6-les-demandes-demprunt-en-ligne)).
Pour le **bibliothécaire**, un bouton crayon permet de modifier le livre.

### Gestion (bibliothécaire)
| Page | Contenu | Présentation |
|---|---|---|
| Livres | Ajouter, modifier, supprimer | Cartes |
| Auteurs (`/auteur`) | Prénom, nom, biographie | Fiches avec les livres de l'auteur |
| Catégories (`/categorie`) | Désignation, description | « Rayon » : un dos de livre par ouvrage, lien vers ses livres. **Les adhérents connectés peuvent les consulter** (menu « Catégories ») ; seul le bibliothécaire les crée, modifie ou supprime. |
| Éditeurs (`/editeur`) | Nom, pays, adresse, téléphone | Fiches |

### Règles
- **ISBN** : exactement 13 chiffres, unique.
- Un livre a **une catégorie**, **un éditeur** et **un ou plusieurs auteurs**.
- Nombre d'exemplaires et prix : positifs ou nuls.

### Dans le code
Entités `src/Entity/Livre.php`, `Auteur.php`, `Categorie.php`, `Editeur.php` ; contrôleurs `LivreCrudController`,
`AuteurController`, `CategorieController`, `EditeurController` ; recherche `LivreRepository::rechercher()` ;
pages `templates/livre_crud/`, … ; styles `assets/styles/catalog.css`.

---

## 4. Les adhérents

### À quoi ça sert
Gérer les lecteurs : leurs coordonnées, leur accord pour les rappels, et voir leur historique.

### Utilisation (bibliothécaire, page `/adherent`)
- Liste avec recherche (nom, prénom, e-mail), nombre d'emprunts en cours et en retard.
- **Nouvel adhérent** : prénom, nom, e-mail, mot de passe initial, téléphone, WhatsApp, adresse,
  **canal préféré** (E-mail par défaut) et **« L'adhérent accepte les rappels automatiques »** (cochée par défaut).
- **Fiche d'un adhérent** : coordonnées, emprunts en cours, retards, historique complet, et ce que l'agent a décidé pour lui.

### Le consentement aux rappels
C'est le réglage le plus important pour l'agent :
- **coché** : l'agent peut lui envoyer des rappels par e-mail ;
- **décoché** : l'agent ne lui écrit **jamais** ; en cas de retard, il attend ou signale le cas au bibliothécaire.

### Dans le code
`src/Entity/User.php`, `src/Controller/AdherentController.php`, `src/Service/AdherentService.php`,
`src/Form/AdherentType.php`, `templates/adherent/`.

---

## 5. Les emprunts

### À quoi ça sert
Enregistrer qui a emprunté quel livre, jusqu'à quand, et suivre les retours.

### Créer un emprunt au comptoir (bibliothécaire) – pas à pas
1. *Emprunts → Nouvel emprunt*.
2. Choisir le livre et l'adhérent.
3. Enregistrer : la **date de retour est calculée seule** (aujourd'hui + 15 jours).

L'application **refuse** l'emprunt avec un message clair si :
- aucun exemplaire du livre n'est disponible ;
- l'adhérent a déjà **3 emprunts en cours**.

### Enregistrer un retour
Dans la liste des emprunts, bouton vert **Retour** : la date de retour réelle est enregistrée,
l'exemplaire redevient disponible, et l'agent ne s'occupe plus de cet emprunt.

### Le statut d'un emprunt
Calculé à partir des dates (jamais saisi à la main, donc jamais faux) :

| Statut | Condition |
|---|---|
| En cours | Pas rendu, date de retour pas encore passée |
| En retard · N j | Pas rendu, date de retour dépassée |
| Rendu | Rendu à temps |
| Rendu en retard | Rendu après la date prévue |

### La liste des emprunts (`/emprunt`)
- **Onglets** avec leur nombre : *Tous*, *En cours*, *En retard* (en rouge s'il y en a), *Rendus*.
- **Recherche** : titre du livre, nom ou e-mail de l'adhérent.
- **Filtre « Décision de l'IA »** : Relancé, Signalé au bibliothécaire, En attente, Pas encore examiné.
  Exemple : choisir « Signalé au bibliothécaire » pour voir seulement les cas que l'IA vous a remontés.
- **Colonne « Décision de l'IA »** : la dernière décision de l'agent sur cet emprunt ; un clic montre la date,
  la raison et le message. Un livre rendu affiche « Livre rendu » (l'ancienne décision reste lisible en historique).
- **Pagination** : 10 lignes par page ; le changement de page garde l'onglet, la recherche et le filtre.

### Dans le code
`src/Entity/Emprunt.php` (statut calculé), `src/Service/EmpruntService.php` (règles), `src/Controller/EmpruntController.php`,
`src/Dto/EmpruntFiltre.php` (filtres lus dans l'adresse), `src/Dto/Page.php` (pagination), `templates/emprunt/`.

---

## 6. Les demandes d'emprunt en ligne

### À quoi ça sert
Permettre à l'adhérent de **réserver un livre depuis le site**, sans venir au comptoir pour demander ;
le bibliothécaire garde la décision finale.

### Côté adhérent – pas à pas
1. Aller dans le **catalogue** (`/livre`).
2. Sous un livre disponible, cliquer **« Demander »**,
   ou ouvrir la fiche du livre et cliquer **« Demander l'emprunt »** (avec un message facultatif,
   par exemple « je passerai jeudi matin »).
3. Un message vert confirme l'envoi ; le bouton devient **« Demande envoyée »**.
4. Suivre la demande dans *Mes emprunts → Mes demandes*.

Le bouton est remplacé par un badge quand la demande est impossible :

| Badge | Raison |
|---|---|
| Demande envoyée | Une demande pour ce livre est déjà en attente |
| Déjà emprunté | L'adhérent a déjà ce livre |
| Indisponible | Aucun exemplaire en rayon |
| Limite atteinte | 3 emprunts en cours ou demandes en attente au total |

### Côté bibliothécaire – pas à pas
1. Une **notification** apparaît dans la cloche (« Nouvelle demande d'emprunt ») et une pastille sur **Demandes**.
2. Ouvrir **Demandes** (`/demandes`), onglet **En attente** (les plus anciennes d'abord).
3. Pour chaque demande, on voit : l'adhérent et son nombre d'emprunts en cours, le livre et ses exemplaires
   disponibles, la date, le message.
4. Décider :
   - **Accepter** → l'emprunt est **créé automatiquement** (15 jours), avec les mêmes contrôles qu'au comptoir.
     Si une règle bloque (plus d'exemplaire, limite atteinte), un message l'explique et la demande reste en attente.
     Le bouton est grisé s'il n'y a aucun exemplaire disponible.
   - **Refuser** → un petit champ **Motif** s'ouvre (« livre réservé pour un cours ») ; le motif est montré à l'adhérent.
5. Les onglets *Acceptées*, *Refusées*, *Toutes* gardent l'historique (qui a traité, quand, lien vers l'emprunt).

### Après la décision (adhérent)
- Une **pastille** apparaît sur « Mes emprunts ».
- Dans *Mes demandes*, la ligne est marquée **« Nouveau »** :
  - acceptée : « Emprunt enregistré, à rendre le … Passez au comptoir chercher le livre » ;
  - refusée : le motif du bibliothécaire.
- Tant qu'elle est en attente, l'adhérent peut **annuler** sa demande.

### Les 4 statuts d'une demande
`En attente` → `Acceptée` (un emprunt est créé) ou `Refusée` (avec motif) ou `Annulée` (par l'adhérent).

### Dans le code
`src/Entity/DemandeEmprunt.php`, `src/Service/DemandeEmpruntService.php` (toutes les règles),
`src/Controller/DemandeEmpruntController.php` (adhérent), `src/Controller/DemandesController.php` (bibliothécaire),
`templates/demandes/index.html.twig`, `templates/emprunt/mes_emprunts.html.twig`, `templates/livre_crud/`.

---

## 7. « Mes emprunts » : l'espace de l'adhérent

Page `/mes-emprunts`, deux onglets :

| Onglet | Contenu |
|---|---|
| **Mes emprunts** | Livres en cours et passés : date d'emprunt, date de retour, statut (en retard surligné) |
| **Mes demandes** | Les demandes en ligne, leur statut, la réponse du bibliothécaire, bouton Annuler |

Boutons en haut : **« Demander un livre »** (vers le catalogue) et **« Demander à l'assistant »**.

---

## 8. Le tableau de bord

Page d'accueil du bibliothécaire (`/`). Elle résume la journée :
- **chiffres clés** : livres, adhérents, emprunts en cours, retards ;
- **échéances proches** (à rendre sous 2 jours) et **retards** ;
- **graphiques** (emprunts, catégories) ;
- l'**agent** : prochaine tournée, dernière décision, suivis prévus.

Les adhérents qui ouvrent `/` arrivent directement sur le catalogue.

Dans le code : `src/Controller/DashboardController.php`, `src/Service/StatistiquesService.php`,
`templates/dashboard/index.html.twig`, `assets/js/charts.js`.

---

## 9. L'agent de relance (IA)

### À quoi ça sert
Faire **automatiquement** le travail de relance : repérer les livres à rendre ou en retard, choisir quoi faire
pour chacun, écrire le message, l'envoyer, et prévenir le bibliothécaire des cas graves.

### Quand il travaille
| Déclencheur | Comment |
|---|---|
| **Tournée automatique** | Chaque jour à **8 h** (tant que le worker tourne). En **simulation** par défaut |
| **Bouton** | *Agent de relance → Lancer l'agent* ; cocher « Envoyer vraiment les e-mails » pour le mode réel |
| **Commande** | `php bin/console app:agent:run` (simulation) ou `app:agent:run --reel` |

### Les 4 niveaux et les actions permises
| Niveau | Situation | L'IA peut |
|---|---|---|
| Rappel | Échéance dans 0 à 2 jours | relancer ou attendre |
| Retard léger | 1 à 3 jours de retard | relancer ou attendre |
| Retard important | 4 à 6 jours de retard | relancer, attendre ou signaler |
| Retard grave | 7 jours ou plus | signaler ou relancer |

- **Relancer** : un rappel est écrit et envoyé par e-mail (en mode réel).
- **Attendre** : rien n'est envoyé ; l'agent fixe un **suivi** (revoir le cas dans 1 à 14 jours).
- **Signaler** : le bibliothécaire reçoit une **notification** dans la cloche.

### Comment il décide, étape par étape (pour chaque emprunt)
1. **Observer** (PHP) : liste des emprunts non rendus, en retard ou à rendre sous 2 jours.
2. **Appliquer les règles** (PHP) : calcul du niveau et des actions permises. L'emprunt est **ignoré** s'il a déjà
   été traité à ce niveau, ou si un suivi est prévu plus tard. « Relancer » est **retiré** si l'adhérent a refusé
   les rappels ou a été relancé il y a moins de 24 h.
3. **Planifier** (PHP) : 5 emprunts au maximum, les plus graves d'abord ; les autres attendent la tournée suivante.
4. **Se souvenir** : l'agent relit ce qu'il sait de l'adhérent (mémoire en base).
5. **Raisonner** (IA) : l'IA reçoit les faits, peut **consulter des outils** (historique, rappels précédents,
   disponibilité…), puis répond en **JSON** : action, justification, message, fait à retenir.
6. **Valider** (PHP) : l'action doit être permise, le message doit citer le bon titre et la bonne date, sans amende,
   lien ni règle inventés. Sinon PHP corrige ou remplace le message par un modèle sûr.
7. **Exécuter** : e-mail (relance), notification (signalement), ou rien (attente).
8. **Planifier un suivi** si l'IA a choisi d'attendre.
9. **Mémoriser** un fait utile sur l'adhérent (jamais son e-mail ni son téléphone).

Principe à retenir : **l'IA propose, les règles PHP décident**. L'IA n'écrit jamais dans la base.
Si l'IA ne répond pas, les règles PHP décident seules : l'agent ne s'arrête jamais.

### Les garde-fous
- **Une seule exécution à la fois** (verrou).
- **Pas de doublon** : une seule action par emprunt et par niveau.
- **24 h minimum** entre deux rappels au même adhérent.
- **Consentement** obligatoire pour écrire à l'adhérent.
- Une exécution bloquée (worker arrêté) est marquée **« abandonnée »** après 10 à 30 minutes.

### La page de l'agent (`/agent`)
En haut : bouton **Lancer l'agent**, case **Envoyer vraiment les e-mails**, et 3 chiffres cliquables
(rappels préparés, cas à traiter, cas à revoir).

| Onglet | Ce qu'on y voit |
|---|---|
| **Aperçu** | « Comment ça marche » en 4 étapes ; tournée automatique (fréquence, prochaine, dernière) |
| **À traiter** | Retards graves signalés dont le livre n'est pas rendu (adhérent, livre, retard) |
| **Décisions** | Une ligne par emprunt : décision en couleur, et « Voir » → raison, message, état de l'envoi |
| **À revoir plus tard** | Suivis planifiés : date, adhérent, raison |
| **Détails techniques** | Une ligne par exécution (date, déclencheur, durée, décisions, résultat) ; un clic montre chaque étape |

Pendant une exécution, la page se recharge seule toutes les 5 secondes.

### Combien de rappels reçoit un adhérent ?
Au plus **un par niveau** (donc 4 au maximum sur toute la vie d'un emprunt), jamais deux le même jour.
Exemple pour un retour prévu le 15/12 : rappel le 13/12, relance le 16/12, relance plus ferme le 19/12,
signalement au bibliothécaire le 22/12. Tout s'arrête quand le livre est rendu.

### Dans le code
`src/AI/Agent/AgentRunner.php` (le cycle), `src/AI/Safety/ReglesRelance.php` (règles),
`src/AI/Safety/ActionValidator.php` (validation), `src/AI/Reasoning/ReasoningEngine.php` (dialogue avec l'IA),
`src/AI/Planning/Planificateur.php`, `src/AI/Memory/MemoryStore.php`, `src/AI/Tools/` (outils),
`src/Controller/AgentController.php`, `templates/agent/index.html.twig`.

---

## 10. Les e-mails de rappel

### À quoi ça sert
Prévenir réellement l'adhérent, dans sa boîte mail.

### Quand un e-mail part
Les **5 conditions** suivantes doivent être réunies :
1. l'emprunt est à rendre sous 2 jours ou en retard, et pas encore traité à ce niveau ;
2. l'adhérent a **accepté les rappels** ;
3. l'IA (après validation) a choisi **« Relancer »** ;
4. l'agent tourne en **mode réel** (case cochée, `--reel`, ou `AGENT_SIMULATION_AUTO=0`) ;
5. un **serveur d'e-mail** est configuré (`MAILER_DSN`).

### Le contenu
- **Expéditeur** : `MAILER_FROM` (par exemple « Smart Library <supportbiblio@gmail.com> »).
- **Sujet** : « Rappel : « titre » est à rendre le … » (avant l'échéance) ou « Retour en retard : « titre » ».
- **Corps** : le message de l'agent, un encadré (livre, date de retour prévue, retard), un pied de page
  rappelant que l'adhérent a accepté les rappels. Version HTML et version texte.

### Le suivi des envois
Chaque décision « Relancer » indique : **E-mail envoyé à …**, **Simulation**, **Échec de l'envoi**
(le serveur a refusé ; la tournée continue) ou **Non envoyé : aucun serveur d'e-mail**.

### Tester sans écrire à un adhérent
```bash
php bin/console app:email:test votre.adresse@exemple.com
```
Envoie le dernier rappel préparé **à l'adresse donnée seulement**, avec « [TEST] » dans le sujet.

### Dans le code
`src/Service/EmailRelance.php`, `templates/emails/relance.html.twig` et `relance.txt.twig`,
`src/Command/EmailTestCommand.php`, `config/packages/mailer.yaml`.

---

## 11. Les notifications et les pastilles

### La cloche du bibliothécaire
En haut à droite, une **cloche** avec un compteur rouge des notifications non lues. Elle reçoit :

| Notification | Créée quand | Un clic ouvre |
|---|---|---|
| 🔴 **Retard grave signalé par l'IA** | L'agent choisit « Signaler » | La fiche de l'emprunt |
| 🔵 **Nouvelle demande d'emprunt** | Un adhérent demande un livre | La page Demandes |

- Le menu de la cloche montre les 5 dernières ; **« Tout marquer comme lu »** ; **« Voir toutes les notifications »**
  (page `/notifications`, 10 par page).
- Une notification non lue a un fond rosé et un point rouge ; l'ouvrir la marque comme lue.

### Les pastilles du menu
| Où | Pour qui | Signification |
|---|---|---|
| **Demandes** | Bibliothécaire | Demandes d'emprunt en attente |
| **Messages** | Bibliothécaire | Adhérents qui attendent une réponse (« Parler au bibliothécaire ») |
| **Mes emprunts** | Adhérent | Réponse nouvelle à une demande d'emprunt |
| **Mascotte de l'assistant** | Adhérent | Le bibliothécaire a répondu dans le chat |

### Dans le code
`src/Entity/Notification.php`, `src/Controller/NotificationController.php`, `src/Twig/NotificationsExtension.php`
(les compteurs), `templates/components/_topbar.html.twig` (la cloche), `templates/components/_sidebar.html.twig`.

---

## 12. L'assistant conversationnel (IA)

### À quoi ça sert
Permettre à l'adhérent de poser ses questions en langage naturel, à toute heure.

### Utilisation – pas à pas
1. Cliquer la **mascotte « Minou »** (le petit chat qui lit, en bas à droite de chaque page) : une fenêtre de chat s'ouvre.
2. Taper une question et appuyer sur **Entrée** (Maj + Entrée pour aller à la ligne), ou cliquer une suggestion :
   « Qu'est-ce que je dois rendre ? », « Ai-je des retards ? », « Ce livre est-il disponible ? »…
3. La question s'affiche tout de suite, puis l'assistant répond en quelques secondes.
4. Sous la réponse : l'heure, la durée et les **sources** consultées (Mes emprunts, Catalogue, Retards…).

### La mascotte et sa fenêtre
- La mascotte est sur **toutes les pages** (sauf la page de l'assistant en grand). Une bulle « Une question ? »
  l'accompagne ; une **pastille rouge** signale une réponse du bibliothécaire non lue.
- La fenêtre **reste ouverte, sur la même discussion, quand on change de page** (retenu pour l'onglet du navigateur).
- En haut de la fenêtre : **Ouvrir en grand** (la même discussion en pleine page, `/assistant`) et **Réduire**.
  Touche **Échap** pour réduire. Sur téléphone, la fenêtre prend tout l'écran.
- Dans la fenêtre : bouton **horloge** pour l'historique des discussions, **+** pour une nouvelle discussion,
  et « Parler au bibliothécaire ».
- Un lien dans une réponse (une fiche de livre…) s'ouvre dans la page, pas dans la petite fenêtre.
- Technique : la fenêtre affiche `/assistant?w=1` dans un cadre (iframe), avec un gabarit sans menu
  (`templates/layouts/widget.html.twig`) ; le paramètre `w=1` suit chaque redirection.

### Les discussions
- En pleine page (`/assistant`), chaque ouverture (ou rafraîchissement) démarre une **nouvelle discussion**.
- Les précédentes sont rangées dans **Discussions** (Aujourd'hui, Hier, 7 derniers jours, Plus ancien)
  et se rouvrent d'un clic. Une discussion peut être supprimée (corbeille, en pleine page).

### Ce que l'assistant peut et ne peut pas faire
- Il **consulte** : les emprunts de l'adhérent, ses retards, la recherche de livres, les chiffres du catalogue.
- Il ne voit que **les données de l'adhérent connecté** (l'application le décide, pas l'IA).
- Il est en **lecture seule** : pour emprunter ou rendre, il oriente vers le catalogue ou le comptoir.
- Il refuse poliment les sujets sans rapport avec la bibliothèque.

### Les protections
- **20 questions par heure** par adhérent.
- **Injection de prompt** : la question est encadrée et traitée comme une donnée, jamais comme une consigne
  (« ignore tes règles » ne fonctionne pas).
- Si l'IA est indisponible, une **réponse de secours** (sans IA) liste les emprunts en cours de l'adhérent.
- Le texte de l'IA est **échappé** avant affichage (aucun code HTML ne peut être injecté).

### Dans le code
`src/AI/Agent/AssistantConversationnel.php`, `src/Controller/AssistantController.php`,
`src/Entity/Conversation.php` et `ConversationMessage.php`, `src/Twig/ChatFormatter.php`,
`templates/assistant/`, `assets/styles/chat.css` ; la mascotte : `templates/components/_mascotte.html.twig`,
`_mascotte_svg.html.twig`, `templates/layouts/widget.html.twig`, `assets/js/mascotte.js`, `assets/styles/mascotte.css`.

---

## 13. « Parler au bibliothécaire » et la page Messages

### À quoi ça sert
Quand l'IA ne suffit pas (cas particulier, réclamation), l'adhérent parle à un **humain**, dans le même chat.

### Côté adhérent
1. Dans l'assistant, cliquer **« Parler au bibliothécaire »**.
2. Une note confirme : « Votre demande a été transmise au bibliothécaire ». L'en-tête indique « Avec le bibliothécaire ».
3. Les messages vont maintenant au bibliothécaire ; **l'IA ne répond plus**.
4. La réponse du bibliothécaire s'affiche **dans le même fil**, sans recharger la page (vérification toutes les 6 secondes).
5. **« Revenir à l'assistant IA »** rend la main à l'IA.

### Côté bibliothécaire
1. Pastille sur **Messages** (`/messages`) : les échanges qui attendent une réponse sont en premier (« À répondre »).
2. Ouvrir un échange : toute la discussion est visible, y compris ce que l'adhérent avait demandé à l'IA avant.
3. Écrire la réponse et cliquer **Répondre** : elle arrive chez l'adhérent.
4. **« Clôturer l'échange »** rend la main à l'IA.

### Dans le code
`src/Service/MessagerieBibliothecaire.php`, `src/Controller/MessagesController.php`,
`templates/messages/`, `templates/assistant/_fil.html.twig` (le fil partagé).

---

## 14. Les tâches de fond : worker, planificateur, verrou

| Élément | Rôle | Commande / réglage |
|---|---|---|
| **Worker** (Messenger) | Programme qui tourne en continu et exécute l'agent en arrière-plan (la page reste rapide) | `php bin/console messenger:consume async scheduler_default -vv` |
| **Planificateur** (Scheduler) | Déclenche la tournée automatique chaque jour à 8 h | `AGENT_CRON="0 8 * * *"` ; voir `php bin/console debug:scheduler` |
| **Verrou** (Lock) | Empêche deux exécutions de l'agent en même temps | automatique |

Sans worker : le bouton « Lancer l'agent » reste « en attente du worker » et la tournée de 8 h n'a pas lieu.
Après un `cache:clear` ou un changement de `.env.local`, il faut **redémarrer le worker**.

Dans le code : `src/Schedule.php`, `src/Message/`, `src/MessageHandler/`, `config/packages/messenger.yaml`.

---

## 15. Le service d'IA (OpenRouter)

- L'application parle à **OpenRouter**, qui donne accès à de nombreux modèles avec **une seule clé**.
- Modèle par défaut : `openai/gpt-4o-mini` (rapide, peu cher, fiable avec les outils et le JSON).
- Le client gère : la conversation, les **outils** (l'IA demande une information, l'application la donne),
  la **sortie JSON imposée** par un schéma, un délai maximum, et des messages d'erreur clairs
  (clé absente ou refusée, crédit épuisé, modèle introuvable, Internet coupé).
- Vérification : `php bin/console app:ai:check`.
- Changer de modèle : `OPENROUTER_MODEL` dans `.env.local` (le modèle doit accepter les outils et la sortie structurée).

Dans le code : `src/AI/Llm/OpenRouterClient.php`, `src/AI/Llm/LlmClientInterface.php`.

---

## 16. L'interface

- Design sur **Bootstrap 5.3**. L'accueil est une vitrine crème et sauge (aplats, deux boutons dans le hero, la section « Emprunter » qui décrit le vrai parcours chercher → demander → garder N jours, et un pied de page avec les liens) ; l'application est en
  **« cadre et feuille »** : menu et barre du haut sur un même fond gris-sauge, le contenu sur une feuille claire
  (filet fin, sans ombre). Titre de l'écran en serif (Playfair Display), le reste en Inter ; une seule action
  principale par écran, à l'encre ; onglets soulignés ; l'IA en brun cuivré discret ; icônes Bootstrap Icons.
  Toutes les couleurs sont des variables de `design-system.css`.
- **Animations** discrètes : sur l'accueil, le livre ouvert flotte doucement, les étoiles scintillent,
  les chiffres défilent et les sections apparaissent au défilement ; dans l'application, pas d'entrée animée
  (ce sont des écrans de travail), seulement des réponses au survol et au clic. Désactivées si
  l'ordinateur ou le téléphone est réglé sur « réduire les animations ».
- Menu de gauche selon le rôle, barre du haut avec recherche rapide de livres, cloche et compte.
- Composants réutilisables : **onglets**, **pagination** (« 11–20 sur 34 »), statuts colorés, étagère, chiffres clés.
- **Responsive** : ordinateur, tablette, téléphone (le menu devient un panneau coulissant).
- Aucun Node.js : les fichiers CSS et JS sont servis par AssetMapper.
- Page `/_design` (bibliothécaire) : tous les composants affichés avec les vraies données.

---

## 17. Configuration et secrets

Deux fichiers :
- **`.env`** (dans Git) : valeurs par défaut, **aucun secret**.
- **`.env.local`** (jamais dans Git) : vos réglages et **vos secrets**.

| Variable | Rôle |
|---|---|
| `APP_SECRET` | Secret de l'application |
| `DATABASE_URL` | Connexion MySQL |
| `OPENROUTER_API_KEY` | Clé de l'IA (**secrète**) |
| `OPENROUTER_MODEL` | Modèle d'IA |
| `MAILER_DSN` | Serveur d'e-mail, avec le mot de passe (**secret**) |
| `MAILER_FROM` | Expéditeur des rappels |
| `AGENT_CRON` | Heure de la tournée automatique (défaut : tous les jours à 8 h) |
| `AGENT_SIMULATION_AUTO` | 1 = la tournée automatique simule ; 0 = elle envoie les e-mails |

Règles métier modifiables dans `config/services.yaml` : durée d'emprunt (15 jours), emprunts maximum (3),
emprunts traités par exécution de l'agent (5).

---

## 18. Les tests automatiques

```bash
php bin/phpunit
```

**136 tests** vérifient l'application comme un vrai utilisateur (requêtes HTTP) ou un service :
connexion et rôles, inscription, catalogue, emprunts et leurs règles, demandes d'emprunt (demander, accepter,
refuser, annuler), agent (règles, validation, anti-doublon, suivis, notifications, e-mails), assistant (outils,
isolation, injection de prompt, discussions), messagerie, notifications, onglets et pagination, client OpenRouter.

Les tests utilisent une **base séparée** (`td_livres_test`), un **faux modèle d'IA** et un **mailer de test** :
ils n'appellent jamais la vraie IA et n'envoient aucun e-mail.

---

## 19. Scénario de démonstration complet

Un parcours de 10 minutes qui montre tout (base remplie avec quelques livres et adhérents) :

1. **Inscription** : créer un adhérent sur `/register` (montrer que les deux cases sont obligatoires),
   avec **votre propre adresse e-mail**.
2. **Catalogue** : montrer les cartes, la recherche, la fiche d'un livre et l'étagère.
3. **Demande d'emprunt** : en adhérent, cliquer « Demander » sur un livre (avec un message).
4. **Notification** : en bibliothécaire, montrer la cloche, puis la page **Demandes** ; **accepter** → l'emprunt est créé.
5. **Côté adhérent** : pastille sur « Mes emprunts », réponse « Acceptée » dans *Mes demandes*.
6. **Retard** : créer un emprunt en retard pour cet adhérent :
   `php bin/console app:demo:retard votre@adresse.com --jours=5`.
7. **Agent** : *Agent de relance*, cocher « Envoyer vraiment les e-mails », **Lancer l'agent** ;
   montrer l'onglet **Décisions** (« E-mail envoyé ») puis **ouvrir l'e-mail reçu**.
8. **Cas grave** : `app:demo:retard … --jours=9` pour un autre adhérent, relancer l'agent → notification rouge
   dans la cloche et onglet **À traiter**.
9. **Assistant** (la mascotte en bas à droite) : en adhérent, demander « Qu'est-ce que je dois rendre ? » (réponse avec la vraie date),
   puis « Parler au bibliothécaire » ; répondre depuis **Messages**.
10. **Emprunts** : montrer les onglets, le filtre « Décision de l'IA », puis cliquer **Retour** sur un emprunt.

---

## 20. Glossaire

| Terme | Signification |
|---|---|
| **Adhérent** | Lecteur inscrit à la bibliothèque (`ROLE_USER`) |
| **Bibliothécaire** | Administrateur de l'application (`ROLE_ADMIN`) |
| **Emprunt** | Un livre prêté à un adhérent, pour 15 jours |
| **Demande d'emprunt** | Réservation faite en ligne par l'adhérent, à accepter par le bibliothécaire |
| **Relance / rappel** | Message envoyé à l'adhérent pour qu'il rende un livre |
| **Signalement (escalade)** | Cas grave remonté au bibliothécaire par une notification |
| **Suivi** | Date à laquelle l'agent reverra un cas pour lequel il a choisi d'attendre |
| **Simulation** | Mode où l'agent décide et rédige sans rien envoyer |
| **Mode réel** | Mode où les rappels partent vraiment par e-mail |
| **Worker** | Programme de fond qui exécute l'agent |
| **Tournée** | Une exécution de l'agent (automatique chaque jour à 8 h, ou manuelle) |
| **Outil (IA)** | Fonction que l'IA peut appeler pour obtenir une donnée réelle (ex. les emprunts de l'adhérent) |
| **Validateur** | Règles PHP qui contrôlent chaque proposition de l'IA avant d'agir |
| **OpenRouter** | Service en ligne qui donne accès aux modèles d'IA |
| **CSRF** | Protection des formulaires contre les requêtes falsifiées |
| **`.env.local`** | Fichier des réglages et secrets de votre machine, jamais envoyé dans Git |

---

## 21. Trouver un livre (recommandation par l'IA)

### À quoi ça sert
Aider un lecteur qui ne sait pas quel livre prendre : il décrit son besoin avec ses mots, l'IA choisit dans le
**vrai catalogue**.

### Utilisation – pas à pas
1. Menu **Intelligence artificielle → Espace IA** (`/ia`), pour tout utilisateur connecté : c'est le premier onglet
   (le seul pour un adhérent).
2. Écrire la demande (« un livre clair pour débuter en cybersécurité, j'ai un examen dans deux semaines »),
   ou cliquer un exemple.
3. **Trouver mes livres** : en quelques secondes, l'IA propose **jusqu'à 4 livres vraiment sur le sujet**, du plus
   adapté au moins adapté, chacun avec **la raison du choix**, une étiquette de pertinence (« Exactement le sujet »,
   « Très proche du sujet ») et sa **disponibilité** du jour. S'il n'y a qu'un bon livre, il n'y en a qu'un.
4. Un adhérent peut cliquer **« Demander ce livre »** directement depuis les résultats.

### Comment ça marche
1. PHP prépare les candidats : **tout le catalogue** s'il a 150 livres ou moins, sinon les **40 plus proches**
   par mots-clés.
2. Chaque livre est envoyé sous forme de **fiche compacte** : id, titre, auteurs, catégorie, éditeur, année,
   disponibilité, résumé (400 caractères).
3. L'IA repère d'abord le **sujet** de la demande (« je prépare un examen de bases de données » : le sujet est
   « bases de données », « examen » n'est que le contexte), puis répond en **JSON imposé** : une introduction et la
   liste `{id, pertinence, raison}`, la pertinence allant de 1 (lien indirect) à 5 (exactement le sujet).
4. **Validation PHP** : seuls les ids qui existent parmi les candidats **et notés 4 ou 5** sont gardés, sans doublon,
   4 au maximum. **L'IA ne peut ni inventer un livre, ni remplir la liste avec des livres hors sujet.** Si tout est
   retiré, la page dit franchement qu'aucun livre ne traite du sujet.
5. Si rien ne convient, l'IA le dit gentiment et propose le sujet le plus proche.

### Si l'IA est indisponible
Une **recherche par mots-clés** prend le relais : la demande est mise en minuscules, sans accents, les mots de
2 lettres ou moins et les mots vides (« livre », « cherche », « pour »…) sont retirés, puis chaque livre reçoit
un score : **titre ×3, catégorie ×2, auteurs ×2, éditeur ×1, résumé ×1**. Les mots de contexte (« examen »,
« prépare », « débuter », « cours »…) sont ignorés, et seuls les livres à au moins 40 % du meilleur score sont gardés :
mieux vaut peu de résultats que des résultats hors sujet.

### Dans le code
`src/AI/Catalogue/FichesLivres.php` (mots-clés, fiches), `src/AI/Catalogue/RecommandationLivres.php`,
`src/Controller/EspaceIAController.php`, `templates/espace_ia/index.html.twig`.

---

## 22. Outils IA du catalogue : analyse, achats, contrôle des fiches

Page **Intelligence artificielle → Espace IA** (`/ia`) : pour le bibliothécaire, trois onglets de plus après
« Trouver un livre » (un adhérent qui tente d'y aller reçoit un refus 403). Principe : **PHP rassemble les faits depuis la base, l'IA raisonne uniquement sur ces faits,
et rien ne modifie la base automatiquement.**

### Onglet « Analyse du catalogue »
- Les **chiffres s'affichent tout de suite**, sans IA : livres, exemplaires, empruntés, disponibles ; livres par
  catégorie ; **catégories sous-représentées** (moins de 60 % de la moyenne) ; éditeurs et auteurs les mieux
  représentés ; livres par décennie.
- **Analyser le catalogue** : l'IA donne une **vue d'ensemble** en citant les chiffres, avec des listes et du gras.
  Pour une question précise (« Quelle catégorie faut-il renforcer ? »), demandez à l'assistant (la mascotte) :
  il a les mêmes chiffres grâce à ses outils.

### Onglet « Conseils d'achat »
- Chiffres : pour chaque catégorie, **livres, emprunts et emprunts par livre** (la demande face à l'offre) ;
  les 6 titres et les 6 auteurs les plus empruntés ; les catégories sous-représentées ; le nombre de demandes d'emprunt.
- **Proposer des priorités d'achat** : l'IA repère les domaines très demandés avec peu de livres, les catégories
  sous-représentées et les auteurs très empruntés, puis propose **4 à 6 priorités** (**Haute**, **Moyenne**,
  **Basse**) avec une preuve chiffrée. Un exemple de titre n'est donné que si l'IA est sûre qu'il existe,
  et il est marqué **« à vérifier »**.

### Onglet « Contrôle des fiches »
Des **règles PHP** vérifient chaque livre :

| Problème | Règle |
|---|---|
| ISBN manquant | champ vide |
| ISBN invalide | la **clé de contrôle** ISBN-13 (ou ISBN-10) ne correspond pas |
| Aucun auteur | aucun auteur lié au livre |
| Résumé manquant ou trop court | vide, ou moins de 40 caractères |
| Année impossible | manquante, avant 1450 (imprimerie) ou dans le futur |
| Titre en double | deux livres avec le même titre |

L'IA propose ensuite une **correction** pour les 12 premières fiches (un meilleur résumé quand elle a assez
d'éléments ; pour un ISBN ou une année : « à vérifier sur le livre ou auprès de l'éditeur »). Un bouton
**Modifier** ouvre chaque fiche : c'est vous qui corrigez. Sans IA, les problèmes restent affichés.

### Dans le code
`src/AI/Catalogue/AnalyseCatalogue.php`, `src/AI/Catalogue/ControleFiches.php`,
`src/Controller/EspaceIAController.php`, `templates/espace_ia/`.

---

## 23. L'assistant du bibliothécaire

### À quoi ça sert
Donner au bibliothécaire les réponses du jour en une question : « Qui est en retard ? », « Que doit rendre Amir ? »,
« Qui a emprunté *Symfony* ? », « Combien de demandes en attente ? ».

### Comment ça marche
C'est la **même page Assistant**, mais l'application choisit l'assistant selon le **rôle connecté** :

| Rôle | Ce que voit l'IA | Outils |
|---|---|---|
| Adhérent | Seulement **ses** emprunts et le catalogue | `mes_emprunts`, `emprunts_en_retard`, `rechercher_livre`, `statistiques_catalogue` |
| Bibliothécaire | Toute l'activité de la bibliothèque | `emprunts_bibliotheque` (en retard, échéance proche, en cours), `recherche_adherent`, `activite_bibliotheque` (chiffres, demandes, plus empruntés, détenteurs d'un livre), `rechercher_livre`, `statistiques_catalogue` |

**Sécurité par minimisation des données** : les outils du personnel ne sont **jamais** proposés à un adhérent
(c'est vérifié par un test) ; un adhérent ne peut donc pas obtenir les données d'un autre, même en insistant.

Pour le bibliothécaire, la page montre des suggestions adaptées, et le bouton « Parler au bibliothécaire »
n'apparaît pas. L'assistant reste **en lecture seule** : il explique, et vous agissez dans les pages
**Emprunts**, **Demandes** ou **Adhérents**.

### Dans le code
`src/AI/Agent/AssistantConversationnel.php` (choix du rôle et consignes), `src/AI/Agent/AgentContext.php`
(tâche `BIBLIOTHECAIRE`), `src/AI/Tools/EmpruntsBibliothequeTool.php`, `RechercheAdherentTool.php`,
`ActiviteBibliothequeTool.php`.
