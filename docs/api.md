# API REST

Préfixe : `/api/v1`. Format : JSON. Authentification : Laravel Sanctum en mode SPA (cookie de session et protection CSRF).

Base locale : `http://localhost:8080/api/v1`

## Conventions

- Toujours envoyer `Accept: application/json`.
- Les réponses d'objets sont enveloppées dans `data`. Les listes paginées ajoutent `links` et `meta`.
- Les erreurs sont toujours en JSON, sans détail interne.
- Les listes acceptent `per_page` (1 à 100, 15 par défaut) et `page`. Les colonnes de tri sont limitées à une liste blanche : un tri sur une autre colonne renvoie `422`.
- Les montants sont renvoyés sous forme de chaînes (`"2500.50"`) pour ne jamais perdre de précision.
- Les dates sont au format ISO 8601.

| Code | Signification |
|---|---|
| 200 / 201 / 204 | Succès (204 : pas de contenu) |
| 400 | Requête ne provenant pas de l'application web (connexion) |
| 401 | Non authentifié, session expirée ou compte désactivé |
| 403 | Authentifié mais rôle insuffisant, ou dossier hors de la visibilité de l'utilisateur |
| 404 | Ressource introuvable |
| 409 | Conflit métier (ex. modification d'un dossier clôturé, suppression d'un client rattaché à des sinistres) |
| 419 | Jeton CSRF absent ou invalide |
| 422 | Validation échouée, ou transition de statut refusée |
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
{ "message": "Un dossier clôturé ou annulé ne peut plus être modifié." }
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
| Sinistres : lister et consulter | tous | tous | tous | uniquement ses dossiers |
| Sinistres : créer, modifier, changer le statut, archiver | oui | oui | non | non |
| Sinistres : changer le gestionnaire | oui | non | non | non |
| Sinistres : historique des statuts | oui | oui | oui | non |
| Notes : lire les notes internes | oui | oui | oui | non |
| Notes : écrire | oui | oui | non | oui, notes visibles par tous, sur ses dossiers |

Un rôle insuffisant donne `403`. Un expert n'accède à un dossier que s'il y a une affectation non annulée : deviner l'identifiant d'un autre dossier donne `403`. Les droits sur les expertises et les documents seront ajoutés en Phase 5.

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
| GET | `/claims` | Liste paginée, recherche et filtres des sinistres | Tous les rôles (l'expert ne voit que ses dossiers) |
| POST | `/claims` | Déclaration d'un sinistre | Administrateur, gestionnaire |
| GET | `/claims/{id}` | Détail d'un sinistre | Administrateur, gestionnaire, superviseur ; expert affecté |
| PUT | `/claims/{id}` | Modification d'un sinistre non final | Administrateur, gestionnaire |
| PATCH | `/claims/{id}/status` | Changement de statut | Administrateur, gestionnaire |
| PATCH | `/claims/{id}/manager` | Changement de gestionnaire | Administrateur |
| POST | `/claims/{id}/archive` | Archivage d'un sinistre final | Administrateur, gestionnaire |
| DELETE | `/claims/{id}/archive` | Restauration d'un sinistre archivé | Administrateur, gestionnaire |
| GET | `/claims/{id}/history` | Historique des statuts | Administrateur, gestionnaire, superviseur |
| GET | `/claims/{id}/notes` | Notes d'un sinistre | Staff, ou expert affecté (notes non internes) |
| POST | `/claims/{id}/notes` | Ajout d'une note | Administrateur, gestionnaire, expert affecté |

## Objets

### Utilisateur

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

### Client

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

### Véhicule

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

### Sinistre

```json
{
  "id": 31,
  "claim_number": "CLM-2026-000031",
  "status": "under_analysis",
  "status_label": "En cours d'analyse",
  "available_transitions": [
    { "status": "awaiting_expertise", "label": "En attente d'expertise" },
    { "status": "cancelled", "label": "Annulé" }
  ],
  "insurer": { "id": 2, "name": "Mutuelle des Alpes", "code": "ALPES" },
  "client": { "id": 12, "client_number": "CLI-000012", "full_name": "Camille Durand", "phone": "06 12 34 56 78" },
  "vehicle": { "id": 8, "registration_number": "AB-123-CD", "brand": "Renault", "model": "Clio", "year": 2019 },
  "manager": { "id": 3, "full_name": "Marie Lefèvre" },
  "policy_number": "POL-2026-77",
  "incident_date": "2026-12-01T14:30:00+00:00",
  "declaration_date": "2026-12-02T09:15:00+00:00",
  "incident_location": "Besançon",
  "incident_type": "collision",
  "severity": "medium",
  "description": "Collision entre deux véhicules.",
  "estimated_amount": "2500.50",
  "due_at": "2026-12-20T18:00:00+00:00",
  "is_overdue": false,
  "closed_at": null,
  "archived_at": null,
  "created_at": "2026-12-02T09:15:00+00:00"
}
```

- `available_transitions` liste les statuts que l'utilisateur connecté peut demander directement. Elle est vide pour les rôles sans droit de modification et pour les dossiers finaux. Elle sert à l'interface ; le contrôle réel reste fait par le backend.
- `is_overdue` vaut `true` lorsque `due_at` est dépassée et que le dossier n'est ni clôturé ni annulé.

### Entrée d'historique

```json
{
  "id": 77,
  "previous_status": { "value": "declared", "label": "Déclaré" },
  "new_status": { "value": "under_analysis", "label": "En cours d'analyse" },
  "reason": null,
  "author": { "id": 3, "full_name": "Marie Lefèvre" },
  "created_at": "2026-12-02T10:00:00+00:00"
}
```

`previous_status` vaut `null` pour la première entrée (déclaration du dossier).

### Note

```json
{
  "id": 15,
  "content": "Pièces justificatives manquantes.",
  "is_internal": true,
  "author": { "id": 3, "full_name": "Marie Lefèvre", "role": "manager" },
  "created_at": "2026-12-02T10:05:00+00:00"
}
```

## Authentification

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

## Utilisateurs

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

## Clients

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

## Véhicules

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

## Sinistres

### GET `/claims`

| Paramètre | Valeurs |
|---|---|
| `search` | Plusieurs mots possibles : **chacun** doit correspondre au numéro de dossier, au lieu du sinistre, au numéro de police, au client (nom, prénom, numéro client) ou à l'immatriculation du véhicule (avec ou sans tirets). 100 caractères max |
| `status[]` | Un ou plusieurs statuts : `status[]=declared&status[]=under_analysis` |
| `insurer_id`, `manager_id`, `expert_id` | Assureur, gestionnaire, expert affecté |
| `incident_type` | `collision`, `theft`, `vandalism`, `fire`, `natural_disaster`, `glass_breakage`, `other` |
| `severity` | `low`, `medium`, `high`, `critical` |
| `incident_from`, `incident_to` | Période du sinistre, bornes incluses (dates) |
| `overdue` | `1` : uniquement les dossiers en retard |
| `archived` | `1` : uniquement les dossiers archivés (masqués par défaut) |
| `sort` | `declaration_date` (défaut, décroissant), `claim_number`, `incident_date`, `status`, `estimated_amount`, `due_at`, `created_at` |
| `direction` | `asc` (défaut quand `sort` est fourni), `desc` |
| `per_page`, `page` | Comme les autres listes |

Un expert ne reçoit que les dossiers où il a une affectation non annulée. Exemple : `/claims?status[]=declared&overdue=1&sort=due_at`.

### POST `/claims`

```json
{
  "client_id": 12,
  "vehicle_id": 8,
  "insurer_id": 2,
  "policy_number": "POL-2026-77",
  "incident_date": "2026-12-01 14:30:00",
  "incident_location": "Besançon",
  "incident_type": "collision",
  "severity": "medium",
  "description": "Collision entre deux véhicules.",
  "estimated_amount": "2500.50",
  "due_at": "2026-12-20 18:00:00"
}
```

- Obligatoires : `client_id`, `vehicle_id`, `insurer_id`, `incident_date`, `incident_location`, `incident_type`, `severity`, `description`.
- Le client doit exister et ne pas être supprimé. Le véhicule doit appartenir à ce client.
- `incident_date` ne peut pas être dans le futur. `due_at` (facultatif) ne peut pas précéder le sinistre.
- `estimated_amount` : de 0 à 9 999 999 999,99, avec deux décimales au plus. `description` : 5000 caractères au plus.
- Le serveur fixe le numéro (`CLM-2026-000001`, qui repart de 1 chaque année), le statut `declared`, la date de déclaration et le gestionnaire (l'utilisateur connecté). Toute valeur fournie pour ces champs, ainsi que pour `closed_at`, est ignorée.
- Une première entrée d'historique est créée (statut précédent `null`).
- Réponse `201` avec le sinistre créé.

### GET `/claims/{id}`

Renvoie le sinistre avec son assureur, son client, son véhicule et son gestionnaire. `403` si l'utilisateur n'a pas le droit de voir ce dossier.

### PUT `/claims/{id}`

Mêmes champs que la création, hors `client_id` et `vehicle_id` : le client et le véhicule sont figés après la création (toute valeur fournie est ignorée). Les champs facultatifs absents restent inchangés.

- `409` si le dossier est clôturé ou annulé.
- Réponse `200`.

### PATCH `/claims/{id}/status`

```json
{ "status": "cancelled", "reason": "Déclaration en double." }
```

- `status` : le statut demandé. `reason` (1000 caractères au plus) est **obligatoire** pour `cancelled`, facultatif sinon, et conservé dans l'historique.
- `422` avec une erreur sur `status` si :
  - la transition n'existe pas dans le workflow : `La transition « Déclaré » vers « Clôturé » n'est pas autorisée.` ;
  - la transition est réservée au processus d'expertise : `La transition vers « Expertise planifiée » est effectuée par le processus d'expertise et ne peut pas être demandée directement.` ;
  - on clôture sans rapport d'expertise validé : `Un dossier ne peut être clôturé qu'avec un rapport d'expertise validé.`
- Réponse `200` avec le sinistre à jour. `closed_at` est renseigné lors d'une clôture.
- La matrice complète des transitions figure dans `docs/specifications.md`.

### PATCH `/claims/{id}/manager`

```json
{ "manager_id": 3 }
```

Administrateur uniquement. Le nouveau gestionnaire doit être un utilisateur **actif** de rôle `manager`. `409` si le dossier est clôturé ou annulé.

### POST `/claims/{id}/archive` et DELETE `/claims/{id}/archive`

Archive ou restaure un dossier. Seul un dossier clôturé ou annulé peut être archivé (`409` sinon). Les dossiers archivés sont masqués par défaut dans `GET /claims` (voir `archived=1`). Réponse `200` avec le sinistre.

### GET `/claims/{id}/history`

Historique des statuts, du plus ancien au plus récent, sans pagination. Réservé à l'administrateur, au gestionnaire et au superviseur (`403` pour un expert).

### GET `/claims/{id}/notes`

Notes du dossier, de la plus ancienne à la plus récente. L'administrateur, le gestionnaire et le superviseur voient toutes les notes ; un expert affecté ne voit que les notes non internes.

### POST `/claims/{id}/notes`

```json
{ "content": "Pièces justificatives manquantes.", "is_internal": true }
```

- `content` obligatoire (5000 caractères au plus). `is_internal` est facultatif et vaut `true` par défaut.
- Un expert affecté ne peut écrire que des notes visibles par tous : `is_internal` est forcé à `false` pour lui.
- Le superviseur ne peut pas écrire. Réponse `201`.

## Journal d'audit

Les actions suivantes sont enregistrées dans `audit_logs` avec l'utilisateur, l'adresse IP, et les valeurs avant / après (jamais de mot de passe) :

| Domaine | Actions |
|---|---|
| Authentification | `auth.login`, `auth.logout`, `auth.password_reset` |
| Utilisateurs | `user.created`, `user.updated`, `user.status_changed` |
| Clients | `client.created`, `client.updated`, `client.deleted` |
| Véhicules | `vehicle.created`, `vehicle.updated`, `vehicle.deleted` |
| Sinistres | `claim.created`, `claim.updated`, `claim.status_changed`, `claim.manager_changed`, `claim.archived`, `claim.unarchived` |

Pour les clients et les sinistres, le journal ne conserve que les identifiants (numéro client ou numéro de dossier), le nom des champs modifiés, les statuts ou les identifiants de gestionnaire, jamais le contenu des champs : une description de sinistre peut contenir des données personnelles. Le motif d'une annulation est conservé dans l'historique du dossier, pas dans l'audit. Les notes ne sont pas auditées : elles constituent déjà un enregistrement daté et signé.

## Endpoints prévus

| Groupe | Phase |
|---|---|
| Experts, affectations, rapports (soumission, validation, rejet) | 5 |
| Documents (dépôt, téléchargement sécurisé) | 5 |
| Notifications | 5 |
| Tableau de bord | 6 |

Une documentation OpenAPI sera produite en Phase 8.
