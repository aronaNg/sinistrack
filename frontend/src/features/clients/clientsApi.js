import { api } from '../../api';

export const clientsApi = api.injectEndpoints({
  endpoints: (build) => ({
    /** Recherche pour la sélection d'un client : renvoie la page complète ({ data, meta }). */
    searchClients: build.query({
      query: (search) => ({ url: '/clients', params: { search, per_page: 10 } }),
      providesTags: ['Client'],
    }),

    /** Fiche complète d'un client, avec la liste de ses véhicules. */
    getClient: build.query({
      query: (id) => ({ url: `/clients/${id}` }),
      transformResponse: (body) => body.data,
      providesTags: (_result, _error, id) => [{ type: 'Client', id: Number(id) }],
    }),

    getClientVehicles: build.query({
      query: (clientId) => ({ url: '/vehicles', params: { client_id: clientId, per_page: 100 } }),
      transformResponse: (body) => body.data,
      providesTags: ['Vehicle'],
    }),
  }),
});

export const { useSearchClientsQuery, useGetClientQuery, useGetClientVehiclesQuery } = clientsApi;