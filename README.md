# Sinistrack

**Automotive Claims Management Platform**

Plateforme web permettant aux compagnies d'assurance et aux cabinets d'expertise de gérer les déclarations de sinistres automobiles, de suivre les expertises et de piloter les dossiers.

> 🚧 Projet en cours de développement : l'environnement Docker et le schéma de base de données sont en place (Phases 1 et 2 en partie). L'authentification est la prochaine étape.

## Fonctionnalités prévues

- Tableau de bord et indicateurs
- Gestion des sinistres avec workflow de statuts contrôlé côté backend
- Clients et véhicules
- Expertises, affectation d'experts et rapports (soumission / validation / rejet)
- Documents avec téléchargement sécurisé
- Historique, journal d'audit, commentaires et notifications
- Gestion des rôles : administrateur, gestionnaire, expert, superviseur

## Stack technique

| Couche | Technologie |
|---|---|
| Backend | Laravel 12 (PHP 8.4), Sanctum |
| Frontend | React, Vite, Material UI, Redux Toolkit |
| Base de données | MySQL 8.4 |
| Cache / files d'attente | Redis |
| Infrastructure | Docker, Docker Compose, Nginx |
| Tests | PHPUnit, Vitest, Playwright |
| Documentation API | OpenAPI / Swagger |

## Architecture

Un seul point d'entrée HTTP (Nginx, port 8080) répartit les requêtes :

- `/` : application React (serveur Vite en développement)
- `/api/*` et `/sanctum/*` : API Laravel (PHP-FPM)

Six services Docker : `nginx`, `backend` (PHP-FPM), `frontend` (Vite), `mysql`, `redis` et `queue` (worker Laravel). MySQL et Redis ne sont exposés que sur `127.0.0.1`.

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
| MySQL (hôte) | 127.0.0.1:3307 |
| Redis (hôte) | 127.0.0.1:6379 |

### Comptes de démonstration

Créés par le seeder, **uniquement hors production**. Mot de passe commun : `password`.

| Rôle | Email |
|---|---|
| Administrateur |
