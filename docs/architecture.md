# Architecture

Sinistrack est une application web à deux composants indépendants : une API REST Laravel et une SPA React, servies derrière un unique point d'entrée Nginx.

## Vue d'ensemble

```mermaid
flowchart LR
    U[Navigateur] -->|HTTP :8080| N[Nginx]
    N -->|"/"| F["Frontend<br/>React + Vite"]
    N -->|"/api/* et /sanctum/*"| B["Backend<br/>Laravel + PHP-FPM"]
    B --> M[(MySQL 8.4)]
    B --> R[(Redis)]
    Q["Queue worker<br/>Laravel"] --> M
    Q --> R
    Q -->|SMTP| P["Mailpit<br/>emails de développement"]
```

- Le navigateur n'appelle qu'une origine (`http://localhost:8080`) : les cookies de session Sanctum et la protection CSRF fonctionnent sans configuration CORS.
- Nginx n'a pas accès aux fichiers de Laravel : il transmet les requêtes d'API à PHP-FPM.
- Redis porte le cache, les sessions et les files d'attente. Le worker `queue` traite les tâches asynchrones, notamment l'envoi des emails.
- En développement, Mailpit capture tous les emails sortants : rien ne quitte la machine.

## Services Docker

| Service | Image | Rôle | Exposition |
|---|---|---|---|
| `nginx` | nginx 1.27 | Reverse proxy | `0.0.0.0:8080` |
| `backend` | PHP 8.4-FPM (image dédiée) | Laravel | interne (9000) |
| `queue` | même image que `backend` | `php artisan queue:work redis` | aucune |
| `frontend` | Node 22 | Serveur Vite (développement) | interne (5173) |
| `mysql` | mysql 8.4 | Base de données | `127.0.0.1:3307` |
| `redis` | redis 7 | Cache, sessions, files | `127.0.0.1:6379` |
| `mailpit` | axllent/mailpit | Boîte mail de développement : capte les emails sortants | interface sur `127.0.0.1:8025`, SMTP interne (1025) |

`mysql` et `redis` attendent leur healthcheck avant le démarrage de `backend` et `queue`. Les identifiants sont définis une seule fois dans le `.env` racine et injectés dans les conteneurs Laravel par `docker-compose.yml`.

## Organisation du code

```text
backend/app/
├── Actions/
│   ├── Auth/             # ResetUserPassword
│   ├── Claims/           # CreateClaim, UpdateClaim, TransitionClaim, ReassignClaimManager,
│   │                     # ArchiveClaim, AddClaimNote
│   ├── Clients/          # CreateClient, UpdateClient, DeleteClient
│   ├── Users/            # CreateUser, UpdateUser, SetUserActiveStatus
│   └── Vehicles/         # CreateVehicle, UpdateVehicle, DeleteVehicle
├── Enums/                # Valeurs métier contrôlées (ClaimStatus porte la matrice de transitions)
├── Http/
│   ├── Controllers/Api/V1/   # Auth, PasswordReset, User, Client, Vehicle,
│   │                         # Claim, ClaimStatus, ClaimNote
│   ├── Middleware/           # EnsureUserIsActive
│   ├── Requests/             # Validation + autorisation (Form Requests)
│   └── Resources/            # User, Client, Vehicle, Claim, ClaimStatusHistory, ClaimNote
├── Models/               # Modèles Eloquent, relations et scopes (recherche, visibilité, retard)
├── Notifications/        # ResetPasswordNotification (en file d'attente)
├── Policies/             # UserPolicy, ClientPolicy, VehiclePolicy, ClaimPolicy
├── Services/             # AuditLogger, NumberGenerator
├── Support/              # Like (échappement et découpage des recherches)
└── Jobs/                                                          (prévu)

frontend/src/
├── api/ app/ components/ features/ hooks/ layouts/ routes/ utils/   (prévu)
```

L'arborescence du backend est en place pour les modules déjà livrés. Celle du frontend sera construite en Phase 6.

## Cycle d'une requête d'API

```mermaid
flowchart LR
    R[Requête] --> S["Sanctum<br/>session + CSRF"]
    S --> T[Rate limiting]
    T --> A["auth:sanctum"]
    A --> C["active<br/>compte actif ?"]
    C --> F["Form Request<br/>1. Policy<br/>2. Validation"]
    F --> K[Contrôleur]
    K --> X["Action<br/>transaction + audit"]
    X --> J[Resource JSON]
```

Principes :

- Les contrôleurs sont fins : ils reçoivent la requête et délèguent.
- L'**autorisation est vérifiée avant la validation** : un utilisateur non autorisé reçoit `403` sans connaître les règles de validation.
- La logique métier vit dans des **Actions**. Chacune exécute son opération et son écriture d'audit dans une même transaction : si l'audit échoue, rien n'est enregistré. Les Actions reçoivent l'acteur explicitement, ce qui les rend utilisables aussi par le seeder ou par des tâches asynchrones.
- Les **Resources** décident de ce qui sort : jamais de mot de passe, ni de chemin de stockage interne.
- Les erreurs sur `/api/*` sont toujours rendues en JSON, jamais en redirection.
- Les conflits métier (modification d'un dossier clôturé, suppression d'un client rattaché à des sinistres) sont signalés par une exception HTTP `409`, levée dans l'Action avant toute écriture. Les règles du workflow qui portent sur le champ `status` sont des erreurs de validation `422`.

## Authentification et autorisations

- **Sanctum en mode SPA** : cookie de session `HttpOnly`, jeton CSRF dans l'en-tête `X-XSRF-TOKEN`. Les sessions sont stockées dans Redis. Les jetons personnels sont réservés à de futures intégrations.
- **Rôles** : `admin`, `manager`, `expert`, `supervisor`, portés par l'enum `UserRole`.
- **Policies** : une par ressource (`UserPolicy`, `ClientPolicy`, `VehiclePolicy`, `ClaimPolicy`).
- **Middleware `active`** : un compte désactivé perd son accès immédiatement, même avec une session ouverte.
- **Invalidation des sessions** : le middleware `AuthenticateSession` de Sanctum, présent dans la chaîne des requêtes stateful, invalide une session dont le mot de passe a changé depuis son ouverture.
- **Garde-fous** : un administrateur ne peut ni désactiver son compte, ni changer son rôle.

| Ressource | Administrateur | Gestionnaire | Superviseur | Expert |
|---|---|---|---|---|
| Utilisateurs | tout | non | non | non |
| Clients et véhicules : consulter | oui | oui | oui | non |
| Clients et véhicules : créer, modifier | oui | oui | non | non |
| Clients et véhicules : supprimer | oui | non | non | non |
| Sinistres : lister et consulter | tous | tous | tous | uniquement ses dossiers |
| Sinistres : créer, modifier, changer le statut, archiver | oui | oui | non | non |
| Sinistres : changer le gestionnaire | oui | non | non | non |
| Sinistres : historique des statuts | oui | oui | oui | non |
| Notes : lire les notes internes | oui | oui | oui | non |
| Notes : écrire | oui | oui | non | oui (visibles par tous), dossiers affectés |

L'expert n'a pas accès au référentiel clients et véhicules : il voit l'assuré et le véhicule de ses missions via la fiche sinistre.

## Workflow des sinistres

Le cycle de vie est porté par l'enum `ClaimStatus`, qui expose deux matrices :

- `allowedTransitions()` : toutes les transitions que le workflow autorise depuis un statut, quel que soit l'acteur ;
- `manualTransitions()` : celles qu'un gestionnaire ou un administrateur peut demander directement à l'API. Les autres (affectation d'un expert, début d'expertise, soumission ou rejet d'un rapport) sont réservées au processus d'expertise de la Phase 5.

Toute modification de statut passe par l'Action `TransitionClaim`, jamais par une écriture directe :

```mermaid
flowchart TD
    A[Demande de transition] --> B["Verrou sur la ligne du dossier<br/>(lockForUpdate)"]
    B --> C{"Transition présente<br/>dans le workflow ?"}
    C -- non --> E1["422 transition non autorisée"]
    C -- oui --> D{"Demande directe de l'API<br/>et transition réservée<br/>à l'expertise ?"}
    D -- oui --> E2["422 effectuée par le processus d'expertise"]
    D -- non --> F{"Clôture sans rapport<br/>validé ?"}
    F -- oui --> E3["422 rapport validé requis"]
    F -- non --> G["Statut + closed_at<br/>+ historique + audit<br/>(même transaction)"]
```

- Le verrou empêche deux changements simultanés de se croiser.
- Les flux de la Phase 5 réutiliseront cette Action avec `manual: false`, ce qui garantit qu'un statut ne peut jamais être modifié en dehors de la matrice.
- La modification d'un dossier (`UpdateClaim`), le changement de gestionnaire et l'archivage prennent le même verrou et refusent (`409`) d'agir sur un dossier final.

La visibilité est portée à deux endroits cohérents : le scope `Claim::visibleTo()` filtre les listes, et `ClaimPolicy::view()` protège le détail, l'historique et les notes. Un expert n'accède qu'aux dossiers où il a une affectation non annulée.

## Numéros automatiques

`NumberGenerator` fournit des numéros sans doublon ni trou (`CLI-000001` pour les clients, `CLM-2026-000001` pour les sinistres, avec une séquence par année). Il s'appuie sur la table `number_sequences` et une seule requête MySQL atomique : la ligne de séquence reste verrouillée jusqu'à la fin de la transaction qui crée l'enregistrement. Deux créations simultanées sont donc sérialisées, et un numéro n'est consommé que si la création est validée. Le détail est dans `docs/database.md`.

## Recherche

Les listes de clients, de véhicules et de sinistres partagent le même principe, porté par des scopes Eloquent :

- la saisie est découpée en mots (cinq au maximum) ;
- **chaque mot** doit correspondre à au moins un des champs interrogés (nom, contact, adresse, numéro, immatriculation, VIN, marque, modèle, propriétaire, lieu du sinistre, numéro de police) ;
- les caractères joker `%` et `_` tapés par l'utilisateur sont échappés (`App\Support\Like`) ;
- l'immatriculation est comparée avec et sans tirets ;
- les colonnes de tri sont limitées à une liste blanche validée par la Form Request ;
- les filtres de la liste des sinistres (statuts, assureur, gestionnaire, expert, période, retard, archivage) s'ajoutent à la recherche.

## Réinitialisation du mot de passe

```mermaid
sequenceDiagram
    participant S as SPA React
    participant L as Laravel
    participant Q as Worker queue
    participant M as Mailpit
    S->>L: POST /auth/forgot-password (email)
    L-->>S: 200 (réponse identique pour tous)
    L->>Q: notification en file d'attente (si compte actif)
    Q->>M: email avec lien vers /reset-password?token=…
    S->>L: POST /auth/reset-password (token, email, mot de passe)
    L-->>S: 200 ou 422 (message identique en cas d'échec)
    Note over L: jeton consommé, jetons d'API révoqués, audit
```

- La réponse à `forgot-password` ne dépend jamais de l'existence du compte, et l'envoi est asynchrone : ni le contenu ni la durée de la réponse ne permettent de deviner quelles adresses sont enregistrées.
- Le lien pointe vers l'application React (même origine que l'API), valable 60 minutes, à usage unique.
- Un compte désactivé ne reçoit pas d'email et ne peut pas réinitialiser son mot de passe.
- Après une réinitialisation : les jetons d'API sont révoqués, le `remember_token` est renouvelé, les sessions ouvertes sont invalidées (voir plus haut) et l'opération est enregistrée dans l'audit.

## Décisions de sécurité

| Décision | Statut |
|---|---|
| Sanctum en mode SPA (cookies, protection CSRF) | En place |
| Autorisations par Policies, vérifiées dans les Form Requests | En place |
| Validation systématique par Form Requests | En place |
| Rate limiting (connexion : 5/min par email + IP ; réinitialisation : 3/min par email + IP ; API : 120/min) | En place |
| Réponse de connexion identique quelle que soit la cause de l'échec | En place |
| Politique de mot de passe (12 caractères, casse, chiffres, fuites en production) | En place |
| Réinitialisation du mot de passe : réponse uniforme, envoi par la file d'attente, lien à usage unique, jetons d'API révoqués | En place |
| Sessions invalidées lors d'un changement de mot de passe (`AuthenticateSession`) | En place |
| Contrôle d'accès par dossier : un expert ne voit que ses dossiers affectés, un identifiant deviné donne `403` | En place |
| Workflow des sinistres contrôlé côté backend : matrice de transitions, verrou de ligne, clôture conditionnée | En place |
| Journal d'audit des opérations sensibles, sans secret | En place |
| Aucune donnée personnelle (client, description de sinistre) dupliquée dans le journal d'audit immuable | En place |
| Assignation de masse maîtrisée (`$fillable` sans rôle, statut, numéros, gestionnaire ni dates système) | En place |
| Recherche : motifs `LIKE` échappés et colonnes de tri en liste blanche | En place |
| Numéros de client et de dossier générés par le serveur, jamais fournis par l'appelant | En place |
| Notes internes invisibles pour les experts, y compris par l'API | En place |
| Erreurs sans détail interne (santé de l'API : `ok` / `error` uniquement) | En place |
| MySQL, Redis et Mailpit non accessibles depuis le réseau (liés à `127.0.0.1`) | En place |
| Tests isolés sur une base dédiée, avec garde-fou au démarrage | En place |
| Documents stockés hors du répertoire public, téléchargement authentifié | Prévu (Phase 5) |
| Validation du type, de la taille et du contenu des fichiers | Prévu (Phase 5) |
| Procédure d'anonymisation des données personnelles (RGPD) | À définir |

## Tests

PHPUnit sur MySQL, dans une base dédiée `sinistrack_test`. `phpunit.xml` impose l'environnement de test, et `tests/TestCase.php` vérifie à la création de l'application que Laravel utilise bien l'environnement `testing` et une base se terminant par `_test`. Dans le cas contraire, les tests sont refusés avant toute migration. Cette protection existe parce que les variables d'environnement du conteneur de développement prennent sinon le pas sur celles de PHPUnit et feraient exécuter `migrate:fresh` sur la base de développement.

Pour la même raison, le courrier est forcé sur le pilote `array` dans `phpunit.xml` : sans cela, les tests enverraient de vrais emails vers Mailpit.

Les tests simulent une requête issue de la SPA (en-tête `Referer`) pour que Sanctum démarre la session, et la protection CSRF est désactivée automatiquement par Laravel en environnement de test.

Organisation :

- le trait `Tests\Concerns\SignsIn` connecte un utilisateur d'un rôle donné (`signIn`) ou un expert avec son profil (`signInAsExpert`) ;
- les matrices d'autorisation utilisent des *data providers* pour tester chaque rôle ;
- les factories créent des jeux de données cohérents (un véhicule appartient au client de son sinistre, une affectation porte sur le même dossier et le même expert que son rapport) ;
- un test unitaire (`ClaimStatusTest`) vérifie la cohérence de la matrice de transitions : les statuts finaux n'ont aucune sortie, les transitions manuelles sont un sous-ensemble des transitions autorisées, tout statut ouvert peut être annulé et tout statut est atteignable depuis « Déclaré » ;
- le seeder est lui-même testé : il crée les utilisateurs, les clients, les véhicules et douze sinistres avec un historique cohérent.

## Environnements

- **Développement** : `docker compose up -d --build`, volumes montés, Vite avec rechargement à chaud, emails captés par Mailpit.
- **Production** (prévu en Phase 8) : Dockerfiles dédiés, build React servi par Nginx, MySQL et Redis non exposés, cookies de session `Secure`, Mailpit remplacé par un vrai serveur SMTP (variables `MAIL_*`).
