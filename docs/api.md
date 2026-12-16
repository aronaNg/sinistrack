# API REST

Préfixe : `/api/v1`. Format : JSON. Authentification : Laravel Sanctum en mode SPA (cookie de session et protection CSRF).

Base locale : `http://localhost:8080/api/v1`

## Conventions

- Toujours envoyer `Accept: application/json`.
- Les réponses d'objets sont enveloppées dans `data`. Les listes ajoutent `links` et `meta` (pagination).
- Les erreurs sont toujours en JSON, sans détail interne.
- Les listes acceptent `per_page` (1 à 100, 15 par défaut) et `page`, et les colonnes de tri sont limitées à une liste blanche : un tri sur une autre colonne renvoie `422`.

| Code | Signification |
|---|---|
| 200 / 201 / 204 | Succès (204 : pas de contenu) |
| 400 | Requête ne provenant pas de l'application web (connexion) |
| 401 | Non authentifié, session expirée ou compte désactivé |
| 403 | Authentifié mais rôle insuffisant |
| 404 | Ressource introuvable |
| 409 | Conflit métier (ex. suppression d'un client rattaché à des sinistres) |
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

Erreur de conflit (`409`) :

```json
{ "message": "Ce client a des sinistres : il ne peut pas être supprimé." }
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
- Les requêtes `POST`, `PUT`, `PATCH` et `DELETE` doivent envoyer le jeton CSRF dans l'en-tête `X-XSRF-TOKEN` (Axios le fait automatiquement avec `withCredentials`).
- La session expire après 2 heures d'inactivité par défaut (`SESSION_LIFETIME`).
- Une session est invalidée si le mot de passe de l'utilisateur change (middleware `AuthenticateSession` de Sanctum).
- Les jetons personnels Sanctum sont réservés à de futures intégrations externes.

## Limitation de débit

| Portée | Limite |
|---|---|
| `POST /auth/login` | 5 requêtes par minute par couple email + IP, et 20 par minute par IP |
| `POST /auth/forgot-password` et `POST /auth/reset-password` | 3 requêtes par minute par couple email + IP, et 20 par minute par IP (compteur partagé entre les deux endpoints) |
| Reste de l'API | 120 requêtes par minute par utilisateur (ou par IP si non connecté) |

## Droits par rôle

| Ressource | Administrateur | Gestionnaire | Superviseur | Expert |
|---|---|---|---|---|
| Utilisateurs | tout | non | non | non |
| Clients et véhicules : consulter | oui | oui | oui | non |
| Clients et véhicules : créer, modifier | oui | oui | non | non |
| Clients et véhicules : supprimer | oui | non | non | non |

Un rôle insuffisant donne `403`. Les droits sur les sinistres, les expertises et les documents seront ajoutés avec leurs phases.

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
| GET | `/clients` | Liste paginée et recherche des clients | Administrateur, gestionnaire, superviseur |
| POST | `/clients` | Création d'un client | Administrateur, gestionnaire |
| GET | `/clients/{id}` | Détail d'un client et de ses véhicules | Administrateur, gestionnaire, superviseur |
| PUT | `/clients/{id}` | Modification d'un client | Administrateur, gestionnaire |
| DELETE | `/clients/{id}` | Suppression logique d'un client | Administrateur |
| GET | `/vehicles` | Liste paginée et recherche des véhicules | Administrateur, gestionnaire, superviseur |
| POST | `/vehicles` | Création d'un véhicule | Administrateur, gestionnaire |
| GET | `/vehicles/{id}` | Détail d'un véhicule | Administrateur, gestionnaire, superviseur |
| PUT | `/vehicles/{id}` | Modification ou transfert d'un véhicule | Administrateur, gestionnaire |
| DELETE | `/vehicles/{id}` | Suppression logique d'un véhicule | Administrateur |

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

### Objet client

```json
{
  "id": 12,
  "client_number": "CLI-000012",
  "first_name": "Camille",
  "last_name": "Durand",
  "full_name": "Camille Durand",
  "email": "camille.durand@example.test",
  "phone": "06 12 34 56 78",
  "address": "12 rue des Lilas",
  "postal_code": "25200",
  "city": "Montbéliard",
  "vehicles_count": 2,
  "vehicles": [ { "...": "objets véhicule, uniquement sur GET /clients/{id}" } ],
  "created_at": "2026-12-04T09:30:00+00:00"
}
```

### Objet véhicule

```json
{
  "id": 8,
  "client_id": 12,
  "registration_number": "AB-123-CD",
  "brand": "Renault",
  "model": "Clio",
  "year": 2019,
  "vin": "VF1RJA00123456789",
  "mileage": 84500,
  "client": { "id": 12, "client_number": "CLI-000012", "full_name": "Camille Durand" },
  "created_at": "2026-12-04T09:30:00+00:00"
}
```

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

### GET `/clients`

| Paramètre | Valeurs |
|---|---|
| `search` | Plusieurs mots possibles : **chacun** doit correspondre au nom, prénom, email, téléphone, numéro client, ville, code postal ou à l'immatriculation d'un de ses véhicules (avec ou sans tirets). Les caractères `%` et `_` sont traités littéralement. 100 caractères max |
| `city` | Ville exacte |
| `sort` | `last_name` (défaut), `client_number`, `city`, `created_at` |
| `direction` | `asc` (défaut), `desc` |
| `per_page` | 1 à 100 (défaut : 15) |
| `page` | Numéro de page |

Chaque client de la liste porte `vehicles_count`. Exemples : `/clients?search=jean dupont`, `/clients?search=ab123cd`.

### POST `/clients`

```json
{
  "first_name": "Camille",
  "last_name": "Durand",
  "email": "Camille.Durand@Example.test",
  "phone": "06 12 34 56 78",
  "address": "12 rue des Lilas",
  "postal_code": "25200",
  "city": "Montbéliard"
}
```

- `first_name` et `last_name` sont obligatoires ; les autres champs sont facultatifs.
- L'email est converti en minuscules et le code postal en majuscules.
- Téléphone : 6 à 30 caractères parmi chiffres, `+`, `(`, `)`, `.`, espaces et tirets.
- `client_number` (`CLI-000001`, `CLI-000002`…) est généré par le serveur : une valeur fournie par l'appelant est ignorée.
- Réponse `201` avec le client créé.

### GET `/clients/{id}`

Renvoie le client avec la liste complète de ses `vehicles` et `vehicles_count`.

### PUT `/clients/{id}`

Mêmes règles que la création. Les champs facultatifs absents de la requête restent inchangés ; envoyer `null` les efface. Réponse `200` avec le client modifié.

### DELETE `/clients/{id}`

- `204` : suppression **logique** du client, et de ses véhicules dans la même transaction.
- `409` si le client a au moins un sinistre.
- La suppression logique n'est pas un effacement au sens du RGPD (voir `docs/specifications.md`).

### GET `/vehicles`

| Paramètre | Valeurs |
|---|---|
| `search` | Plusieurs mots possibles : **chacun** doit correspondre à l'immatriculation (avec ou sans tirets), au VIN, à la marque, au modèle ou au nom du propriétaire |
| `client_id` | Véhicules d'un client |
| `brand` | Marque exacte |
| `sort` | `registration_number` (défaut), `brand`, `model`, `year`, `mileage`, `created_at` |
| `direction` | `asc` (défaut), `desc` |
| `per_page` | 1 à 100 (défaut : 15) |
| `page` | Numéro de page |

### POST `/vehicles`

```json
{
  "client_id": 12,
  "registration_number": "ab 123 cd",
  "brand": "Renault",
  "model": "Clio",
  "year": 2019,
  "vin": "VF1RJA00123456789",
  "mileage": 84500
}
```

- `client_id` doit désigner un client existant et non supprimé.
- **Immatriculation** : normalisée avant validation. `ab 123 cd`, `AB123CD` et `AB-123-CD` donnent tous `AB-123-CD` ; les autres formats sont conservés en majuscules, sans espaces ni tirets. Elle doit contenir de 4 à 20 caractères et être unique sur la plateforme, y compris parmi les véhicules supprimés.
- **VIN** (facultatif) : 17 caractères, sans `I`, `O` ni `Q`, converti en majuscules, unique.
- `year` : de 1950 à l'année prochaine. `mileage` : de 0 à 2 000 000.
- Réponse `201` avec le véhicule créé et son client.

### PUT `/vehicles/{id}`

Mêmes règles que la création. Un véhicule garde sa propre immatriculation et son propre VIN sans erreur d'unicité. Modifier `client_id` **transfère** le véhicule à un autre client, et l'audit conserve l'ancien et le nouveau propriétaire. Réponse `200`.

### DELETE `/vehicles/{id}`

- `204` : suppression logique.
- `409` si le véhicule est rattaché à des sinistres.

## Journal d'audit

Les actions suivantes sont enregistrées dans `audit_logs` avec l'utilisateur, l'adresse IP, et les valeurs avant / après (jamais de mot de passe) :

| Domaine | Actions |
|---|---|
| Authentification | `auth.login`, `auth.logout`, `auth.password_reset` |
| Utilisateurs | `user.created`, `user.updated`, `user.status_changed` |
| Clients | `client.created`, `client.updated`, `client.deleted` |
| Véhicules | `vehicle.created`, `vehicle.updated`, `vehicle.deleted` |

Pour les clients, le journal ne conserve que le numéro client et le nom des champs modifiés, jamais leurs valeurs.

## Endpoints prévus

| Groupe | Phase |
|---|---|
| Sinistres, statuts, historique, notes | 4 |
| Experts, affectations, rapports | 5 |
| Documents | 5 |
| Tableau de bord | 6 |

Toutes les listes supporteront la pagination, le tri et les filtres. Une documentation OpenAPI sera produite en Phase 8.
