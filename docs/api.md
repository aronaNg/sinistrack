# API REST

Préfixe : `/api/v1`. Format : JSON (sauf le dépôt de fichier, en `multipart/form-data`, et le téléchargement). Authentification : Laravel Sanctum en mode SPA (cookie de session et protection CSRF).

Base locale : `http://localhost:8080/api/v1`

## Conventions

- Envoyer `Accept: application/json`. L'API répond toujours en JSON sous `/api/v1`, même sans cet en-tête : un utilisateur non authentifié reçoit `401`, jamais une redirection.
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
| 403 | Authentifié mais rôle insuffisant, ou ressource hors de la visibilité de l'utilisateur |
| 404 | Ressource introuvable |
| 409 | Conflit avec l'état de la ressource (dossier final, rapport déjà soumis, affectation déjà démarrée, suppression d'un client rattaché à des sinistres…) |
| 419 | Jeton CSRF absent ou invalide |
| 422 | Données invalides ou incomplètes, ou transition de statut refusée |
| 429 | Trop de requêtes (en-tête `Retry-After`) |
| 503 | Un service est indisponible (`/health`) |

Règle générale : un **état incompatible** donne `409`, une **donnée invalide ou incomplète** donne `422`.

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
| Notes : écrire | oui | oui | non | oui (visibles par tous), dossiers affectés |
| Experts : liste | oui | oui | oui | non |
| Affectations : consulter | toutes | toutes | toutes | les siennes |
| Affectations : affecter, annuler | oui | oui | non | non |
| Affectations : démarrer l'expertise | oui | oui | non | la sienne |
| Rapports : consulter | tous | tous | tous | les siens |
| Rapports : créer, modifier, soumettre | non | non | non | le sien (expertise démarrée) |
| Rapports : valider, rejeter | oui | oui | non | non |
| Documents : consulter, télécharger | oui | oui | oui | dossiers affectés |
| Documents : déposer | toutes catégories | toutes catégories | non | photos, rapports, autres (dossiers affectés) |
| Documents : supprimer | oui | oui | non | ses propres dépôts |
| Notifications | les siennes | les siennes | les siennes | les siennes |

Un rôle insuffisant donne `403`. Un expert n'accède à un dossier que s'il y a une affectation non annulée : deviner l'identifiant d'un autre dossier, d'un rapport ou d'un document donne `403`.

## Endpoints disponibles

| Méthode | Endpoint | Description |
|---|---|---|
| GET | `/sanctum/csrf-cookie` | Initialise le cookie CSRF (hors préfixe `/api/v1`) |
| GET | `/health` | État de l'API, de MySQL et de Redis |
| POST | `/auth/login` | Connexion |
| POST | `/auth/forgot-password` | Demande de réinitialisation du mot de passe |
| POST | `/auth/reset-password` | Réinitialisation du mot de passe avec un jeton |
| POST | `/auth/logout` | Déconnexion |
| GET | `/auth/me` | Utilisateur connecté |
| GET | `/users` | Liste paginée des utilisateurs |
| POST | `/users` | Création d'un utilisateur |
| PUT | `/users/{id}` | Modification d'un utilisateur |
| PATCH | `/users/{id}/status` | Activation / désactivation |
| GET | `/clients` | Liste paginée et recherche des clients |
| POST | `/clients` | Création d'un client |
| GET | `/clients/{id}` | Détail d'un client et de ses véhicules |
| PUT | `/clients/{id}` | Modification d'un client |
| DELETE | `/clients/{id}` | Suppression logique d'un client |
| GET | `/vehicles` | Liste paginée et recherche des véhicules |
| POST | `/vehicles` | Création d'un véhicule |
| GET | `/vehicles/{id}` | Détail d'un véhicule |
| PUT | `/vehicles/{id}` | Modification ou transfert d'un véhicule |
| DELETE | `/vehicles/{id}` | Suppression logique d'un véhicule |
| GET | `/claims` | Liste paginée, recherche et filtres des sinistres |
| POST | `/claims` | Déclaration d'un sinistre |
| GET | `/claims/{id}` | Détail d'un sinistre |
| PUT | `/claims/{id}` | Modification d'un sinistre non final |
| PATCH | `/claims/{id}/status` | Changement de statut |
| PATCH | `/claims/{id}/manager` | Changement de gestionnaire |
| POST | `/claims/{id}/archive` | Archivage d'un sinistre final |
| DELETE | `/claims/{id}/archive` | Restauration d'un sinistre archivé |
| GET | `/claims/{id}/history` | Historique des statuts |
| GET | `/claims/{id}/notes` | Notes d'un sinistre |
| POST | `/claims/{id}/notes` | Ajout d'une note |
| GET | `/experts` | Liste paginée des experts |
| GET | `/claims/{id}/assignments` | Affectations d'un sinistre |
| POST | `/claims/{id}/assignments` | Affectation d'un expert |
| POST | `/assignments/{id}/cancel` | Annulation d'une affectation planifiée |
| POST | `/assignments/{id}/start` | Démarrage de l'expertise |
| GET | `/claims/{id}/reports` | Rapports d'un sinistre |
| POST | `/claims/{id}/reports` | Création d'un rapport (brouillon) |
| GET | `/reports/{id}` | Détail d'un rapport |
| PUT | `/reports/{id}` | Modification d'un rapport |
| POST | `/reports/{id}/submit` | Soumission d'un rapport |
| POST | `/reports/{id}/validate` | Validation d'un rapport |
| POST | `/reports/{id}/reject` | Rejet d'un rapport avec motif |
| GET | `/claims/{id}/documents` | Documents d'un sinistre |
| POST | `/claims/{id}/documents` | Dépôt d'un document |
| GET | `/documents/{id}/download` | Téléchargement d'un document |
| DELETE | `/documents/{id}` | Suppression logique d'un document |
| GET | `/notifications` | Notifications de l'utilisateur connecté |
| POST | `/notifications/{id}/read` | Marquer une notification comme lue |
| POST | `/notifications/read-all` | Marquer toutes les notifications comme lues |

Les accès sont détaillés dans le tableau « Droits par rôle ». `/health`, `/auth/login`, `/auth/forgot-password`, `/auth/reset-password` et `/sanctum/csrf-cookie` sont publics.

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

### Expert

```json
{
  "id": 2,
  "registration_number": "EXP-123456",
  "specialization": "Carrosserie",
  "phone": "0600000000",
  "is_available": true,
  "user": { "id": 4, "full_name": "Camille Durand", "email": "camille.durand@example.test", "is_active": true },
  "active_assignments_count": 1
}
```

`active_assignments_count` compte les affectations planifiées ou en cours.

### Affectation

```json
{
  "id": 9,
  "claim_id": 31,
  "status": "planned",
  "assigned_at": "2026-12-03T08:00:00+00:00",
  "scheduled_at": "2026-12-05T14:00:00+00:00",
  "notes": "Véhicule au garage de Belfort.",
  "expert": { "id": 2, "registration_number": "EXP-123456", "specialization": "Carrosserie", "full_name": "Camille Durand" },
  "assigned_by": { "id": 3, "full_name": "Marie Lefèvre" }
}
```

Statuts : `planned`, `in_progress`, `completed`, `cancelled`.

### Rapport d'expertise

```json
{
  "id": 5,
  "claim_id": 31,
  "assignment_id": 9,
  "status": "submitted",
  "findings": "Choc avant gauche, longeron déformé.",
  "damage_description": "Aile, pare-chocs et phare à remplacer.",
  "repair_estimate": "3200.50",
  "repair_duration_days": 6,
  "recommendations": "Réparation économiquement viable.",
  "rejection_reason": null,
  "submitted_at": "2026-12-06T16:20:00+00:00",
  "validated_at": null,
  "expert": { "id": 2, "full_name": "Camille Durand" },
  "validated_by": null,
  "created_at": "2026-12-06T15:00:00+00:00",
  "updated_at": "2026-12-06T16:20:00+00:00"
}
```

Statuts : `draft`, `submitted`, `validated`, `rejected`. `rejection_reason` conserve le dernier motif de rejet.

### Document

```json
{
  "id": 14,
  "claim_id": 31,
  "category": "photo",
  "original_name": "avant-gauche.jpg",
  "mime_type": "image/jpeg",
  "file_size": 245760,
  "uploaded_by": { "id": 4, "full_name": "Camille Durand", "role": "expert" },
  "created_at": "2026-12-06T15:10:00+00:00"
}
```

Le chemin de stockage interne n'est jamais exposé.

### Notification

```json
{
  "id": "6f1c1b7e-2f4e-4c63-9a54-8f0b7f6d9a11",
  "type": "report_submitted",
  "claim_id": 31,
  "claim_number": "CLM-2026-000031",
  "message": "Un rapport d'expertise a été soumis pour le dossier CLM-2026-000031.",
  "read_at": null,
  "created_at": "2026-12-06T16:20:00+00:00"
}
```

Une notification ne contient que le numéro de dossier et un message, jamais de donnée personnelle.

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

- `422` aussi si le mot de passe est trop faible ou si la confirmation ne correspond pas.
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
| `per_page`, `page` | Pagination |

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
- L'email doit être unique. Réponse `201`, compte actif.

### PUT `/users/{id}`

Remplacement complet de `first_name`, `last_name`, `email` et `role` (tous obligatoires). Un administrateur ne peut pas modifier son propre rôle. Le rôle `expert` ne peut être ni attribué ni retiré après la création. Réponse `200`.

### PATCH `/users/{id}/status`

```json
{ "is_active": false }
```

Réponse `200`. Un administrateur ne peut pas désactiver son propre compte (`403`). La désactivation révoque les jetons d'API de l'utilisateur et lui retire immédiatement l'accès, même avec une session ouverte.

## Clients

### GET `/clients`

| Paramètre | Valeurs |
|---|---|
| `search` | Plusieurs mots possibles : **chacun** doit correspondre au nom, prénom, email, téléphone, numéro client, ville, code postal ou à l'immatriculation d'un de ses véhicules (avec ou sans tirets). Les caractères `%` et `_` sont traités littéralement. 100 caractères max |
| `city` | Ville exacte |
| `sort` | `last_name` (défaut), `client_number`, `city`, `created_at` |
| `direction`, `per_page`, `page` | Comme les autres listes |

Chaque client de la liste porte `vehicles_count`.

### POST `/clients` et PUT `/clients/{id}`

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

- `first_name` et `last_name` sont obligatoires ; les autres champs sont facultatifs. L'email est converti en minuscules et le code postal en majuscules. Téléphone : 6 à 30 caractères parmi chiffres, `+`, `(`, `)`, `.`, espaces et tirets.
- `client_number` (`CLI-000001`…) est généré par le serveur : une valeur fournie est ignorée.
- À la modification, les champs facultatifs absents restent inchangés ; envoyer `null` les efface.
- Réponses : `201` (création), `200` (modification).

### GET `/clients/{id}`

Renvoie le client avec la liste complète de ses `vehicles`.

### DELETE `/clients/{id}`

`204` : suppression **logique** du client et de ses véhicules, dans la même transaction. `409` si le client a au moins un sinistre. La suppression logique n'est pas un effacement au sens du RGPD.

## Véhicules

### GET `/vehicles`

| Paramètre | Valeurs |
|---|---|
| `search` | Plusieurs mots possibles : **chacun** doit correspondre à l'immatriculation (avec ou sans tirets), au VIN, à la marque, au modèle ou au nom du propriétaire |
| `client_id`, `brand` | Véhicules d'un client, marque exacte |
| `sort` | `registration_number` (défaut), `brand`, `model`, `year`, `mileage`, `created_at` |
| `direction`, `per_page`, `page` | Comme les autres listes |

### POST `/vehicles` et PUT `/vehicles/{id}`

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

- `client_id` doit désigner un client existant et non supprimé. Modifier `client_id` **transfère** le véhicule à un autre client ; l'audit conserve l'ancien et le nouveau propriétaire.
- **Immatriculation** : normalisée avant validation. `ab 123 cd`, `AB123CD` et `AB-123-CD` donnent tous `AB-123-CD` ; les autres formats sont conservés en majuscules, sans espaces ni tirets. 4 à 20 caractères, unique sur la plateforme, y compris parmi les véhicules supprimés.
- **VIN** (facultatif) : 17 caractères, sans `I`, `O` ni `Q`, converti en majuscules, unique.
- `year` : de 1950 à l'année prochaine. `mileage` : de 0 à 2 000 000.
- Réponses : `201` (création), `200` (modification).

### DELETE `/vehicles/{id}`

`204` : suppression logique. `409` si le véhicule est rattaché à des sinistres.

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
| `direction`, `per_page`, `page` | `direction` vaut `asc` quand `sort` est fourni |

Un expert ne reçoit que les dossiers où il a une affectation non annulée.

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
- Le client doit exister et ne pas être supprimé ; le véhicule doit lui appartenir. `incident_date` ne peut pas être future ; `due_at` ne peut pas la précéder. `estimated_amount` : 0 à 9 999 999 999,99, deux décimales au plus.
- Le serveur fixe le numéro (`CLM-2026-000001`, qui repart de 1 chaque année), le statut `declared`, la date de déclaration et le gestionnaire (l'utilisateur connecté). Toute valeur fournie pour ces champs, ainsi que pour `closed_at`, est ignorée. Une première entrée d'historique est créée.
- Réponse `201`.

### GET `/claims/{id}`

Renvoie le sinistre avec son assureur, son client, son véhicule et son gestionnaire. `403` si le dossier est hors de la visibilité de l'utilisateur.

### PUT `/claims/{id}`

Mêmes champs que la création, hors `client_id` et `vehicle_id` (figés : toute valeur fournie est ignorée). `409` si le dossier est clôturé ou annulé. Réponse `200`.

### PATCH `/claims/{id}/status`

```json
{ "status": "cancelled", "reason": "Déclaration en double." }
```

- `reason` (1000 caractères au plus) est **obligatoire** pour `cancelled`, facultatif sinon, et conservé dans l'historique.
- `422` avec une erreur sur `status` si la transition n'existe pas (`La transition « Déclaré » vers « Clôturé » n'est pas autorisée.`), si elle est réservée au processus d'expertise (`La transition vers « Expertise planifiée » est effectuée par le processus d'expertise et ne peut pas être demandée directement.`), ou si l'on clôture sans rapport validé (`Un dossier ne peut être clôturé qu'avec un rapport d'expertise validé.`).
- Réponse `200` avec le sinistre à jour. La matrice complète figure dans `docs/specifications.md`.

### PATCH `/claims/{id}/manager`

`{ "manager_id": 3 }` (administrateur). Le nouveau gestionnaire doit être un utilisateur actif de rôle `manager`. `409` si le dossier est final.

### POST / DELETE `/claims/{id}/archive`

Archive ou restaure un dossier. Seul un dossier clôturé ou annulé peut être archivé (`409` sinon). Les dossiers archivés sont masqués par défaut dans `GET /claims`.

### GET `/claims/{id}/history`

Historique des statuts, du plus ancien au plus récent, sans pagination. Administrateur, gestionnaire et superviseur uniquement.

### GET et POST `/claims/{id}/notes`

`POST` : `{ "content": "…", "is_internal": true }` (`content` : 5000 caractères au plus, `is_internal` vaut `true` par défaut). Un expert affecté ne peut écrire que des notes visibles par tous (`is_internal` forcé à `false`) et ne lit que les notes non internes. Le superviseur lit mais n'écrit pas. Réponse `201`.

## Experts et affectations

### GET `/experts`

| Paramètre | Valeurs |
|---|---|
| `search` | Plusieurs mots : nom, prénom, email, numéro d'inscription, spécialité |
| `is_available` | `1` ou `0` |
| `specialization` | Spécialité exacte |
| `sort` | `last_name` (défaut), `registration_number`, `specialization` |
| `direction`, `per_page`, `page` | Comme les autres listes |

### POST `/claims/{id}/assignments`

```json
{ "expert_id": 2, "scheduled_at": "2026-12-05 14:00:00", "notes": "Véhicule au garage de Belfort." }
```

- `scheduled_at` est obligatoire et doit être dans le futur.
- `409` si le dossier n'est pas « En attente d'expertise ».
- `422` sur `expert_id` si l'expert n'est pas disponible ou si son compte est désactivé.
- Effet : l'affectation est créée au statut `planned`, le dossier passe en « Expertise planifiée », l'expert est notifié. Réponse `201`.

### GET `/claims/{id}/assignments`

Historique des affectations, de la plus ancienne à la plus récente. Un expert ne voit que les siennes.

### POST `/assignments/{id}/cancel`

`{ "reason": "Expert indisponible." }` (facultatif). Seule une affectation `planned` peut être annulée (`409` sinon). Le dossier repasse en « En attente d'expertise » (le motif est conservé dans l'historique) et l'expert est notifié.

### POST `/assignments/{id}/start`

Sans corps. L'expert concerné (ou l'équipe de gestion) démarre l'expertise : l'affectation passe `in_progress` et le dossier en « Expertise en cours ». `409` si l'affectation n'est pas `planned`.

## Rapports d'expertise

### POST `/claims/{id}/reports`

```json
{
  "findings": "Choc avant gauche, longeron déformé.",
  "damage_description": "Aile, pare-chocs et phare à remplacer.",
  "repair_estimate": "3200.50",
  "repair_duration_days": 6,
  "recommendations": "Réparation économiquement viable."
}
```

- Tous les champs sont facultatifs : un brouillon peut être incomplet. `repair_estimate` : 0 à 9 999 999 999,99, deux décimales au plus ; `repair_duration_days` : 1 à 1000.
- Réservé à l'expert dont l'affectation est démarrée (`403` sinon). `409` si le dossier n'est pas « Expertise en cours », ou si un rapport est déjà ouvert (brouillon, soumis ou rejeté).
- Réponse `201`, statut `draft`.

### GET `/claims/{id}/reports` et GET `/reports/{id}`

Staff : tous les rapports. Expert : les siens uniquement (`403` sinon).

### PUT `/reports/{id}`

Mêmes champs, expert propriétaire uniquement. Un rapport `draft` ou `rejected` est modifiable ; `409` s'il est soumis ou validé. Modifier un rapport **rejeté** le repasse en `draft` et remet le dossier en « Expertise en cours ».

### POST `/reports/{id}/submit`

Expert propriétaire. À la soumission, `findings`, `damage_description`, `repair_estimate` et `repair_duration_days` deviennent obligatoires (`422` par champ). Le rapport passe `submitted`, le dossier « Rapport soumis », et le gestionnaire est notifié. `409` si le rapport n'est pas en brouillon.

### POST `/reports/{id}/validate`

Administrateur ou gestionnaire (un expert ne valide jamais, y compris son propre rapport). Le rapport doit être `submitted` et le dossier « En attente de validation » (`409` sinon) : le gestionnaire passe d'abord le dossier de « Rapport soumis » à « En attente de validation » via `PATCH /claims/{id}/status`. Effet : rapport `validated` (`validated_by`, `validated_at`), affectation `completed`, expert notifié. La clôture reste une action distincte du gestionnaire.

### POST `/reports/{id}/reject`

`{ "reason": "Chiffrage incomplet." }` (obligatoire, 1000 caractères au plus). Même préconditions que la validation. Effet : rapport `rejected` avec son motif, dossier « Rejeté » (le motif figure dans l'historique), expert notifié.

## Documents

### POST `/claims/{id}/documents`

Requête `multipart/form-data` avec deux champs :

| Champ | Règle |
|---|---|
| `file` | Obligatoire. JPEG, PNG, WebP ou PDF, 10 Mo au plus. Le type est vérifié **sur le contenu du fichier**, pas sur son extension ni sur le type annoncé par le navigateur |
| `category` | `photo`, `accident_report`, `invoice`, `quote`, `expert_report`, `other`. Un expert ne peut déposer que `photo`, `expert_report` et `other` |

- Le fichier est stocké sous un nom généré (`claims/{id}/{uuid}.{ext}`) dans un espace privé ; le nom d'origine n'est conservé que pour l'affichage.
- `409` si le dossier est clôturé ou annulé. Réponse `201`.

### GET `/claims/{id}/documents`

Liste (sans pagination), du plus récent au plus ancien. Filtre `category` facultatif. Les documents supprimés n'apparaissent pas.

### GET `/documents/{id}/download`

Renvoie le fichier en pièce jointe (`Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`). Les droits sur le dossier sont vérifiés à chaque appel et le téléchargement est enregistré dans l'audit. `404` si le document est supprimé ou son fichier introuvable.

### DELETE `/documents/{id}`

`204` : suppression **logique** (le fichier est conservé sur le disque). `409` si le dossier est final. Un expert ne supprime que ses propres dépôts.

## Notifications

### GET `/notifications`

Notifications de l'utilisateur connecté, les plus récentes d'abord. Paramètres : `unread=1`, `per_page`, `page`. La réponse contient aussi `unread_count` au niveau supérieur.

| Type | Destinataire | Déclencheur |
|---|---|---|
| `expert_assigned` | expert | affectation à un dossier |
| `assignment_cancelled` | expert | annulation de son affectation |
| `report_submitted` | gestionnaire du dossier | soumission d'un rapport |
| `report_validated` | expert | validation de son rapport |
| `report_rejected` | expert | rejet de son rapport |
| `claim_overdue` | gestionnaire du dossier (ou administrateurs si inactif) | échéance dépassée |

### POST `/notifications/{id}/read` et POST `/notifications/read-all`

Marquent une notification, ou toutes, comme lues. La notification d'un autre utilisateur est introuvable (`404`).

Les notifications de retard sont produites chaque jour à 07:00 (heure de Paris) par la commande `claims:notify-overdue`, une seule fois par échéance dépassée.

## Journal d'audit

Les actions suivantes sont enregistrées dans `audit_logs` avec l'utilisateur, l'adresse IP et, selon l'action, les valeurs concernées (jamais de mot de passe) :

| Domaine | Actions |
|---|---|
| Authentification | `auth.login`, `auth.logout`, `auth.password_reset` |
| Utilisateurs | `user.created`, `user.updated`, `user.status_changed` |
| Clients | `client.created`, `client.updated`, `client.deleted` |
| Véhicules | `vehicle.created`, `vehicle.updated`, `vehicle.deleted` |
| Sinistres | `claim.created`, `claim.updated`, `claim.status_changed`, `claim.manager_changed`, `claim.archived`, `claim.unarchived` |
| Affectations | `assignment.created`, `assignment.cancelled`, `assignment.started` |
| Rapports | `report.created`, `report.updated`, `report.submitted`, `report.validated`, `report.rejected` |
| Documents | `document.uploaded`, `document.downloaded`, `document.deleted` |

Pour les clients, les sinistres et les rapports, le journal ne conserve que les identifiants (numéro client ou de dossier), le nom des champs modifiés, les statuts ou les identifiants concernés, jamais le contenu des champs : une description de sinistre ou un constat peut contenir des données personnelles. Le motif d'une annulation ou d'un rejet est conservé dans l'historique du dossier, pas dans l'audit. Les notes ne sont pas auditées : elles constituent déjà un enregistrement daté et signé.

## Endpoints prévus

| Groupe | Phase |
|---|---|
| Tableau de bord (indicateurs, évolution mensuelle, répartition par statut, activité des experts) | 6 |

Une documentation OpenAPI sera produite en Phase 8.
