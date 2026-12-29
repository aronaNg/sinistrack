import { api } from '../../api';

const LIST_TAG = { type: 'Claim', id: 'LIST' };

export const claimsApi = api.injectEndpoints({
  endpoints: (build) => ({
    /** Renvoie la page complète ({ data, links, meta }) : la pagination en a besoin. */
    getClaims: build.query({
      query: (params) => ({ url: '/claims', params }),
      providesTags: (result) =>
        result ? [...result.data.map(({ id }) => ({ type: 'Claim', id })), LIST_TAG] : [LIST_TAG],
    }),

    getClaim: build.query({
      query: (id) => ({ url: `/claims/${id}` }),
      transformResponse: (body) => body.data,
      providesTags: (_result, _error, id) => [{ type: 'Claim', id: Number(id) }],
    }),

    createClaim: build.mutation({
      query: (body) => ({ url: '/claims', method: 'POST', data: body }),
      transformResponse: (body) => body.data,
      invalidatesTags: [LIST_TAG],
    }),

    updateClaim: build.mutation({
      query: ({ id, ...body }) => ({ url: `/claims/${id}`, method: 'PUT', data: body }),
      transformResponse: (body) => body.data,
      invalidatesTags: (_result, _error, { id }) => [{ type: 'Claim', id: Number(id) }, LIST_TAG],
    }),
  }),
});

export const { useGetClaimsQuery, useGetClaimQuery, useCreateClaimMutation, useUpdateClaimMutation } = claimsApi;