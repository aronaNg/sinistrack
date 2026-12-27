import { apiClient, fetchCsrfCookie } from './client';

const NO_SESSION_REDIRECT = { skipUnauthorizedHandler: true };

export const authApi = {
  async login(credentials) {
    await fetchCsrfCookie();
    const { data } = await apiClient.post('/auth/login', credentials, NO_SESSION_REDIRECT);

    return data.data;
  },

  async logout() {
    await apiClient.post('/auth/logout', null, NO_SESSION_REDIRECT);
  },

  /** Utilisateur connecté, ou erreur 401 s'il n'y a pas de session (attendu au démarrage). */
  async me() {
    const { data } = await apiClient.get('/auth/me', NO_SESSION_REDIRECT);

    return data.data;
  },

  async forgotPassword(email) {
    await fetchCsrfCookie();
    const { data } = await apiClient.post('/auth/forgot-password', { email });

    return data.message;
  },

  async resetPassword(payload) {
    await fetchCsrfCookie();
    const { data } = await apiClient.post('/auth/reset-password', payload);

    return data.message;
  },
};