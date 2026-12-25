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
    B --> D[("Disque privé<br/>documents")]
    Q["Queue worker<br/>Laravel"] --> M
    Q --> R
    Q -->|SMTP| P["Mailpit<br/>emails de développement"]
    S["Scheduler<br/>Laravel"] --> M
    S --> R
```

- Le navigateur n'appelle qu'une origine (`http://localhost:8080`) : les cookies de session Sanctum et la protection CSRF fonctionnent sans configuration CORS.
- Nginx n'a pas accès aux fichiers de Laravel : il transmet les requêtes d'API à PHP-FPM. Il n'expose aucun répertoire de stockage.
- Redis porte le cache, les sessions et les files d'attente. Le worker `queue` traite les tâches asynchrones (envoi des emails). Le `scheduler` exécute les tâches planifiées (relance des dossiers en retard).
- Les documents des dossiers sont écrits sur un disque privé (`storage/app/private/documents`), servis uniquement par l'API après contrôle des droits.
- En développement, Mailpit capture tous les emails sortants : rien ne quitte la machine.

## Services Docker

| Service | Image | Rôle | Exposition |
|---|---|---|---|
| `nginx` | nginx 1.27 | Reverse proxy | `0.0.0.0:8080` |
| `backend` | PHP 8.4-FPM (image dédiée) | Laravel | interne (9000) |
| `queue` | même image que `backend` | `php artisan queue:work redis` | aucune |
| `scheduler` | même image que `backend` | `php artisan schedule:work` | aucune |
| `frontend` | Node 22 | Serveur Vite (développement) | interne (5173) |
| `mysql` | mysql 8.4 | Base de données | `127.0.0.1:3307` |
| `redis` | redis 7 | Cache, sessions, files | `127.0.0.1:6379` |
| `mailpit` | axllent/mailpit | Boîte mail de développement | interface sur `127.0.0.1:8025`, SMTP interne (1025) |

`mysql` et `redis` attendent leur healthcheck avant le démarrage de `backend`, `queue` et `scheduler`. Les identifiants sont définis une seule fois dans le `.env` racine et injectés dans les conteneurs Laravel par `docker-compose.yml`.

## Organisation du code

```text
backend/app/
├── Actions/
│   ├── Auth/             # ResetUserPassword
│   ├── Claims/           # CreateClaim, UpdateClaim, TransitionClaim, ReassignClaimManager,
│   │                     # ArchiveClaim, AddClaimNote
│   ├── Clients/          # CreateClient, UpdateClient, DeleteClient
│   ├── Documents/        # UploadDocument, DeleteDocument
│   ├── Expertise/        # AssignExpert, CancelAssignment, StartExpertise, CreateReport,
│   │                     # UpdateReport, SubmitReport, ValidateReport, RejectReport
│   ├── Users/            # CreateUser, UpdateUser, SetUserActiveStatus
│   └── Vehicles/         # CreateVehicle, UpdateVehicle, DeleteVehicle
├── Console/Commands/     # NotifyOverdueClaims
├── Enums/                # Valeurs métier contrôlées (ClaimStatus porte la matrice de transitions)
├── Http/
│   ├── Controllers/Api/V1/   # Auth, PasswordReset, User, Client, Vehicle, Claim, ClaimStatus,
│   │                         # ClaimNote, Expert, Assignment, Report, Document, Notification
│   ├── Middleware/           # EnsureUserIsActive
│   ├── Requests/             # Validation + autorisation (Form Requests)
│   └── Resources/            # Représentations JSON de chaque ressource
├── Models/               # Modèles Eloquent, relations et scopes (recherche, visibilité, retard)
├── Notifications/        # ResetPasswordNotification (email, en file), ClaimNotification (base)
├── Policies/             # User, Client, Vehicle, Claim, Expert, Assignment, ExpertReport, ClaimDocument
├── Services/             # AuditLogger, NumberGenerator
└── Support/              # Like (échappement et découpage des recherches)

frontend/src/
├── api/ app/ components/ features/ hooks/ layouts/ routes/ utils/   (prévu en Phase 6)
```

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
- La logique métier vit dans des **Actions**. Chacune prend le verrou de la ligne qu'elle modifie, vérifie l'état, applique le changement, puis écrit l'audit (et les notifications) dans la même transaction : si une étape échoue, rien n'est enregistré. Les Actions reçoivent l'acteur explicitement, ce qui les rend utilisables par le seeder ou par des tâches asynchrones.
- Les **Resources** décident de ce qui sort : jamais de mot de passe, ni de chemin de stockage interne.
- Les erreurs sur `/api/*` sont toujours rendues en JSON, jamais en redirection.
- Un **état incompatible** (dossier final, rapport déjà soumis…) est signalé par une exception HTTP `409` levée dans l'Action avant toute écriture ; une **donnée invalide ou incomplète** par une erreur de validation `422`.

## Authentification et autorisations

- **Sanctum en mode SPA** : cookie de session `HttpOnly`, jeton CSRF dans l'en-tête `X-XSRF-TOKEN`. Les sessions sont stockées dans Redis. Les jetons personnels sont réservés à de futures intégrations.
- **Rôles** : `admin`, `manager`, `expert`, `supervisor`, portés par l'enum `UserRole`.
- **Policies** : une par ressource. Les droits fins (ex. « l'expert propriétaire du rapport ») y sont décrits ; l'état métier (ex. « le rapport est en brouillon ») est vérifié dans les Actions.
- **Middleware `active`** : un compte désactivé perd son accès immédiatement, même avec une session ouverte.
- **Invalidation des sessions** : le middleware `AuthenticateSession` de Sanctum invalide une session dont le mot de passe a changé depuis son ouverture.
- **Garde-fous** : un administrateur ne peut ni désactiver son compte, ni changer son rôle. Un expert ne valide jamais un rapport, y compris le sien.

| Ressource | Administrateur | Gestionnaire | Superviseur | Expert |
|---|---|---|---|---|
| Utilisateurs | tout | non | non | non |
| Clients et véhicules : consulter | oui | oui | oui | non |
| Clients et véhicules : créer, modifier | oui | oui | non | non |
| Clients et véhicules : supprimer | oui | non | non | non |
| Sinistres : lister et consulter | tous | tous | tous | uniquement ses dossiers |
| Sinistres : créer, modifier, statut, archiver | oui | oui | non | non |
| Sinistres : changer le gestionnaire | oui | non | non | non |
| Sinistres : historique des statuts | oui | oui | oui | non |
| Notes : lire les notes internes | oui | oui | oui | non |
| Notes : écrire | oui | oui | non | oui (visibles par tous), dossiers affectés |
| Experts : liste | oui | oui | oui | non |
| Affectations : affecter, annuler | oui | oui | non | non |
| Affectations : démarrer l'expertise | oui | oui | non | la sienne |
| Rapports : créer, modifier, soumettre | non | non | non | le sien |
| Rapports : valider, rejeter | oui | oui | non | non |
| Documents : consulter, télécharger | oui | oui | oui | dossiers affectés |
| Documents : déposer | toutes catégories | toutes catégories | non | photos, rapports, autres |
| Documents : supprimer | oui | oui | non | ses propres dépôts |

L'expert n'a pas accès au référentiel clients et véhicules : il voit l'assuré et le véhicule de ses missions via la fiche sinistre.

## Workflow des sinistres

Le cycle de vie est porté par l'enum `ClaimStatus`, qui expose deux matrices :

- `allowedTransitions()` : toutes les transitions que le workflow autorise depuis un statut, quel que soit l'acteur ;
- `manualTransitions()` : celles qu'un gestionnaire ou un administrateur peut demander directement à l'API. Les autres sont réservées au processus d'expertise.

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

## Processus d'expertise

Les Actions d'expertise appellent `TransitionClaim` avec `manual: false`. Un statut ne peut donc jamais être modifié en dehors de la matrice, et une étape d'expertise ne peut pas être « sautée » par l'API générique.

```mermaid
sequenceDiagram
    participant G as Gestionnaire
    participant E as Expert
    participant API as Laravel
    G->>API: affecter un expert (dossier en attente d'expertise)
    API-->>E: notification d'affectation (dossier : expertise planifiée)
    E->>API: démarrer l'expertise (dossier : expertise en cours)
    E->>API: rédiger le rapport (brouillon), puis le soumettre
    API-->>G: notification de rapport soumis (dossier : rapport soumis)
    G->>API: passer le dossier en attente de validation, puis valider ou rejeter
    API-->>E: notification de validation ou de rejet (rejet : dossier rejeté)
    E->>API: corriger le rapport rejeté (dossier : expertise en cours) et le soumettre à nouveau
    G->>API: clôturer le dossier (rapport validé obligatoire)
```

| Action | Affectation | Dossier |
|---|---|---|
| Affecter un expert | créée `planned` | En attente d'expertise → Expertise planifiée |
| Annuler (planifiée seulement) | `cancelled` | Expertise planifiée → En attente d'expertise |
| Démarrer l'expertise | `in_progress` | Expertise planifiée → Expertise en cours |
| Soumettre le rapport | inchangée | Expertise en cours → Rapport soumis |
| Valider le rapport | `completed` | inchangé (la clôture reste manuelle) |
| Rejeter le rapport | inchangée | En attente de validation → Rejeté |
| Corriger un rapport rejeté | inchangée | Rejeté → Expertise en cours |

La visibilité est portée à deux endroits cohérents : le scope `Claim::visibleTo()` filtre les listes, et `ClaimPolicy::view()` protège le détail, l'historique, les notes, les affectations, les rapports et les documents. Un expert n'accède qu'aux dossiers où il a une affectation non annulée.

## Documents

```mermaid
flowchart LR
    U[Dépôt] --> V["Validation<br/>taille ≤ 10 Mo<br/>type détecté sur le contenu<br/>catégorie selon le rôle"]
    V --> N["Nom généré<br/>claims/id/uuid.ext"]
    N --> D[("Disque privé<br/>documents")]
    N --> M["Métadonnées en base<br/>+ audit"]
    T[Téléchargement] --> P["Policy : droits sur le dossier"]
    P --> A["Audit + réponse en pièce jointe"]
```

- **Stockage privé** : disque `documents` (`storage/app/private/documents`), aucun lien symbolique public, aucune route Nginx vers ce dossier.
- **Nom généré** : le nom envoyé par l'utilisateur n'entre jamais dans un chemin. Il est conservé, nettoyé (sans séparateur de chemin ni caractère de contrôle), pour l'affichage.
- **Type vérifié sur le contenu** (JPEG, PNG, WebP, PDF) et non sur l'extension ou le type annoncé ; l'extension stockée est déduite du type détecté.
- **Téléchargement** : uniquement par l'endpoint authentifié, en pièce jointe avec `X-Content-Type-Options: nosniff`, et audité.
- **Suppression logique** : le fichier reste sur le disque. Un dossier final est figé : plus de dépôt ni de suppression.
- **Cohérence** : si l'enregistrement en base échoue après l'écriture du fichier, celui-ci est supprimé (pas d'orphelin).

## Notifications et tâches planifiées

- Les notifications applicatives (affectation, annulation, rapport soumis, validé, rejeté, retard) sont écrites en base (`notifications`) **dans la transaction de l'action** qui les déclenche : atomiques, sans dépendre du worker. Elles ne contiennent que le numéro du dossier et un message.
- L'email de réinitialisation du mot de passe, lui, passe par la file d'attente Redis et le worker `queue`.
- La commande `claims:notify-overdue` est planifiée chaque jour à 07:00 (heure de Paris) par le service `scheduler`. Elle prévient le gestionnaire (ou les administrateurs si le gestionnaire est inactif) **une seule fois par échéance dépassée** : la colonne `claims.overdue_notified_for` mémorise l'échéance déjà signalée.

## Numéros automatiques

`NumberGenerator` fournit des numéros sans doublon ni trou (`CLI-000001` pour les clients, `CLM-2026-000001` pour les sinistres, avec une séquence par année). Il s'appuie sur la table `number_sequences` et une seule requête MySQL atomique : la ligne de séquence reste verrouillée jusqu'à la fin de la transaction qui crée l'enregistrement. Deux créations simultanées sont donc sérialisées, et un numéro n'est consommé que si la création est validée.

## Recherche

Les listes de clients, de véhicules, de sinistres et d'experts partagent le même principe, porté par des scopes Eloquent :

- la saisie est découpée en mots (cinq au maximum) ;
- **chaque mot** doit correspondre à au moins un des champs interrogés ;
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
- Le lien pointe vers l'application React, valable 60 minutes, à usage unique. Un compte désactivé ne reçoit pas d'email.
- Après une réinitialisation : jetons d'API révoqués, `remember_token` renouvelé, sessions ouvertes invalidées, opération auditée.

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
| Contrôle d'accès par dossier : un expert ne voit que ses dossiers, rapports et documents ; un identifiant deviné donne `403` | En place |
| Workflow des sinistres contrôlé côté backend : matrice de transitions, verrou de ligne, clôture conditionnée | En place |
| Un expert ne valide jamais un rapport ; les étapes d'expertise ne peuvent pas être forcées par l'API de statut | En place |
| Documents : stockage privé, nom généré, type vérifié sur le contenu, taille limitée, téléchargement authentifié et audité, pièce jointe + `nosniff` | En place |
| Journal d'audit des opérations sensibles, sans secret | En place |
| Aucune donnée personnelle (client, description, rapport) dupliquée dans le journal d'audit immuable | En place |
| Assignation de masse maîtrisée (`$fillable` sans rôle, statut, numéros, gestionnaire ni dates système) | En place |
| Recherche : motifs `LIKE` échappés et colonnes de tri en liste blanche | En place |
| Numéros de client et de dossier générés par le serveur, jamais fournis par l'appelant | En place |
| Notes internes invisibles pour les experts, y compris par l'API | En place |
| Notifications sans donnée personnelle (numéro de dossier et message) | En place |
| Erreurs sans détail interne (santé de l'API : `ok` / `error` uniquement) | En place |
| MySQL, Redis et Mailpit non accessibles depuis le réseau (liés à `127.0.0.1`) | En place |
| Tests isolés sur une base dédiée, avec garde-fou au démarrage | En place |
| Analyse antivirus des fichiers déposés | À prévoir |
| Procédure d'anonymisation des données personnelles (RGPD) et purge des documents supprimés | À définir |

## Tests

PHPUnit sur MySQL, dans une base dédiée `sinistrack_test`. `phpunit.xml` impose l'environnement de test, et `tests/TestCase.php` vérifie à la création de l'application que Laravel utilise bien l'environnement `testing` et une base se terminant par `_test`. Dans le cas contraire, les tests sont refusés avant toute migration. Cette protection existe parce que les variables d'environnement du conteneur de développement prennent sinon le pas sur celles de PHPUnit et feraient exécuter `migrate:fresh` sur la base de développement.

Pour la même raison, le courrier est forcé sur le pilote `array`, et les tests de documents utilisent un disque factice (`Storage::fake('documents')`) : ni email ni fichier réel n'est produit.

Organisation :

- le trait `Tests\Concerns\SignsIn` connecte un utilisateur d'un rôle donné (`signIn`) ou un expert avec son profil (`signInAsExpert`) ; `BuildsExpertiseData` prépare des dossiers dans un état d'expertise donné ;
- les matrices d'autorisation utilisent des *data providers* pour tester chaque rôle ;
- les factories créent des jeux de données cohérents (un véhicule appartient au client de son sinistre, une affectation porte sur le même dossier et le même expert que son rapport) ;
- un test unitaire vérifie la cohérence de la matrice de transitions ;
- un test de bout en bout rejoue le parcours complet du cahier des charges, de la déclaration à la clôture, avec l'historique complet ;
- les documents sont testés avec de vrais fichiers pour le contrôle du contenu (un script renommé en `.jpg` est refusé) ;
- la commande de relance est testée (une seule alerte par échéance, dossiers finaux ignorés, repli sur les administrateurs) ;
- le seeder est lui-même testé.

## Environnements

- **Développement** : `docker compose up -d --build`, volumes montés, Vite avec rechargement à chaud, emails captés par Mailpit.
- **Production** (prévu en Phase 8) : Dockerfiles dédiés, build React servi par Nginx, MySQL et Redis non exposés, cookies de session `Secure`, Mailpit remplacé par un vrai serveur SMTP (variables `MAIL_*`), volume persistant pour `storage/app/private/documents`, scheduler et worker supervisés.
