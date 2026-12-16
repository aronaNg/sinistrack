# Base de données

MySQL 8.4 (InnoDB, `utf8mb4_unicode_ci`). Le schéma est défini par les migrations de `backend/database/migrations/`. Les statuts et types sont stockés en `VARCHAR` et contraints côté PHP par des enums (`backend/app/Enums/`).

## Modèle conceptuel

```mermaid
erDiagram
    USERS ||--o| EXPERTS : "profil expert"
    USERS ||--o{ CLAIMS : "gère (manager_id)"
    INSURERS ||--o{ CLAIMS : "assure"
    CLIENTS ||--o{ VEHICLES : "possède"
    CLIENTS ||--o{ CLAIMS : "déclare"
    VEHICLES ||--o{ CLAIMS : "concerné par"
    CLAIMS ||--o{ ASSIGNMENTS : "donne lieu à"
    EXPERTS ||--o{ ASSIGNMENTS : "reçoit"
    USERS ||--o{ ASSIGNMENTS : "affecte (assigned_by)"
    ASSIGNMENTS ||--o{ EXPERT_REPORTS : "produit"
    CLAIMS ||--o{ EXPERT_REPORTS : "contient"
    EXPERTS ||--o{ EXPERT_REPORTS : "rédige"
    USERS |o--o{ EXPERT_REPORTS : "valide (validated_by)"
    CLAIMS ||--o{ CLAIM_DOCUMENTS : "conserve"
    USERS ||--o{ CLAIM_DOCUMENTS : "dépose"
    CLAIMS ||--o{ CLAIM_STATUS_HISTORIES : "historise"
    USERS ||--o{ CLAIM_STATUS_HISTORIES : "modifie le statut"
    CLAIMS ||--o{ CLAIM_NOTES : "reçoit"
    USERS ||--o{ CLAIM_NOTES : "écrit"
    USERS |o--o{ AUDIT_LOGS : "agit"
    USERS ||--o{ NOTIFICATIONS : "reçoit"
    USERS ||--o{ PERSONAL_ACCESS_TOKENS : "possède"
```

La table `number_sequences` n'a pas de relation : c'est un compteur technique.

## Tables

| Table | Rôle | Contraintes et index notables |
|---|---|---|
| `users` | Comptes de la plateforme (`role` : admin, manager, expert, supervisor ; `is_active`) | `email` unique, index sur `role`, soft delete |
| `experts` | Profil professionnel d'un utilisateur expert | `user_id` unique, `registration_number` unique |
| `insurers` | Compagnies d'assurance | `name` et `code` uniques |
| `clients` | Assurés | `client_number` unique (`CLI-000001`), index sur `email` et `(last_name, first_name)`, soft delete |
| `vehicles` | Véhicules d'un client | `registration_number` unique (stockée normalisée), `vin` unique (nullable), soft delete |
| `claims` | Sinistres (table centrale) | `claim_number` unique, index sur `status`, `incident_date`, `(manager_id, status)`, `due_at` |
| `assignments` | Historique des affectations d'experts | index sur `(expert_id, status)` et `(claim_id, status)` |
| `expert_reports` | Rapports d'expertise | `validated_claim_id` unique (voir plus bas) |
| `claim_documents` | Métadonnées des fichiers d'un dossier | index sur `(claim_id, category)`, soft delete |
| `claim_status_histories` | Journal des changements de statut (immuable) | index sur `(claim_id, created_at)` |
| `claim_notes` | Commentaires internes | index sur `(claim_id, created_at)` |
| `audit_logs` | Journal d'audit (immuable) | index sur `(entity_type, entity_id)` et `created_at` |
| `number_sequences` | Compteurs des numéros automatiques (clients ; sinistres en Phase 4) | clé primaire `(name, scope)`, pas de colonne auto-incrémentée |
| `notifications` | Notifications Laravel en base | table native Laravel |
| `password_reset_tokens` | Jetons de réinitialisation de mot de passe | `email` en clé primaire (un seul jeton actif par adresse), jeton stocké haché, durée de validité de 60 minutes |
| `personal_access_tokens` | Jetons Sanctum (intégrations externes) | table native Sanctum |

S'y ajoutent les tables techniques de Laravel : `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, et `sessions`. Cette dernière est créée par la migration des utilisateurs mais n'est pas utilisée : les sessions sont stockées dans Redis.

Les colonnes de clé étrangère sont indexées automatiquement par InnoDB.

## Valeurs contrôlées par enums

| Enum | Valeurs |
|---|---|
| `UserRole` | `admin`, `manager`, `expert`, `supervisor` |
| `ClaimStatus` | `declared`, `under_analysis`, `awaiting_expertise`, `expertise_scheduled`, `expertise_in_progress`, `report_submitted`, `awaiting_validation`, `rejected`, `closed`, `cancelled` |
| `IncidentType` | `collision`, `theft`, `vandalism`, `fire`, `natural_disaster`, `glass_breakage`, `other` |
| `ClaimSeverity` | `low`, `medium`, `high`, `critical` |
| `AssignmentStatus` | `planned`, `in_progress`, `completed`, `cancelled` |
| `ReportStatus` | `draft`, `submitted`, `validated`, `rejected` |
| `DocumentCategory` | `photo`, `accident_report`, `invoice`, `quote`, `expert_report`, `other` |

## Règles d'intégrité et de conservation

- **Pas de suppression définitive des dossiers** : un dossier est archivé (`claims.archived_at`) ou clôturé (`closed_at`).
- **Soft delete** sur `users`, `clients`, `vehicles` et `claim_documents` : l'historique reste cohérent après une désactivation ou une suppression logique.
- **Suppression d'un client** : refusée (`409`) s'il a des sinistres. Sinon, le client et ses véhicules sont supprimés logiquement dans la même transaction.
- **Suppression d'un véhicule** : refusée (`409`) s'il est rattaché à des sinistres.
- **Clés étrangères en `RESTRICT`** : aucune suppression en cascade. Seule exception, `audit_logs.user_id` passe à `NULL` si l'utilisateur est supprimé définitivement (cas d'anonymisation), afin de conserver la trace des actions.
- **Montants en `DECIMAL(12,2)`**, jamais en `FLOAT`.
- **Tables immuables** : `claim_status_histories` et `audit_logs` n'ont pas de `updated_at`.
- **Transactions** pour toute opération qui modifie plusieurs tables (en place pour toutes les Actions).
- **Unicité des immatriculations et des VIN** : elle porte sur toute la plateforme et inclut les véhicules supprimés logiquement. Les valeurs sont normalisées avant d'être enregistrées (majuscules, sans espaces ; forme `AB-123-CD` pour le format SIV), ce qui rend l'unicité insensible à la saisie. Un changement de propriétaire met à jour `vehicles.client_id`.

### Un seul rapport validé par dossier

MySQL ne propose pas d'index unique partiel. `expert_reports` contient donc une colonne générée :

```sql
validated_claim_id BIGINT UNSIGNED
  GENERATED ALWAYS AS (CASE WHEN status = 'validated' THEN claim_id ELSE NULL END) VIRTUAL
-- + index UNIQUE sur validated_claim_id
```

Un dossier peut conserver plusieurs rapports (brouillons, rejetés, corrigés), mais la base interdit d'en avoir deux au statut `validated` : les valeurs `NULL` ne sont pas comparées entre elles. Cette règle tient même en cas de requêtes concurrentes.

### Numéros automatiques

`NumberGenerator` fournit des numéros sans doublon ni trou. Il exécute un seul `INSERT … ON DUPLICATE KEY UPDATE current_value = LAST_INSERT_ID(current_value + 1)` sur `number_sequences`. La ligne de séquence est verrouillée jusqu'à la fin de la transaction appelante : deux créations simultanées sont sérialisées, et un numéro n'est consommé que si la création est validée. Le `scope` permet de repartir de 1 chaque année (sinistres).

```text
number_sequences
  name           VARCHAR(50)    ┐ clé primaire
  scope          VARCHAR(20)    ┘ ('' si la séquence n'a pas de portée)
  current_value  BIGINT UNSIGNED
```

La colonne s'appelle `current_value` et non `last_value` : ce dernier est un mot réservé de MySQL 8 (fonction de fenêtrage), qui oblige à protéger chaque requête écrite à la main.

| Séquence | Format | Statut |
|---|---|---|
| `client` | `CLI-000001` | En place |
| `claim` (scope = année) | `CLM-2026-000001` | Prévu en Phase 4 |

Le numéro n'est jamais fourni par l'appelant : l'API ignore toute valeur transmise.

## Écarts assumés par rapport au cahier des charges initial

| Ajout | Raison |
|---|---|
| Table `insurers`, `claims.insurer_id`, `claims.policy_number` | Le filtre « par assureur » du module 2 n'avait aucune donnée source |
| `claims.due_at` | Le tableau de bord compte les dossiers « en retard » : il faut une échéance. La règle de calcul sera fixée en Phase 4 |
| `claims.archived_at` | L'archivage est une exigence, mais aucune colonne ne le portait |
| `expert_reports.rejection_reason` | Le rejet d'un rapport doit être motivé |
| Champs de contenu de `expert_reports` nullables | Un brouillon peut être incomplet. La complétude est vérifiée à la soumission |
| `deleted_at` sur `users`, `clients`, `vehicles`, `claim_documents` | Conservation et traçabilité |
| Table `number_sequences` | Générer `CLI-…` et `CLM-…` sans doublon en cas de créations simultanées |

## Journal d'audit

`audit_logs` conserve, pour chaque opération sensible : l'utilisateur, l'action, l'entité concernée, les valeurs avant et après (JSON) et l'adresse IP. Les mots de passe et les secrets n'y sont jamais écrits.

| Action | Déclencheur |
|---|---|
| `auth.login` / `auth.logout` | Connexion / déconnexion |
| `auth.password_reset` | Réinitialisation du mot de passe par lien email (l'utilisateur concerné est à la fois l'acteur et l'entité) |
| `user.created` | Création d'un utilisateur |
| `user.updated` | Modification du profil ou du rôle (seuls les champs modifiés sont journalisés) |
| `user.status_changed` | Activation / désactivation |
| `client.created` | Création d'un client (numéro client uniquement) |
| `client.updated` | Modification d'un client (numéro client et noms des champs modifiés, sans leurs valeurs) |
| `client.deleted` | Suppression logique d'un client (numéro client et nombre de véhicules supprimés avec lui) |
| `vehicle.created` | Création d'un véhicule (client et immatriculation) |
| `vehicle.updated` | Modification d'un véhicule (anciennes et nouvelles valeurs des champs modifiés ; un transfert de propriétaire apparaît comme un changement de `client_id`) |
| `vehicle.deleted` | Suppression logique d'un véhicule |

Le journal est immuable : il ne doit pas dupliquer de données personnelles qu'une procédure d'effacement ne pourrait plus atteindre. C'est pourquoi les clients n'y sont représentés que par leur numéro. Les actions liées aux sinistres, aux rapports et aux documents seront ajoutées avec leurs phases.

## Points à trancher plus tard

- Règle exacte de calcul du retard (`due_at`) et délais par statut.
- Politique de conservation et d'anonymisation des utilisateurs et des clients supprimés.
- Détection des doublons de clients (même identité, même adresse).
- Rattachement d'un client à un assureur, si le besoin apparaît.
