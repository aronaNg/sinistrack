import { api } from '../../api';

export const documentsApi = api.injectEndpoints({
  endpoints: (build) => ({
    getDocuments: build.query({
      query: (claimId) => ({ url: `/claims/${claimId}/documents` }),
      transformResponse: (body) => body.data,
      providesTags: (_result, _error, claimId) => [{ type: 'Document', id: Number(claimId) }],
    }),

    deleteDocument: build.mutation({
      query: ({ id }) => ({ url: `/documents/${id}`, method: 'DELETE' }),
      invalidatesTags: (_result, _error, { claimId }) => [{ type: 'Document', id: Number(claimId) }],
    }),
  }),
});

export const { useGetDocumentsQuery, useDeleteDocumentMutation } = documentsApi;