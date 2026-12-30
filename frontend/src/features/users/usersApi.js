import { api } from '../../api';

export const usersApi = api.injectEndpoints({
  endpoints: (build) => ({
    /** Gestionnaires actifs, pour le changement de gestionnaire d'un dossier (administrateur). */
    getManagers: build.query({
      query: () => ({
        url: '/users',
        params: { role: 'manager', is_active: 1, per_page: 100, sort: 'last_name' },
      }),
      transformResponse: (body) => body.data,
      providesTags: ['User'],
    }),
  }),
});

export const { useGetManagersQuery } = usersApi;