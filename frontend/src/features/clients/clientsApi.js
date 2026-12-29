import { api } from '../../api';

export const clientsApi = api.injectEndpoints({
  endpoints: (build) => ({
    /** Recherche pour la sélection d'un client : renvoie la page complète ({ data, meta }). */
    searchClients: build.query({
      query: (search) => ({ url: '/clients', params: { search, per_page: 10 } }),
      providesTags: ['Client'],
    }),

    getClientVehicles: build.query({
      query: (clientId) => ({ url: '/vehicles', params: { client_id: clientId, per_page: 100 } }),
      transformResponse: (body) => body.data,
      providesTags: ['Vehicle'],
    }),
  }),
});

export const { useSearchClientsQuery, useGetClientVehiclesQuery } = clientsApi;