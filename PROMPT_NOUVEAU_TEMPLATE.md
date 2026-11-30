# Prompt : créer de zéro une application Symfony avec agent IA

> À copier dans l'agent de votre ami, ouvert sur un **dossier vide**.
> Remplacer d'abord les trois lignes entre crochets : **[SUJET]**, **[TEMPLATE]** et **[MISSION DE L'AGENT]**.

---

Tu vas créer **de zéro** une application web complète avec **Symfony**, dans le dossier ouvert (vide).
Je suis étudiant : avance **phase par phase**, explique chaque étape simplement en français, et **attends ma
validation à la fin de chaque phase** avant de passer à la suivante.

## Le projet

**Sujet de l'application :** [SUJET : par exemple « gestion d'un club de sport (membres, séances,
réservations) », « gestion des stages d'une école (étudiants, entreprises, conventions) »,
« gestion d'une pharmacie (médicaments, ventes, stocks) ». Décrire en 2 ou 3 phrases ce que fait l'application
et qui l'utilise.]

**Template / style :** [TEMPLATE : dossier ou archive d'un template HTML/Bootstrap à intégrer, ou description du
style voulu (couleurs, ambiance). Si rien n'est donné, propose un design sobre et original, adapté au sujet.]

**Mission de l'agent IA :** [MISSION DE L'AGENT : ce que l'agent autonome surveille et décide, par exemple
« repérer les réservations non confirmées et préparer des relances ». Si rien n'est donné, propose 2 ou 3
missions adaptées au sujet et demande laquelle choisir.]

L'application doit être **originale** : construis-la à partir du sujet ci-dessus, sans recopier un autre projet
que tu connaîtrais.

## Règles générales (pour toutes les phases)

- **Symfony récent** (vérifie la dernière version stable compatible avec le PHP installé : `php -v`).
- Ajoute chaque fonctionnalité avec `composer require <paquet>` et laisse **Flex** configurer le bundle :
  ne modifie pas `config/bundles.php` à la main.
- **Attributs PHP** partout : `#[Route]`, `#[IsGranted]`, `#[Assert\...]`, `#[AsCommand]`,
  `#[AsMessageHandler]`… Pas de routes en YAML.
- **Autowiring** : constructeurs typés, `#[Autowire]` pour les paramètres et variables d'environnement.
- **Contrôleurs minces** : la logique métier va dans des **services** (`src/Service/`).
- Doctrine : chaque changement de schéma passe par `make:migration` puis `doctrine:migrations:migrate`,
  **jamais** `doctrine:schema:update`.
- `maker-bundle` : passe tous les arguments et `--no-interaction` (sinon la commande attend une saisie).
- Formulaires avec le composant **Form**, validation avec **Validator**, liens avec `path()` dans Twig.
- **Secrets** (mot de passe de base, clé d'API) uniquement dans `.env.local`, jamais dans `.env`.
- Interface en **français**, fichiers en UTF-8 sans BOM.
- **Pas de fausses données affichées comme vraies** ; les données de démonstration passent par des fixtures.
- Une fonctionnalité n'est finie que si elle a un **test** qui l'utilise comme un vrai utilisateur
  (requête HTTP pour une page, appel de service pour un service).
- Ne fais aucun commit et ne supprime aucune donnée sans me demander.

## Phase 0 : analyse et plan (aucun code)

Avant d'écrire du code, rends un plan :

1. les **entités** et leurs relations (un tableau), à partir du sujet ;
2. les **rôles** (au minimum un utilisateur et un administrateur) et qui fait quoi ;
3. les **pages** (adresse, rôle, contenu) ;
4. les **règles métier** (limites, durées, statuts, calculs) ;
5. la mission de l'agent IA et ses actions permises ;
6. la base de données (MySQL par défaut) et les prérequis à installer.

Attends ma validation.

## Phase 1 : installation

- Créer le projet (`symfony new` ou `composer create-project symfony/skeleton`, puis `webapp` si utile).
- Base de données dans `.env.local`, `doctrine:database:create`.
- `maker-bundle`, `orm-pack`, `twig`, `form`, `validator`, `security-bundle`, `asset-mapper`, `test-pack`.
- Vérifier : `php bin/console about`, page d'accueil qui s'affiche.

## Phase 2 : entités et données

- Entités avec `make:entity`, relations, contraintes `#[Assert\...]`, migrations.
- **Statuts calculés** plutôt que stockés quand ils dépendent des dates (pour ne jamais être périmés).
- **Fixtures** de démonstration réalistes (`doctrine/doctrine-fixtures-bundle`), avec des comptes de test
  documentés (uniquement pour le développement local).

## Phase 3 : authentification et rôles

- `make:user`, `make:security:form-login` (ou `make:auth`), `make:registration-form`.
- Rôles et hiérarchie (`role_hierarchy`), `#[IsGranted]` sur les contrôleurs.
- Une commande `app:create-admin` pour créer un administrateur.
- Tests : accès refusé sans connexion, accès selon le rôle.

## Phase 4 : CRUD et règles métier

- CRUD avec `make:crud` pour chaque entité utile, puis nettoyage.
- Les règles métier dans des services, avec des messages d'erreur clairs (messages flash).
- Recherche et filtres sur les listes principales.
- Un **tableau de bord** pour l'administrateur : chiffres clés et graphiques calculés à partir des vraies données.
- Tests des services (règles) et des pages.

## Phase 5 : design

- Intégrer le template (ou créer le design) avec **AssetMapper** (pas de Node, pas de build).
- Un gabarit commun (`templates/layouts/`), un menu dont les entrées dépendent du rôle, un en-tête, les messages flash.
- Couleurs et polices en **variables CSS**, composants réutilisables (macros Twig).
- Responsive (téléphone 375 px, tablette, ordinateur), accessible (contraste, `alt`, `aria-label`).
- Vérifier chaque page dans le navigateur, avec chaque rôle.

## Phase 6 : agent IA

### Architecture

Tout le code IA dans `src/AI/`, **isolé du code métier** :

| Dossier | Rôle |
|---|---|
| `Llm/` | Interface `LlmClientInterface` (`chat(messages, options)` → texte, appels d'outils, durée, tokens) et un client HTTP vers le fournisseur. Options : outils, **sortie JSON imposée par un schéma**, température, plafond de tokens. Erreurs traduites en messages clairs. |
| `Tools/` | Interface d'outil (nom, description, schéma JSON des paramètres, `executer()`), découverte par tag (`#[AutoconfigureTag]` + `#[AutowireIterator]`) dans un `ToolRegistry`. Outils **en lecture seule**. |
| `Agent/` | Le cycle (`AgentRunner`), le contexte d'une tâche, l'assistant conversationnel. |
| `Reasoning/` | Analyse avec outils (3 tours au plus), puis **décision en JSON** (action, justification, message, fait à retenir). |
| `Planning/` | Ordre et nombre de cas par exécution (les plus urgents d'abord, avec un plafond). |
| `Memory/` | Mémoire persistante par personne ou objet suivi, **sans données sensibles**. |
| `Safety/` | Règles (actions permises selon la situation) et **validateur** de chaque proposition. |

Cycle, pour chaque cas :

```
observer (PHP) → appliquer les règles (PHP) → planifier → se souvenir
  → raisonner (IA + outils) → valider (PHP) → exécuter → planifier un suivi → mémoriser
```

### Principe central : l'IA propose, le PHP décide

- Le PHP calcule les faits et la **liste des actions permises** ; le modèle choisit seulement parmi elles.
- Le validateur vérifie l'action, les faits cités, et l'absence de montant, lien ou règle inventés ; un texte
  douteux est remplacé par un modèle de texte PHP.
- Le modèle **n'écrit jamais en base**. Si l'IA tombe, les règles PHP décident seules.
- **Mode simulation par défaut** : rien n'est envoyé à personne tant qu'un vrai canal n'est pas validé.

### Autonomie et sûreté

- `composer require symfony/messenger symfony/scheduler symfony/lock symfony/http-client`.
- Exécution par **Messenger** (worker `messenger:consume`), tournée automatique par **Scheduler**
  (fréquence dans une variable d'environnement), bouton « Lancer l'agent » (POST + CSRF) et commande console.
- **Lock** : une seule exécution à la fois. Anti-doublon et délai minimum entre deux actions.
- Exécution bloquée marquée « abandonnée » après un délai.
- **Journal** : entités pour les exécutions et les décisions (proposition de l'IA, action finale,
  corrections), affichées sur une page d'administration.

### Fournisseur d'IA

- Demande-moi le fournisseur. Par défaut : une API compatible OpenAI (par exemple **OpenRouter**), appelée
  avec le HttpClient de Symfony.
- Adresse, modèle et délai dans `.env` ; la **clé d'API uniquement dans `.env.local`**. Ne la répète jamais.
- Commande `app:ai:check` : le service répond, le modèle répond en texte, et en JSON structuré.

## Phase 7 : assistant conversationnel

- Un chat pour l'utilisateur connecté, qui répond grâce aux outils (lecture seule).
- Il ne voit que **ses propres données** : l'utilisateur est fixé par l'application, jamais par le modèle.
- **Injection de prompt** : la question est délimitée et traitée comme une donnée, jamais comme une consigne.
- Discussions séparées avec historique, **Entrée** pour envoyer, limite de questions par heure,
  réponse de secours sans IA, sources affichées, texte du modèle échappé (pas de `|raw`).
- Option « **Parler à un humain** » : l'administrateur est notifié (pastille dans le menu) et répond dans le
  même fil ; pendant ce temps, l'IA ne répond pas.

## Phase 8 : tests et documentation

- Un **faux client IA** pour les tests (réponses préparées, aucun appel réseau), `MockClock` pour les dates,
  `MockHttpClient` pour le client HTTP.
- Tester : règles métier, sécurité, validateur, cycle de l'agent (décision valide, corrigée, repli),
  verrou et anti-doublon, isolation des données de l'assistant, injection de prompt.
- `php bin/phpunit` : tout doit passer.
- Un **README en français** : présentation, installation, démarrage (serveur + worker), comptes de test,
  utilisation, fonctionnement de l'agent, architecture du code, commandes, configuration, tests, sécurité,
  dépannage.

## À chaque fin de phase

```bash
php bin/console lint:container
php bin/console lint:twig templates/
php bin/phpunit
```

Puis : un essai réel dans le navigateur, la liste des fichiers créés ou modifiés, ce qu'il reste à faire, et
**attends ma validation**.
