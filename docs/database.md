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
| `claims` | Sinistres (table centrale) | `claim_number` unique (`CLM-2026-000001`), index sur `status`, `incident_date`, `(manager_id, status)`, `due_at` |
| `assignments` | Affectations d'experts (historique complet) | index sur `(expert_id, status)` et `(claim_id, status)` |
| `expert_reports` | Rapports d'expertise | `validated_claim_id` unique (voir plus bas) |
| `claim_documents` | Métadonnées des fichiers d'un dossier | index sur `(claim_id, category)`, soft delete |
| `claim_status_histories` | Journal des changements de statut (immuable) | index sur `(claim_id, created_at)` |
| `claim_notes` | Commentaires, internes ou visibles par tous | index sur `(claim_id, created_at)` |
| `audit_logs` | Journal d'audit (immuable) | index sur `(entity_type, entity_id)` et `created_at` |
| `number_sequences` | Compteurs des numéros automatiques (clients, sinistres) | clé primaire `(name, scope)`, pas de colonne auto-incrémentée |
| `notifications` | Notifications applicatives | table native Laravel, identifiant UUID, `data` JSON |
| `password_reset_tokens` | Jetons de réinitialisation de mot de passe | `email` en clé primaire (un seul jeton actif par adresse), jeton stocké haché, validité 60 minutes |
| `personal_access_tokens` | Jetons Sanctum (intégrations externes) | table native Sanctum |

S'y ajoutent les tables techniques de Laravel : `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, et `sessions`. Cette dernière est créée par la migration des utilisateurs mais n'est pas utilisée : les sessions sont stockées dans Redis.

Les colonnes de clé étrangère sont indexées automatiquement par InnoDB. Les fichiers des documents ne sont pas en base : seul leur chemin l'est (voir plus bas).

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
| `NotificationType` | `expert_assigned`, `assignment_cancelled`, `report_submitted`, `report_validated`, `report_rejected`, `claim_overdue` |

L'enum `ClaimStatus` porte aussi la matrice des transitions (`allowedTransitions()`, `manualTransitions()`), documentée dans `docs/specifications.md`.

## Règles d'intégrité et de conservation

- **Pas de suppression définitive des dossiers** : un dossier est archivé (`claims.archived_at`) ou clôturé (`closed_at`).
- **Soft delete** sur `users`, `clients`, `vehicles` et `claim_documents` : l'historique reste cohérent après une désactivation ou une suppression logique.
- **Suppression d'un client** : refusée (`409`) s'il a des sinistres. Sinon, le client et ses véhicules sont supprimés logiquement dans la même transaction.
- **Suppression d'un véhicule** : refusée (`409`) s'il est rattaché à des sinistres.
- **Clés étrangères en `RESTRICT`** : aucune suppression en cascade. Seule exception, `audit_logs.user_id` passe à `NULL` si l'utilisateur est supprimé définitivement (cas d'anonymisation), afin de conserver la trace des actions.
- **Montants en `DECIMAL(12,2)`**, jamais en `FLOAT`.
- **Tables immuables** : `claim_status_histories` et `audit_logs` n'ont pas de `updated_at`.
- **Transactions** pour toute opération qui modifie plusieurs tables (en place pour toutes les Actions).
- **Unicité des immatriculations et des VIN** : elle porte sur toute la plateforme et inclut les véhicules supprimés logiquement. Les valeurs sont normalisées avant d'être enregistrées (majuscules, sans espaces ; forme `AB-123-CD` pour le format SIV). Un changement de propriétaire met à jour `vehicles.client_id`.

### Sinistres

| Colonne | Règle |
|---|---|
| `claim_number` | Posé par le serveur au format `CLM-AAAA-NNNNNN`. La séquence repart de 1 chaque année (`number_sequences`, `scope` = année). Jamais fourni par l'appelant |
| `status` | Toujours `declared` à la création, ensuite modifié uniquement par l'Action `TransitionClaim` (matrice de transitions, verrou de ligne) |
| `manager_id` | Utilisateur qui déclare le dossier, modifiable par un administrateur (vers un gestionnaire actif) tant que le dossier n'est pas final |
| `declaration_date` | Date de création du dossier, posée par le serveur |
| `incident_date` | Date du sinistre, jamais dans le futur |
| `due_at` | Échéance facultative saisie par le gestionnaire. **Règle de retard** : un dossier est en retard si `due_at` est dépassée et si son statut n'est ni `closed` ni `cancelled`. Sans échéance, il n'est jamais en retard |
| `overdue_notified_for` | Échéance (`due_at`) pour laquelle le gestionnaire a déjà été prévenu du retard. Écrite uniquement par la commande `claims:notify-overdue` : une échéance repoussée puis dépassée à nouveau est signalée de nouveau |
| `closed_at` | Posée lors du passage à `closed`, qui exige un rapport d'expertise validé |
| `archived_at` | Posée par l'archivage, possible uniquement sur un dossier final. Les dossiers archivés sont masqués par défaut dans les listes |
| `client_id`, `vehicle_id` | Figés après la création. Le véhicule appartient au client du dossier |
| `estimated_amount` | `DECIMAL(12,2)` nullable |

Un dossier clôturé ou annulé est en lecture seule : sa modification, son changement de statut ou de gestionnaire, et l'ajout ou la suppression de documents sont refusés.

Chaque dossier possède au moins une ligne dans `claim_status_histories` : la première, créée avec le dossier, a un `previous_status` à `NULL` et un `new_status` à `declared`. Les suivantes enregistrent chaque transition avec son auteur et un motif (obligatoire pour une annulation, repris pour un rejet de rapport ou une annulation d'affectation).

`claim_notes.is_internal` distingue les notes réservées au staff (administrateur, gestionnaire, superviseur) des notes visibles aussi par l'expert affecté.

### Affectations et rapports

- Un dossier a **au plus une affectation active** (`planned` ou `in_progress`) : on n'affecte que sur un dossier « En attente d'expertise », et l'affectation fait quitter ce statut.
- Une affectation annulée reste dans l'historique (`cancelled`) ; une affectation dont le rapport est validé passe à `completed`.
- Un dossier peut conserver **plusieurs rapports** au fil du temps, mais un seul rapport est « ouvert » à la fois (brouillon, soumis ou rejeté). Un rapport rejeté est corrigé sur place : il repasse en brouillon.
- `expert_reports.rejection_reason` conserve le dernier motif de rejet ; l'historique complet des motifs est dans `claim_status_histories`.
- Un brouillon peut être incomplet (colonnes de contenu `NULL`) ; la complétude est vérifiée à la soumission.

### Un seul rapport validé par dossier

MySQL ne propose pas d'index unique partiel. `expert_reports` contient donc une colonne générée :

```sql
validated_claim_id BIGINT UNSIGNED
  GENERATED ALWAYS AS (CASE WHEN status = 'validated' THEN claim_id ELSE NULL END) VIRTUAL
-- + index UNIQUE sur validated_claim_id
```

Un dossier peut conserver plusieurs rapports (brouillons, rejetés, corrigés), mais la base interdit d'en avoir deux au statut `validated` : les valeurs `NULL` ne sont pas comparées entre elles. Cette règle tient même en cas de requêtes concurrentes. La clôture d'un dossier s'appuie sur elle : elle exige l'existence d'un rapport validé.

### Documents

| Colonne | Règle |
|---|---|
| `stored_path` | Chemin relatif sur le disque privé `documents` : `claims/{claim_id}/{uuid}.{ext}`. Généré par le serveur, jamais issu du nom envoyé. Jamais renvoyé par l'API |
| `original_name` | Nom d'origine nettoyé (255 caractères au plus), utilisé pour l'affichage et le nom du téléchargement |
| `mime_type` | Type **détecté sur le contenu** : `image/jpeg`, `image/png`, `image/webp` ou `application/pdf` |
| `file_size` | Taille en octets (10 Mo au plus à l'envoi) |
| `category` | Enum `DocumentCategory` |
| `deleted_at` | Suppression logique : la ligne est masquée, **le fichier est conservé** sur le disque |

Les fichiers eux-mêmes sont sur le disque, pas en base : une sauvegarde de la base doit donc être accompagnée d'une sauvegarde de `storage/app/private/documents`.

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
| `claim` (scope = année) | `CLM-2026-000001` | En place |

### Notifications

La table native `notifications` stocke, pour chaque notification, un identifiant UUID, le destinataire, la date de lecture et un JSON `data` limité à `type`, `claim_id`, `claim_number`, `message` (plus l'identifiant de l'affectation, du rapport ou l'échéance selon le type). Aucune donnée personnelle n'y figure.

## Écarts assumés par rapport au cahier des charges initial

| Ajout | Raison |
|---|---|
| Table `insurers`, `claims.insurer_id`, `claims.policy_number` | Le filtre « par assureur » du module 2 n'avait aucune donnée source |
| `claims.due_at` | Le tableau de bord compte les dossiers « en retard » : il faut une échéance. La règle de retard est définie ci-dessus |
| `claims.overdue_notified_for` | Ne signaler un retard qu'une fois par échéance, sans table supplémentaire |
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
| `auth.password_reset` | Réinitialisation du mot de passe par lien email |
| `user.created`, `user.updated`, `user.status_changed` | Gestion des comptes (seuls les champs modifiés sont journalisés) |
| `client.created`, `client.updated`, `client.deleted` | Clients : numéro client et noms des champs modifiés, sans leurs valeurs |
| `vehicle.created`, `vehicle.updated`, `vehicle.deleted` | Véhicules (un transfert de propriétaire apparaît comme un changement de `client_id`) |
| `claim.created`, `claim.updated`, `claim.archived`, `claim.unarchived` | Sinistres : numéro de dossier et noms des champs modifiés |
| `claim.status_changed` | Statut avant et après ; le motif est conservé dans `claim_status_histories` |
| `claim.manager_changed` | Identifiants du gestionnaire avant et après |
| `assignment.created`, `assignment.cancelled`, `assignment.started` | Affectations : numéro de dossier et identifiant de l'expert |
| `report.created`, `report.updated`, `report.submitted`, `report.validated`, `report.rejected` | Rapports : numéro de dossier et noms des champs modifiés, jamais le contenu |
| `document.uploaded`, `document.downloaded`, `document.deleted` | Documents : numéro de dossier et catégorie |

Le journal est immuable : il ne doit pas dupliquer de données personnelles qu'une procédure d'effacement ne pourrait plus atteindre. C'est pourquoi les clients, les sinistres et les rapports n'y sont représentés que par leur numéro ou leur identifiant, et les modifications par le nom des champs touchés.

## Points à trancher plus tard

- Politique de conservation et d'anonymisation des utilisateurs, des clients et des sinistres supprimés ou archivés depuis longtemps.
- Purge des documents supprimés logiquement (délai de conservation, suppression des fichiers du disque).
- Détection des doublons de clients (même identité, même adresse).
- Échéance par défaut des dossiers (délai de traitement selon la gravité), si l'on souhaite ne plus la saisir à la main.
- Rattachement d'un client à un assureur, si le besoin apparaît.
