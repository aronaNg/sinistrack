import { createApi } from '@reduxjs/toolkit/query/react';
import { axiosBaseQuery } from './baseQuery';

/** API de base : chaque fonctionnalité y injecte ses endpoints (`api.injectEndpoints`). */
export const api = createApi({
  reducerPath: 'api',
  baseQuery: axiosBaseQuery(),
  tagTypes: ['Notification', 'Claim', 'Client', 'Vehicle', 'Expert', 'User', 'Report', 'Assignment', 'Document', 'History', 'Note'],
  endpoints: () => ({}),
});