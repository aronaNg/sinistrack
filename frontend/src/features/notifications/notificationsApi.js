import { api } from '../../api';

export const notificationsApi = api.injectEndpoints({
  endpoints: (build) => ({
    getUnreadCount: build.query({
      query: () => ({ url: '/notifications', params: { unread: 1, per_page: 1 } }),
      transformResponse: (body) => body.unread_count,
      providesTags: ['Notification'],
    }),
  }),
});

export const { useGetUnreadCountQuery } = notificationsApi;