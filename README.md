# Sinistrack

**Automotive Claims Management Platform**

Plateforme web permettant aux compagnies d'assurance et aux cabinets d'expertise de gérer les déclarations de sinistres automobiles, de suivre les expertises et de piloter les dossiers.

> 🚧 Projet en cours de développement : l'API est complète (authentification, clients et véhicules, sinistres, expertises, documents, notifications). Prochaine étape : l'interface React et le tableau de bord.

## Fonctionnalités

**Disponibles (API)**

- Authentification par session (Laravel Sanctum en mode SPA, cookies et protection CSRF), réinitialisation du mot de passe par email
- Rôles et autorisations contrôlés côté backend (Policies), gestion des utilisateurs par l'administrateur
- Clients et véhicules : CRUD, recherche multicritère, pagination, numéro client automatique, transfert de véhicule
- Sinistres : numéro automatique, workflow de statuts contrôlé par une matrice de transitions, historique, notes internes, archivage, recherche et filtres multicritères, détection des retards
- Expertises : liste des experts, affectation, démarrage de l'expertise, rapports (brouillon, soumission, validation, rejet avec motif, correction), clôture conditionnée à un rapport validé
- Documents : dépôt de photos, constats, factures, devis et rapports PDF dans un stockage privé, contrôle du contenu des fichiers, téléchargement authentifié et audité
- Notifications (affectation, rapport soumis, validé, rejeté, retard) et relance quotidienne des dossiers en retard
- Journal d'audit des opérations sensibles, sans données personnelles
- Limitation de débit et endpoint de santé de l'API (MySQL, Redis)

**Prévues**

- Tableau de bord et indicateurs
- Interface React complète
- Documentation OpenAPI, images Docker de production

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

Huit services Docker : `nginx`, `backend` (PHP-FPM), `queue` (worker Laravel), `scheduler` (tâches planifiées), `frontend` (Vite), `mysql`, `redis` et `mailpit` (boîte mail de développement). MySQL, Redis et Mailpit ne sont exposés que sur `127.0.0.1`. Les documents des dossiers sont écrits sur un disque privé, jamais exposé par Nginx. Le détail est dans [`docs/architecture.md`](docs/architecture.md).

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

En développement, aucun email ne quitte la machine : Mailpit les capture tous, et l'envoi est assuré par le worker `queue`.

### Comptes et données de démonstration

Créés par le seeder, **uniquement hors production**. Mot de passe commun : `password`.

| Rôle | Email |
|---|---|
| Administrateur | admin@sinistrack.test |
| Gestionnaire | manager@sinistrack.test |
| Superviseur | supervisor@sinistrack.test |
| Expert | expert1@sinistrack.test, expert2@sinistrack.test, expert3@sinistrack.test |

Le seeder crée aussi trois assureurs fictifs, 15 clients (`CLI-000001` à `CLI-000015`) avec un à trois véhicules chacun, et 12 sinistres à différents statuts avec leur historique. `expert1@` a une mission planifiée et `expert2@` une expertise en cours : connecte-toi avec ces comptes pour voir uniquement leurs dossiers.

## Droits par rôle

| Ressource | Administrateur | Gestionnaire | Superviseur | Expert |
|---|---|---|---|---|
| Utilisateurs | tout | non | non | non |
| Clients et véhicules | tout | consulter, créer, modifier | consulter | non |
| Sinistres : consulter | tous | tous | tous | uniquement ses dossiers |
| Sinistres : créer, modifier, statut, archiver | oui | oui | non | non |
| Affectations | affecter, annuler, démarrer | affecter, annuler, démarrer | consulter | démarrer la sienne |
| Rapports | consulter, valider, rejeter | consulter, valider, rejeter | consulter | rédiger, modifier, soumettre le sien |
| Documents | tout | tout | consulter, télécharger | déposer (photos, rapports, autres) et télécharger sur ses dossiers |
| Notifications | les siennes | les siennes | les siennes | les siennes |

Le détail complet figure dans [`docs/api.md`](docs/api.md) et [`docs/specifications.md`](docs/specifications.md).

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
curl -s -b jar.txt "${H[@]}" "$BASE/api/v1/claims?status[]=awaiting_expertise&per_page=5"
curl -s -b jar.txt "${H[@]}" "$BASE/api/v1/experts?is_available=1"
curl -s -b jar.txt "${H[@]}" "$BASE/api/v1/notifications?unread=1"
```

La référence complète des endpoints se trouve dans [`docs/api.md`](docs/api.md).

## Workflow d'un sinistre

```text
Déclaré → En cours d'analyse → En attente d'expertise → Expertise planifiée → Expertise en cours
        → Rapport soumis → En attente de validation → Clôturé
                                   ↘ Rejeté → (correction) → Expertise en cours
Annulé : depuis tout statut non final, avec motif
```

Les transitions sont contrôlées par le backend (matrice dans [`docs/specifications.md`](docs/specifications.md)). Les étapes d'expertise sont effectuées par les actions d'affectation et de rapport, jamais par un simple changement de statut, et un dossier ne peut être clôturé qu'avec un rapport validé.

## Sécurité

En place :

- Sessions par cookie `HttpOnly` et protection CSRF ; aucun jeton secret stocké côté navigateur.
- Autorisations par Policies, vérifiées avant la validation des données : un utilisateur non autorisé reçoit `403` sans connaître les règles de validation.
- Contrôle d'accès par dossier : un expert ne voit que les dossiers, rapports et documents de ses affectations ; un identifiant deviné donne `403`. Un expert ne valide jamais un rapport.
- Réponse de connexion identique pour un mot de passe erroné, un email inconnu ou un compte désactivé. Compte désactivé rejeté immédiatement, même avec une session ouverte.
- Mots de passe de 12 caractères minimum, avec majuscules, minuscules et chiffres (et vérification de fuites en production).
- Réinitialisation du mot de passe : réponse identique que l'adresse existe ou non, email envoyé par la file d'attente, lien valable 60 minutes et à usage unique ; jetons d'API révoqués et sessions ouvertes invalidées ensuite.
- Documents : stockage privé hors du répertoire public, nom de fichier généré, type vérifié sur le contenu (JPEG, PNG, WebP, PDF), 10 Mo au plus, téléchargement authentifié en pièce jointe, chaque téléchargement audité.
- Workflow des sinistres verrouillé côté backend (matrice de transitions, verrou de ligne contre les modifications simultanées).
- Limitation de débit : 5 tentatives de connexion par minute et par couple email + IP, 3 demandes de réinitialisation, 120 requêtes par minute sur le reste de l'API.
- Assignation de masse maîtrisée : rôle, statut, numéros et gestionnaire ne viennent jamais d'une requête. Recherches sûres (jokers `LIKE` échappés, tris en liste blanche).
- Journal d'audit des opérations sensibles, sans mot de passe ni donnée personnelle (clients, sinistres et rapports n'y figurent que par leur numéro et le nom des champs modifiés). Notifications sans donnée personnelle.
- Erreurs JSON sans détail interne.

À prévoir : analyse antivirus des fichiers, procédure d'anonymisation (RGPD) et purge des documents supprimés.

## Tests

```bash
docker compose exec -u www-data backend php artisan test
```

Les tests tournent sur la base dédiée `sinistrack_test`. Une protection dans `tests/TestCase.php` refuse de les exécuter si l'application n'est pas en environnement `testing` avec une base se terminant par `_test`, afin qu'aucun test ne puisse effacer la base de développement. Le courrier et les fichiers sont eux aussi isolés : les tests n'envoient pas d'email vers Mailpit et n'écrivent pas de document réel.

Couverture actuelle :

- authentification (connexion, déconnexion, limitation de débit, compte désactivé) et réinitialisation du mot de passe ;
- gestion des utilisateurs, clients et véhicules : matrices d'autorisation, validation, recherche, transfert, suppression et conflits ;
- sinistres : numérotation annuelle, workflow (matrice de transitions, motif d'annulation, clôture conditionnée), accès par rôle, notes, archivage, filtres ;
- expertises : affectation, annulation, démarrage, rapports (brouillon, soumission, validation, rejet, correction) et notifications ;
- **parcours complet** de la déclaration à la clôture, avec l'historique complet ;
- documents : types et contenus refusés, taille, catégories par rôle, droits, téléchargement audité, suppression logique ;
- relance des dossiers en retard, générateur de numéros et seeders.

## Modèle de données

16 tables métier : `users`, `experts`, `insurers`, `clients`, `vehicles`, `claims`, `assignments`, `expert_reports`, `claim_documents`, `claim_status_histories`, `claim_notes`, `audit_logs`, `notifications`, `password_reset_tokens`, `personal_access_tokens`, `number_sequences`. Le détail figure dans [`docs/database.md`](docs/database.md).

Choix de conception :

- **Aucune suppression définitive des dossiers** : ils sont archivés. Utilisateurs, clients, véhicules et documents utilisent le soft delete ; le fichier d'un document supprimé est conservé.
- **Clés étrangères en `RESTRICT`** : rien ne disparaît en cascade, l'historique et l'audit gardent leur sens.
- **Numéros automatiques sans doublon ni trou** : un service de séquence atomique (`CLI-000001`, `CLM-2026-000001`).
- **Un seul rapport d'expertise validé par dossier**, garanti par MySQL (colonne générée avec index unique).
- **Montants en `DECIMAL(12,2)`**, jamais en `FLOAT`.
- **Statuts et types en `VARCHAR`** contraints par des enums PHP.

## Commandes utiles

```bash
docker compose ps                                                          # état des services
docker compose logs -f backend queue scheduler nginx                       # logs
docker compose exec -u www-data backend php artisan route:list --path=api  # routes de l'API
docker compose exec -u www-data backend php artisan schedule:list          # tâches planifiées
docker compose exec -u www-data backend php artisan claims:notify-overdue  # relance manuelle des retards
docker compose exec -u www-data backend php artisan migrate:fresh --seed   # réinitialiser la base de développement
docker compose exec frontend npm install                                   # après ajout d'une dépendance front
docker compose restart queue scheduler                                     # après modification d'un Job, d'une notification ou d'une commande
```

## Feuille de route

- [x] Phase 1 : Initialisation du projet (Docker, Laravel, React)
- [x] Phase 2 : Modélisation et authentification
- [x] Phase 3 : Clients et véhicules
- [x] Phase 4 : Gestion des sinistres
- [x] Phase 5 : Expertises et documents
- [ ] Phase 6 : Frontend et tableau de bord
- [ ] Phase 7 : Tests et optimisation
- [ ] Phase 8 : Finalisation
