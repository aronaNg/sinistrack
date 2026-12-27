import { configureStore } from '@reduxjs/toolkit';
import { api } from '../api';
import { setUnauthorizedHandler } from '../api/client';
import authReducer, { sessionExpired } from '../features/auth/authSlice';
import uiReducer from '../features/ui/uiSlice';

/** Fabrique un store : l'application en utilise un, les tests en créent un par scénario. */
export function setupStore(preloadedState) {
  return configureStore({
    reducer: {
      auth: authReducer,
      ui: uiReducer,
      [api.reducerPath]: api.reducer,
    },
    middleware: (getDefaultMiddleware) => getDefaultMiddleware().concat(api.middleware),
    preloadedState,
  });
}

export const store = setupStore();

/** Une réponse 401 en cours de session vide l'état et le cache, puis les routes renvoient vers la connexion. */
export function bindUnauthorizedHandler(targetStore) {
  setUnauthorizedHandler(() => {
    targetStore.dispatch(sessionExpired());
    targetStore.dispatch(api.util.resetApiState());
  });
}