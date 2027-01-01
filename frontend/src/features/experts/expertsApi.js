import { api } from '../../api';

export const expertsApi = api.injectEndpoints({
  endpoints: (build) => ({
    getExperts: build.query({
      query: () => ({ url: '/experts', params: { per_page: 100, sort: 'last_name' } }),
      transformResponse: (body) => body.data,
      providesTags: ['Expert'],
    }),

    /** Experts proposés à l'affectation (le backend vérifie à nouveau disponibilité et compte actif). */
    getAvailableExperts: build.query({
      query: () => ({ url: '/experts', params: { per_page: 100, sort: 'last_name', is_available: 1 } }),
      transformResponse: (body) => body.data,
      providesTags: ['Expert'],
    }),
  }),
});

export const { useGetExpertsQuery, useGetAvailableExpertsQuery } = expertsApi;