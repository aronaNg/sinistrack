import axios from 'axios';
import { normalizeError } from './errors';

/** Client unique de l'application. Chemins relatifs : l'API est servie par la même origine que l'interface. */
export const apiClient = axios.create({
  baseURL: '/api/v1',
  withCredentials: true,
  headers: {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
});

let unauthorizedHandler = null;

/** Enregistre la réaction à une session expirée (déconnexion de l'état, retour à la connexion). */
export function setUnauthorizedHandler(handler) {
  unauthorizedHandler = handler;
}

/** Initialise (ou renouvelle) le cookie CSRF de Sanctum. Hors du préfixe /api/v1. */
export async function fetchCsrfCookie() {
  await axios.get('/sanctum/csrf-cookie', { withCredentials: true });
}

apiClient.interceptors.response.use(
  (response) => response,
  async (error) => {
    const config = error.config;
    const status = error.response?.status;

    // Jeton CSRF absent ou périmé : on le renouvelle et on rejoue la requête une seule fois
    if (status === 419 && config && !config._csrfRetried) {
      config._csrfRetried = true;
      await fetchCsrfCookie();

      return apiClient(config);
    }

    // Session expirée (sauf pour les appels qui attendent légitimement un 401, comme /auth/me)
    if (status === 401 && !config?.skipUnauthorizedHandler) {
      unauthorizedHandler?.();
    }

    return Promise.reject(normalizeError(error));
  },
);