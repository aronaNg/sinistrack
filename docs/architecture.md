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
```

- Le navigateur n'appelle qu'une origine (`http://localhost:8080`) : les cookies de session Sanctum et la protection CSRF fonctionnent sans configuration CORS.
- Nginx n'a pas accès aux fichiers de Laravel : il transmet les requêtes d'API à PHP-FPM.
- Redis porte le cache, les sessions et les files d'attente. Le worker `queue` traite les tâches asynchrones.

## Services Docker

| Service | Image | Rôle | Exposition |
|---|---|---|---|
| `nginx` | nginx 1.27 | Reverse proxy | `0.0.0.0:8080` |
| `backend` | PHP 8.4-FPM (image dédiée) | Laravel | interne (9000) |
| `queue` | même image que `backend` | `php artisan queue:work redis` | aucune |
| `frontend` | Node 22 | Serveur Vite (développement) | interne (5173) |
| `mysql` | mysql 8.4 | Base de données | `127.0.0.1:3307` |
| `redis` | redis 7 | Cache, sessions, files | `127.0.0.1:6379` |

`mysql` et `redis` attendent leur healthcheck avant le démarrage de `backend` et `queue`. Les identifiants sont définis une seule fois dans le `.env` racine et injectés dans les conteneurs Laravel par `docker-compose.yml`.

## Organisation du code

```text
backend/app/
├── Actions/Users/        # CreateUser, UpdateUser, SetUserActiveStatus      (en place)
├── Enums/                # Valeurs métier contrôlées                        (en place)
├── Http/
│   ├── Controllers/Api/V1/   # AuthController, UserController               (en place)
│   ├── Middleware/           # EnsureUserIsActive                           (en place)
│   ├── Requests/             # Validation + autorisation (Form Requests)    (en place)
│   └── Resources/            # UserResource                                 (en place)
├── Models/               # Modèles Eloquent et relations                    (en place)
├── Policies/             # UserPolicy                                       (en place)
├── Services/             # AuditLogger                                      (en place)
└── Jobs/ et Notifications/                                                  (prévu)

frontend/src/
├── api/ app/ components/ features/ hooks/ layouts/ routes/ utils/           (prévu)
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
- La logique métier vit dans des **Actions**. Chacune exécute son opération et son écriture d'audit dans une même transaction : si l'audit échoue, rien n'est enregistré.
- Les **Resources** décident de ce qui sort : jamais de mot de passe, ni de chemin de stockage interne.
- Les erreurs sur `/api/*` sont toujours rendues en JSON, jamais en redirection.

## Authentification et autorisations

- **Sanctum en mode SPA** : cookie de session `HttpOnly`, jeton CSRF dans l'en-tête `X-XSRF-TOKEN`. Les sessions sont stockées dans Redis. Les jetons personnels sont réservés à de futures intégrations.
- **Rôles** : `admin`, `manager`, `expert`, `supervisor`, portés par l'enum `UserRole`.
- **Policies** : la gestion des utilisateurs est réservée à l'administrateur (`UserPolicy`). Les Policies des sinistres, avec contrôle par ressource (un expert ne voit que ses dossiers), arrivent en Phase 4.
- **Middleware `active`** : un compte désactivé perd son accès immédiatement, même avec une session ouverte.
- **Garde-fous** : un administrateur ne peut ni désactiver son compte, ni changer son rôle.

## Décisions de sécurité

| Décision | Statut |
|---|---|
| Sanctum en mode SPA (cookies, protection CSRF) | En place |
| Autorisations par Policies, vérifiées dans les Form Requests | En place |
| Validation systématique par Form Requests | En place |
| Rate limiting (connexion : 5/min par email + IP ; API : 120/min) | En place |
| Réponse de connexion identique quelle que soit la cause de l'échec | En place |
| Politique de mot de passe (12 caractères, casse, chiffres, fuites en production) | En place |
| Journal d'audit des opérations sensibles, sans secret | En place |
| Assignation de masse maîtrisée (`$fillable` sans rôle, statut ni validation) | En place |
| Erreurs sans détail interne (santé de l'API : `ok` / `error` uniquement) | En place |
| MySQL et Redis non accessibles depuis le réseau (liés à `127.0.0.1`) | En place |
| Tests isolés sur une base dédiée, avec garde-fou au démarrage | En place |
| Contrôle d'accès par dossier (un expert ne voit que ses missions) | Prévu (Phase 4) |
| Documents stockés hors du répertoire public, téléchargement authentifié | Prévu (Phase 5) |
| Validation du type, de la taille et du contenu des fichiers | Prévu (Phase 5) |

## Tests

PHPUnit sur MySQL, dans une base dédiée `sinistrack_test`. `phpunit.xml` impose l'environnement de test, et `tests/TestCase.php` vérifie à la création de l'application que Laravel utilise bien l'environnement `testing` et une base se terminant par `_test`. Dans le cas contraire, les tests sont refusés avant toute migration. Cette protection existe parce que les variables d'environnement du conteneur de développement prennent sinon le pas sur celles de PHPUnit et feraient exécuter `migrate:fresh` sur la base de développement.

Les tests simulent une requête issue de la SPA (en-tête `Referer`) pour que Sanctum démarre la session, et la protection CSRF est désactivée automatiquement par Laravel en environnement de test.

## Environnements

- **Développement** : `docker compose up -d --build`, volumes montés, Vite avec rechargement à chaud.
- **Production** (prévu en Phase 8) : Dockerfiles dédiés, build React servi par Nginx, MySQL et Redis non exposés, cookies de session `Secure`.
