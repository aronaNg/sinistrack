import { apiClient } from './client';
import { toPlainError } from './errors';

/** Adaptateur RTK Query : les requêtes passent par le client Axios (cookies, CSRF, intercepteurs). */
export const axiosBaseQuery =
  () =>
  async ({ url, method = 'GET', data, params }) => {
    try {
      const response = await apiClient({ url, method, data, params });

      return { data: response.data };
    } catch (error) {
      return { error: toPlainError(error) };
    }
  };