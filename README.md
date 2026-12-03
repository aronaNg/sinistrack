# Sinistrack

**Automotive Claims Management Platform**

Plateforme web permettant aux compagnies d'assurance et aux cabinets d'expertise de gérer les déclarations de sinistres automobiles, de suivre les expertises et de piloter les dossiers.

> 🚧 Projet en cours de développement (Phase 1 : initialisation).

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
| Backend | Laravel 12 (PHP), Sanctum |
| Frontend | React, Vite, Material UI, Redux Toolkit |
| Base de données | MySQL 8.4 |
| Cache / files d'attente | Redis |
| Infrastructure | Docker, Docker Compose, Nginx |
| Tests | PHPUnit, Vitest, Playwright |
| Documentation API | OpenAPI / Swagger |

## Structure du dépôt

```text
sinistrack/
├── backend/    # API Laravel
├── frontend/   # Application React
├── docker/     # Configuration Nginx, PHP, MySQL
├── docs/       # Architecture, base de données, API, spécifications
└── docker-compose.yml
```

## Installation

Prérequis : Docker et Docker Compose

```bash
git clone git@github.com:aronaNg/sinistrack.git
cd sinistrack

cp .env.example .env                       # puis ajuster mots de passe, HOST_UID et HOST_GID
cp backend/.env.example backend/.env

docker compose up -d --build
docker compose exec -u www-data backend composer install
docker compose exec -u www-data backend php artisan key:generate
docker compose exec -u www-data backend php artisan migrate
```

| Service | URL |
|---|---|
| Application | http://localhost:8080 |
| API | http://localhost:8080/api/v1 |
| Santé de l'API | http://localhost:8080/api/v1/health |
| MySQL (hôte) | 127.0.0.1:3307 |
| Redis (hôte) | 127.0.0.1:6379 |

## Feuille de route

- [ ] Phase 1 : Initialisation du projet
- [ ] Phase 2 : Modélisation et authentification
- [ ] Phase 3 : Clients et véhicules
- [ ] Phase 4 : Gestion des sinistres
- [ ] Phase 5 : Expertises et documents
- [ ] Phase 6 : Frontend et tableau de bord
- [ ] Phase 7 : Tests et optimisation
- [ ] Phase 8 : Finalisation
