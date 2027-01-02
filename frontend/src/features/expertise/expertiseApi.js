import { api } from '../../api';

const LIST_TAG = { type: 'Claim', id: 'LIST' };

const affected = (claimId) => [
  { type: 'Claim', id: Number(claimId) },
  LIST_TAG,
  { type: 'Assignment', id: Number(claimId) },
  { type: 'Report', id: Number(claimId) },
  { type: 'History', id: Number(claimId) },
  'Expert',
];

const invalidate = (_result, _error, { claimId }) => affected(claimId);

export const expertiseApi = api.injectEndpoints({
  endpoints: (build) => ({
    getAssignments: build.query({
      query: (claimId) => ({ url: `/claims/${claimId}/assignments` }),
      transformResponse: (body) => body.data,
      providesTags: (_result, _error, claimId) => [{ type: 'Assignment', id: Number(claimId) }],
    }),

    getReports: build.query({
      query: (claimId) => ({ url: `/claims/${claimId}/reports` }),
      transformResponse: (body) => body.data,
      providesTags: (_result, _error, claimId) => [{ type: 'Report', id: Number(claimId) }],
    }),

    assignExpert: build.mutation({
      query: ({ claimId, body }) => ({ url: `/claims/${claimId}/assignments`, method: 'POST', data: body }),
      transformResponse: (body) => body.data,
      invalidatesTags: invalidate,
    }),

    /** Le motif n'est envoyé que s'il est renseigné. */
    cancelAssignment: build.mutation({
      query: ({ assignmentId, reason }) => ({
        url: `/assignments/${assignmentId}/cancel`,
        method: 'POST',
        data: reason ? { reason } : undefined,
      }),
      invalidatesTags: invalidate,
    }),

    startExpertise: build.mutation({
      query: ({ assignmentId }) => ({ url: `/assignments/${assignmentId}/start`, method: 'POST' }),
      invalidatesTags: invalidate,
    }),

    createReport: build.mutation({
      query: ({ claimId, body }) => ({ url: `/claims/${claimId}/reports`, method: 'POST', data: body }),
      transformResponse: (body) => body.data,
      invalidatesTags: invalidate,
    }),

    updateReport: build.mutation({
      query: ({ reportId, body }) => ({ url: `/reports/${reportId}`, method: 'PUT', data: body }),
      transformResponse: (body) => body.data,
      invalidatesTags: invalidate,
    }),

    submitReport: build.mutation({
      query: ({ reportId }) => ({ url: `/reports/${reportId}/submit`, method: 'POST' }),
      invalidatesTags: invalidate,
    }),

    validateReport: build.mutation({
      query: ({ reportId }) => ({ url: `/reports/${reportId}/validate`, method: 'POST' }),
      invalidatesTags: invalidate,
    }),

    rejectReport: build.mutation({
      query: ({ reportId, reason }) => ({ url: `/reports/${reportId}/reject`, method: 'POST', data: { reason } }),
      invalidatesTags: invalidate,
    }),
  }),
});

export const {
  useGetAssignmentsQuery,
  useGetReportsQuery,
  useAssignExpertMutation,
  useCancelAssignmentMutation,
  useStartExpertiseMutation,
  useCreateReportMutation,
  useUpdateReportMutation,
  useSubmitReportMutation,
  useValidateReportMutation,
  useRejectReportMutation,
} = expertiseApi;