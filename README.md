# Sinistrack

**Automotive Claims Management Platform**

Plateforme web permettant aux compagnies d'assurance et aux cabinets d'expertise de gérer les déclarations de sinistres automobiles, de suivre les expertises et de piloter les dossiers.

> 🚧 Projet en cours de développement : l'environnement Docker, le schéma de données, l'authentification, la gestion des utilisateurs, la réinitialisation du mot de passe ainsi que le référentiel clients et véhicules sont en place. Prochaine étape : la gestion des sinistres.

## Fonctionnalités

**Disponibles**

- Authentification par session (Laravel Sanctum en mode SPA, cookies et protection CSRF)
- Rôles et autorisations contrôlés côté backend (Policies)
- Gestion des utilisateurs par l'administrateur (création, modification, activation / désactivation)
- Réinitialisation du mot de passe par email (lien à usage unique, envoi par file d'attente)
- Clients et véhicules : CRUD, recherche multicritère, pagination, numéro client automatique, transfert d'un véhicule à un autre client
- Journal d'audit des connexions, des modifications d'utilisateurs, de clients et de véhicules
- Limitation de débit (connexion, réinitialisation du mot de passe et API)
- Endpoint de santé de l'API (MySQL, Redis)

**Prévues**

- Gestion des sinistres avec workflow de statuts contrôlé côté backend
- Expertises, affectation d'experts et rapports (soumission / validation / rejet)
- Documents avec téléchargement sécurisé
- Commentaires et notifications
- Tableau de bord et indicateurs
- Interface React complète

## Stack technique

| Couche | Technologie |
|---|---|
| Backend | Laravel 12 (PHP 8.4), Sanctum |
| Frontend | React, Vite, Material UI, Redux Toolkit |
| Base de données | MySQL 8.4 |
| Cache / sessions / files d'attente | Redis |
| Emails (développement) | Mailpit |
| Infrastructure | Docker, Docker Compose, Nginx |
| Tests | PHPUnit, Vitest, Playwright |
| Documentation API | OpenAPI / Swagger (prévu) |

## Architecture

Un seul point d'entrée HTTP (Nginx, port 8080) répartit les requêtes :

- `/` : application React (serveur Vite en développement)
- `/api/*` et `/sanctum/*` : API Laravel (PHP-FPM)

Sept services Docker : `nginx`, `backend` (PHP-FPM), `frontend` (Vite), `mysql`, `redis`, `queue` (worker Laravel) et `mailpit` (boîte mail de développement). MySQL, Redis et Mailpit ne sont exposés que sur `127.0.0.1`. Le détail est dans [`docs/architecture.md`](docs/architecture.md).

## Structure du dépôt

```text
sinistrack/
├── backend/    # API Laravel
├── frontend/   # Application React
├── docker/     # Configuration Nginx, PHP, MySQL
├── docs/       # Architecture, base de données, API, spécifications
├── docker-compose.yml
└── .env.example
```

## Installation

Prérequis : Docker et Docker Compose.

```bash
git clone git@github.com:aronaNg/sinistrack.git
cd sinistrack

cp .env.example .env                       # puis ajuster mots de passe, HOST_UID et HOST_GID
cp backend/.env.example backend/.env

docker compose up -d --build
docker compose exec -u www-data backend composer install
docker compose exec -u www-data backend php artisan key:generate
docker compose exec -u www-data backend php artisan migrate --seed
```

`HOST_UID` et `HOST_GID` correspondent à ton utilisateur (`id -u` et `id -g`) : ils évitent les problèmes de droits sur les fichiers partagés avec les conteneurs.

| Service | URL |
|---|---|
| Application | http://localhost:8080 |
| API | http://localhost:8080/api/v1 |
| Santé de l'API | http://localhost:8080/api/v1/health |
| Mailpit (emails de développement) | http://localhost:8025 |
| MySQL (hôte) | 127.0.0.1:3307 |
| Redis (hôte) | 127.0.0.1:6379 |

En développement, aucun email ne quitte la machine : Mailpit les capture tous, et ils sont consultables sur http://localhost:8025. L'envoi est assuré par le worker `queue`.

### Comptes et données de démonstration

Créés par le seeder, **uniquement hors production**. Mot de passe commun : `password`.

| Rôle | Email |
|---|---|
| Administrateur | admin@sinistrack.test |
| Gestionnaire | manager@sinistrack.test |
| Superviseur | supervisor@sinistrack.test |
| Expert | expert1@sinistrack.test, expert2@sinistrack.test, expert3@sinistrack.test |

Le seeder crée aussi trois assureurs fictifs et 15 clients (`CLI-000001` à `CLI-000015`) possédant chacun un à trois véhicules.

## Droits par rôle

| Ressource | Administrateur | Gestionnaire | Superviseur | Expert |
|---|---|---|---|---|
| Utilisateurs | tout | non | non | non |
| Clients et véhicules : consulter | oui | oui | oui | non |
| Clients et véhicules : créer, modifier | oui | oui | non | non |
| Clients et véhicules : supprimer | oui | non | non | non |

L'expert n'a pas accès au référentiel : il verra l'assuré et le véhicule de ses missions depuis la fiche sinistre. Les droits sur les sinistres, les expertises et les documents arrivent avec leurs phases.

## Utiliser l'API

L'authentification se fait par cookie de session. Le client récupère d'abord un cookie CSRF, puis se connecte :

```bash
BASE=http://localhost:8080
H=(-H "Accept: application/json" -H "Referer: $BASE")

# 1. Cookie CSRF
curl -s -o /dev/null -c jar.txt "${H[@]}" $BASE/sanctum/csrf-cookie
XSRF=$(awk '$6=="XSRF-TOKEN"{print $7}' jar.txt | python3 -c "import sys,urllib.parse;print(urllib.parse.unquote(sys.stdin.read().strip()))")

# 2. Connexion (compte gestionnaire)
curl -s -b jar.txt -c jar.txt "${H[@]}" -H "Content-Type: application/json" \
  -H "X-XSRF-TOKEN: $XSRF" \
  -d '{"email":"manager@sinistrack.test","password":"password"}' $BASE/api/v1/auth/login

# 3. Appels protégés
curl -s -b jar.txt "${H[@]}" "$BASE/api/v1/clients?search=dupont&per_page=5"
curl -s -b jar.txt "${H[@]}" "$BASE/api/v1/vehicles?search=ab123cd"
```

La référence complète des endpoints se trouve dans [`docs/api.md`](docs/api.md).

## Sécurité

En place :

- Sessions par cookie `HttpOnly` et protection CSRF ; aucun jeton secret stocké côté navigateur.
- Autorisations par Policies, vérifiées avant la validation des données : un utilisateur non autorisé reçoit `403` sans connaître les règles de validation.
- Réponse de connexion identique pour un mot de passe erroné, un email inconnu ou un compte désactivé.
- Compte désactivé rejeté immédiatement, même avec une session encore ouverte.
- Mots de passe de 12 caractères minimum, avec majuscules, minuscules et chiffres (et vérification de fuites en production).
- Réinitialisation du mot de passe : réponse identique que l'adresse existe ou non, email envoyé par la file d'attente, lien valable 60 minutes et à usage unique, aucun email pour un compte désactivé.
- Après une réinitialisation, les jetons d'API de l'utilisateur sont révoqués, et ses sessions ouvertes sont invalidées (middleware `AuthenticateSession` de Sanctum).
- Limitation de débit : 5 tentatives de connexion par minute et par couple email + IP, 3 demandes de réinitialisation par minute et par couple email + IP, 120 requêtes par minute sur le reste de l'API.
- Un administrateur ne peut ni désactiver son propre compte ni changer son propre rôle.
- Assignation de masse maîtrisée : rôle, statut, numéro client et numéro de dossier ne viennent jamais d'une requête.
- Recherches sûres : caractères joker `LIKE` échappés, colonnes de tri en liste blanche.
- Journal d'audit des opérations sensibles, sans mot de passe ni secret, et sans copie des données personnelles des clients (seuls le numéro client et le nom des champs modifiés sont conservés).
- Erreurs JSON sans détail interne.

Prévu : stockage privé des documents avec téléchargement authentifié, contrôle d'accès par dossier, validation du contenu des fichiers, procédure d'anonymisation (RGPD).

## Tests

```bash
docker compose exec -u www-data backend php artisan test
```

Les tests tournent sur la base dédiée `sinistrack_test`. Une protection dans `tests/TestCase.php` refuse de les exécuter si l'application n'est pas en environnement `testing` avec une base se terminant par `_test`, afin qu'aucun test ne puisse effacer la base de développement. Le courrier est lui aussi isolé : les tests n'envoient jamais d'email vers Mailpit.

Couverture actuelle :

- authentification : connexion, déconnexion, limitation de débit, compte désactivé ;
- réinitialisation du mot de passe : jeton valide, expiré, à usage unique, compte désactivé, réponses uniformes ;
- gestion des utilisateurs : matrice d'autorisation et règles de validation ;
- clients et véhicules : autorisations par rôle, normalisation des immatriculations et des VIN, recherche multicritère, pagination, tri, transfert de propriété, suppression et conflits, audit ;
- générateur de numéros et seeders.

## Modèle de données

16 tables métier : `users`, `experts`, `insurers`, `clients`, `vehicles`, `claims`, `assignments`, `expert_reports`, `claim_documents`, `claim_status_histories`, `claim_notes`, `audit_logs`, `notifications`, `password_reset_tokens`, `personal_access_tokens`, `number_sequences`. Le détail figure dans [`docs/database.md`](docs/database.md).

Choix de conception :

- **Aucune suppression définitive des dossiers** : ils sont archivés (`archived_at`). Utilisateurs, clients, véhicules et documents utilisent le soft delete.
- **Clés étrangères en `RESTRICT`** : rien ne disparaît en cascade, l'historique et l'audit gardent leur sens.
- **Numéros automatiques sans doublon ni trou** : un service de séquence atomique, verrouillé jusqu'à la fin de la transaction (`CLI-000001`, puis `CLM-2026-000001` pour les sinistres).
- **Un seul rapport d'expertise validé par dossier**, garanti par MySQL (colonne générée avec index unique).
- **Montants en `DECIMAL(12,2)`**, jamais en `FLOAT`.
- **Statuts et types en `VARCHAR`** contraints par des enums PHP.

## Commandes utiles

```bash
docker compose ps                                                          # état des services
docker compose logs -f backend queue nginx                                 # logs
docker compose exec -u www-data backend php artisan route:list --path=api  # routes de l'API
docker compose exec -u www-data backend php artisan migrate:fresh --seed   # réinitialiser la base de développement
docker compose exec frontend npm install                                   # après ajout d'une dépendance front
docker compose restart queue                                               # après modification d'un Job ou d'une notification
```

## Feuille de route

- [x] Phase 1 : Initialisation du projet (Docker, Laravel, React)
- [x] Phase 2 : Modélisation et authentification
  - [x] Migrations, enums, modèles, factories, seeder
  - [x] Authentification Sanctum, rôles, Policies, gestion des utilisateurs, rate limiting, audit
  - [x] Réinitialisation du mot de passe
- [x] Phase 3 : Clients et véhicules
- [ ] Phase 4 : Gestion des sinistres
- [ ] Phase 5 : Expertises et documents
- [ ] Phase 6 : Frontend et tableau de bord
- [ ] Phase 7 : Tests et optimisation
- [ ] Phase 8 : Finalisation
