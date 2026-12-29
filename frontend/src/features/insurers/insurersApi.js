import { api } from '../../api';

export const insurersApi = api.injectEndpoints({
  endpoints: (build) => ({
    getInsurers: build.query({
      query: () => ({ url: '/insurers' }),
      transformResponse: (body) => body.data,
      keepUnusedDataFor: 600,
    }),
  }),
});

export const { useGetInsurersQuery } = insurersApi;