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
├── Enums/        # Valeurs métier contrôlées                       (en place)
├── Models/       # Modèles Eloquent et relations                   (en place)
├── Http/
│   ├── Controllers/Api/V1/   # Contrôleurs fins                    (prévu)
│   ├── Requests/             # Validation (Form Requests)          (prévu)
│   └── Resources/            # Format des réponses JSON            (prévu)
├── Actions/ et Services/     # Logique métier, transactions        (prévu)
├── Policies/                 # Autorisations par rôle et ressource (prévu)
├── Jobs/ et Notifications/   # Traitements asynchrones             (prévu)

frontend/src/
├── api/ app/ components/ features/ hooks/ layouts/ routes/ utils/   (prévu)
```

Principe : les contrôleurs reçoivent la requête et délèguent ; la logique métier vit dans des Actions et des Services ; les autorisations sont toujours vérifiées côté backend.

## Décisions de sécurité

| Décision | Statut |
|---|---|
| Sanctum en mode SPA (cookies, protection CSRF) ; jetons personnels réservés aux intégrations | Prévu |
| Autorisations par Policies, avec contrôle par ressource (un expert ne voit que ses dossiers) | Prévu |
| Validation systématique par Form Requests | Prévu |
| Documents stockés hors du répertoire public, téléchargés via un endpoint authentifié | Prévu |
| Rate limiting sur les endpoints sensibles | Prévu |
| Erreurs sans détail interne (l'endpoint de santé ne renvoie que `ok` / `error`) | En place |
| MySQL et Redis non accessibles depuis le réseau (liés à `127.0.0.1`) | En place |
| Assignation de masse maîtrisée (`$fillable` sans rôle, statut ni validation) | En place |
| Base de test isolée, forcée dans `phpunit.xml` | En place |

## Environnements

- **Développement** : `docker compose up -d --build`, volumes montés, Vite avec rechargement à chaud.
- **Production** (prévu en Phase 8) : Dockerfiles dédiés, build React servi par Nginx, MySQL et Redis non exposés.
