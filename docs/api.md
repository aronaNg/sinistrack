# API REST

Préfixe : `/api/v1`. Format : JSON. Authentification prévue : Laravel Sanctum en mode SPA (cookies et CSRF).

Base locale : `http://localhost:8080/api/v1`

## Endpoints disponibles

| Méthode | Endpoint | Description | Authentification |
|---|---|---|---|
| GET | `/health` | État de l'API, de MySQL et de Redis | Non |

Exemple de réponse (`200`) :

```json
{ "status": "ok", "services": { "mysql": "ok", "redis": "ok" } }
```

Si un service est indisponible, la réponse est `503` avec `"status": "degraded"`. Aucun détail d'erreur n'est exposé.

## Endpoints prévus

| Groupe | Phase |
|---|---|
| Authentification et utilisateurs (`/auth/*`, `/users`) | 2 |
| Clients et véhicules | 3 |
| Sinistres, statuts, historique, notes | 4 |
| Experts, affectations, rapports | 5 |
| Documents | 5 |
| Tableau de bord | 6 |

Toutes les listes supporteront la pagination, le tri et les filtres. Une documentation OpenAPI sera produite en Phase 8.
