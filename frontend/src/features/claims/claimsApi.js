import { api } from '../../api';

const LIST_TAG = { type: 'Claim', id: 'LIST' };
const claimTag = (id) => ({ type: 'Claim', id: Number(id) });

export const claimsApi = api.injectEndpoints({
  endpoints: (build) => ({
    /** Renvoie la page complète ({ data, links, meta }) : la pagination en a besoin. */
    getClaims: build.query({
      query: (params) => ({ url: '/claims', params }),
      providesTags: (result) =>
        result ? [...result.data.map(({ id }) => claimTag(id)), LIST_TAG] : [LIST_TAG],
    }),

    getClaim: build.query({
      query: (id) => ({ url: `/claims/${id}` }),
      transformResponse: (body) => body.data,
      providesTags: (_result, _error, id) => [claimTag(id)],
    }),

    createClaim: build.mutation({
      query: (body) => ({ url: '/claims', method: 'POST', data: body }),
      transformResponse: (body) => body.data,
      invalidatesTags: [LIST_TAG],
    }),

    updateClaim: build.mutation({
      query: ({ id, ...body }) => ({ url: `/claims/${id}`, method: 'PUT', data: body }),
      transformResponse: (body) => body.data,
      invalidatesTags: (_result, _error, { id }) => [claimTag(id), LIST_TAG],
    }),

    /** Le motif n'est envoyé que s'il est renseigné (obligatoire côté serveur pour une annulation). */
    changeClaimStatus: build.mutation({
      query: ({ id, status, reason }) => ({
        url: `/claims/${id}/status`,
        method: 'PATCH',
        data: { status, ...(reason ? { reason } : {}) },
      }),
      invalidatesTags: (_result, _error, { id }) => [claimTag(id), LIST_TAG, { type: 'History', id: Number(id) }],
    }),

    changeClaimManager: build.mutation({
      query: ({ id, manager_id }) => ({ url: `/claims/${id}/manager`, method: 'PATCH', data: { manager_id } }),
      invalidatesTags: (_result, _error, { id }) => [claimTag(id), LIST_TAG],
    }),

    archiveClaim: build.mutation({
      query: (id) => ({ url: `/claims/${id}/archive`, method: 'POST' }),
      invalidatesTags: (_result, _error, id) => [claimTag(id), LIST_TAG],
    }),

    unarchiveClaim: build.mutation({
      query: (id) => ({ url: `/claims/${id}/archive`, method: 'DELETE' }),
      invalidatesTags: (_result, _error, id) => [claimTag(id), LIST_TAG],
    }),

    getClaimHistory: build.query({
      query: (id) => ({ url: `/claims/${id}/history` }),
      transformResponse: (body) => body.data,
      providesTags: (_result, _error, id) => [{ type: 'History', id: Number(id) }],
    }),

    getClaimNotes: build.query({
      query: (id) => ({ url: `/claims/${id}/notes` }),
      transformResponse: (body) => body.data,
      providesTags: (_result, _error, id) => [{ type: 'Note', id: Number(id) }],
    }),

    addClaimNote: build.mutation({
      query: ({ id, content, is_internal }) => ({
        url: `/claims/${id}/notes`,
        method: 'POST',
        data: { content, is_internal },
      }),
      invalidatesTags: (_result, _error, { id }) => [{ type: 'Note', id: Number(id) }],
    }),
  }),
});

export const {
  useGetClaimsQuery,
  useGetClaimQuery,
  useCreateClaimMutation,
  useUpdateClaimMutation,
  useChangeClaimStatusMutation,
  useChangeClaimManagerMutation,
  useArchiveClaimMutation,
  useUnarchiveClaimMutation,
  useGetClaimHistoryQuery,
  useGetClaimNotesQuery,
  useAddClaimNoteMutation,
} = claimsApi;