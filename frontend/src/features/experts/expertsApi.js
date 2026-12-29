import { api } from '../../api';

export const expertsApi = api.injectEndpoints({
  endpoints: (build) => ({
    getExperts: build.query({
      query: () => ({ url: '/experts', params: { per_page: 100, sort: 'last_name' } }),
      transformResponse: (body) => body.data,
      providesTags: ['Expert'],
    }),
  }),
});

export const { useGetExpertsQuery } = expertsApi;