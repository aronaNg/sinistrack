# API REST

Préfixe : `/api/v1`. Format : JSON. Authentification : Laravel Sanctum en mode SPA (cookie de session et protection CSRF).

Base locale : `http://localhost:8080/api/v1`

## Conventions

- Toujours envoyer `Accept: application/json`.
- Les réponses d'objets sont enveloppées dans `data`. Les listes ajoutent `links` et `meta` (pagination).
- Les erreurs sont toujours en JSON, sans détail interne.

| Code | Signification |
|---|---|
| 200 / 201 / 204 | Succès (204 : pas de contenu) |
| 400 | Requête ne provenant pas de l'application web (connexion) |
| 401 | Non authentifié, session expirée ou compte désactivé |
| 403 | Authentifié mais rôle insuffisant |
| 404 | Ressource introuvable |
| 419 | Jeton CSRF absent ou invalide |
| 422 | Validation échouée |
| 429 | Trop de requêtes (en-tête `Retry-After`) |
| 503 | Un service est indisponible (`/health`) |

Erreur de validation (`422`) :

```json
{
  "message": "Identifiants incorrects.",
  "errors": { "email": ["Identifiants incorrects."] }
}
```

## Authentification (SPA)

Le navigateur utilise un cookie de session `HttpOnly`. Aucun jeton n'est stocké en JavaScript.

```mermaid
sequenceDiagram
    participant S as SPA React
    participant L as Laravel
    S->>L: GET /sanctum/csrf-cookie
    L-->>S: 204 + cookie XSRF-TOKEN
    S->>L: POST /api/v1/auth/login (cookie + en-tête X-XSRF-TOKEN)
    L-->>S: 200 + utilisateur + cookie de session
    S->>L: GET /api/v1/auth/me (cookie de session)
    L-->>S: 200 + utilisateur
    S->>L: POST /api/v1/auth/logout
    L-->>S: 204 (session invalidée)
```

- Chaque requête doit provenir de l'origine de l'application (`http://localhost:8080`) et porter les cookies.
- Les requêtes `POST`, `PUT` et `PATCH` doivent envoyer le jeton CSRF dans l'en-tête `X-XSRF-TOKEN` (Axios le fait automatiquement avec `withCredentials`).
- La session expire après 2 heures d'inactivité par défaut (`SESSION_LIFETIME`).
- Une session est invalidée si le mot de passe de l'utilisateur change (middleware `AuthenticateSession` de Sanctum).
- Les jetons personnels Sanctum sont réservés à de futures intégrations externes.

## Limitation de débit

| Portée | Limite |
|---|---|
| `POST /auth/login` | 5 requêtes par minute par couple email + IP, et 20 par minute par IP |
| `POST /auth/forgot-password` et `POST /auth/reset-password` | 3 requêtes par minute par couple email + IP, et 20 par minute par IP (compteur partagé entre les deux endpoints) |
| Reste de l'API | 120 requêtes par minute par utilisateur (ou par IP si non connecté) |

## Endpoints disponibles

| Méthode | Endpoint | Description | Accès |
|---|---|---|---|
| GET | `/sanctum/csrf-cookie` | Initialise le cookie CSRF (hors préfixe `/api/v1`) | Public |
| GET | `/health` | État de l'API, de MySQL et de Redis | Public |
| POST | `/auth/login` | Connexion | Public |
| POST | `/auth/forgot-password` | Demande de réinitialisation du mot de passe | Public |
| POST | `/auth/reset-password` | Réinitialisation du mot de passe avec un jeton | Public |
| POST | `/auth/logout` | Déconnexion | Connecté |
| GET | `/auth/me` | Utilisateur connecté | Connecté et actif |
| GET | `/users` | Liste paginée des utilisateurs | Administrateur |
| POST | `/users` | Création d'un utilisateur | Administrateur |
| PUT | `/users/{id}` | Modification d'un utilisateur | Administrateur |
| PATCH | `/users/{id}/status` | Activation / désactivation | Administrateur (pas sur son propre compte) |

### Objet utilisateur

```json
{
  "id": 4,
  "first_name": "Camille",
  "last_name": "Durand",
  "full_name": "Camille Durand",
  "email": "camille.durand@example.test",
  "role": "expert",
  "role_label": "Expert automobile",
  "is_active": true,
  "expert": {
    "id": 2,
    "registration_number": "EXP-123456",
    "specialization": "Carrosserie",
    "phone": null,
    "is_available": true
  },
  "created_at": "2026-12-04T09:30:00+00:00"
}
```

`expert` vaut `null` pour les rôles autres qu'expert. Le mot de passe n'est jamais renvoyé.

### GET `/health`

```json
{ "status": "ok", "services": { "mysql": "ok", "redis": "ok" } }
```

Si un service est indisponible, la réponse est `503` avec `"status": "degraded"`. Aucun détail d'erreur n'est exposé.

### POST `/auth/login`

```json
{ "email": "admin@sinistrack.test", "password": "password" }
```

- `200` : `{ "data": { ...utilisateur } }`
- `422` : identifiants incorrects. La réponse est identique pour un mot de passe erroné, un email inconnu et un compte désactivé.
- `429` : trop de tentatives.
- `400` : requête ne provenant pas de l'application web.

### POST `/auth/forgot-password`

```json
{ "email": "manager@sinistrack.test" }
```

- `200` : réponse **identique** que le compte existe ou non, pour ne pas révéler quelles adresses sont enregistrées.

```json
{ "message": "Si un compte actif correspond à cette adresse, un email de réinitialisation vient d'être envoyé." }
```

- Aucun email n'est envoyé si l'adresse est inconnue ou si le compte est désactivé.
- L'email est envoyé par la file d'attente (worker `queue`), et non pendant la requête. En développement, il est consultable dans Mailpit (`http://localhost:8025`).
- Le lien contenu dans l'email a la forme `http://localhost:8080/reset-password?token=…&email=…`. Il est valable 60 minutes et ne peut être utilisé qu'une seule fois. La page React correspondante arrivera en Phase 6.
- Laravel limite aussi la création d'un jeton à un par minute et par utilisateur.
- `422` : adresse email absente ou mal formée. `429` : trop de demandes.

### POST `/auth/reset-password`

```json
{
  "token": "jeton-reçu-par-email",
  "email": "manager@sinistrack.test",
  "password": "N3w-Str0ng-Passw0rd",
  "password_confirmation": "N3w-Str0ng-Passw0rd"
}
```

- `200` en cas de succès :

```json
{ "message": "Votre mot de passe a été réinitialisé. Vous pouvez vous connecter." }
```

- `422` avec le **même message** pour un jeton invalide, un jeton expiré, un jeton déjà utilisé, une adresse inconnue ou un compte désactivé :

```json
{
  "message": "Ce lien de réinitialisation est invalide ou a expiré.",
  "errors": { "email": ["Ce lien de réinitialisation est invalide ou a expiré."] }
}
```

- `422` aussi si le mot de passe est trop faible ou si la confirmation ne correspond pas (même politique que pour la création d'un utilisateur).
- Après une réinitialisation : le jeton est consommé, les jetons d'API de l'utilisateur sont révoqués, ses sessions ouvertes sont invalidées et l'opération est enregistrée dans l'audit.

### POST `/auth/logout`

`204` sans contenu. La session est invalidée et le jeton CSRF régénéré.

### GET `/auth/me`

`200` avec l'utilisateur connecté, `401` sinon.

### GET `/users`

| Paramètre | Valeurs |
|---|---|
| `search` | Texte recherché dans le prénom, le nom et l'email (100 caractères max) |
| `role` | `admin`, `manager`, `expert`, `supervisor` |
| `is_active` | `1` ou `0` |
| `sort` | `last_name` (défaut), `email`, `role`, `created_at` |
| `direction` | `asc` (défaut), `desc` |
| `per_page` | 1 à 100 (défaut : 15) |
| `page` | Numéro de page |

Exemple : `/users?role=expert&is_active=1&sort=last_name&per_page=20`

### POST `/users`

```json
{
  "first_name": "Camille",
  "last_name": "Durand",
  "email": "camille.durand@example.test",
  "password": "Str0ngPassword-2026",
  "role": "expert",
  "expert": {
    "registration_number": "EXP-123456",
    "specialization": "Carrosserie",
    "phone": "0600000000"
  }
}
```

- Mot de passe : 12 caractères minimum, avec majuscules, minuscules et chiffres. Vérification de fuite de données en production.
- `expert` est **obligatoire** pour le rôle `expert` (avec `registration_number` unique) et **interdit** pour les autres rôles.
- L'email doit être unique.
- Réponse `201` avec l'utilisateur créé. Le compte est actif.

### PUT `/users/{id}`

Remplacement complet de `first_name`, `last_name`, `email` et `role` (tous obligatoires).

- Un administrateur ne peut pas modifier son propre rôle.
- Le rôle `expert` ne peut être ni attribué ni retiré après la création (v1). La modification du profil expert arrivera avec la gestion des experts.
- Réponse `200` avec l'utilisateur modifié.

### PATCH `/users/{id}/status`

```json
{ "is_active": false }
```

- Réponse `200` avec l'utilisateur modifié.
- Un administrateur ne peut pas désactiver son propre compte (`403`).
- La désactivation révoque les jetons d'API de l'utilisateur et lui retire immédiatement l'accès, même avec une session ouverte.

## Journal d'audit

Les actions suivantes sont enregistrées dans `audit_logs` avec l'utilisateur, l'adresse IP, et les valeurs avant / après (jamais de mot de passe) : `auth.login`, `auth.logout`, `auth.password_reset`, `user.created`, `user.updated`, `user.status_changed`.

## Endpoints prévus

| Groupe | Phase |
|---|---|
| Clients et véhicules | 3 |
| Sinistres, statuts, historique, notes | 4 |
| Experts, affectations, rapports | 5 |
| Documents | 5 |
| Tableau de bord | 6 |

Toutes les listes supporteront la pagination, le tri et les filtres. Une documentation OpenAPI sera produite en Phase 8.
