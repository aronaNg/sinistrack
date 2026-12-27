import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '../../api/errors';
import { authApi } from '../../api/auth';
import { setupStore } from '../../app/store';
import { authState } from '../../test/utils';
import { fetchCurrentUser, login, logout, sessionExpired } from './authSlice';

vi.mock('../../api/auth', () => ({
  authApi: { me: vi.fn(), login: vi.fn(), logout: vi.fn() },
}));

const manager = { id: 3, first_name: 'Marie', last_name: 'Lefèvre', full_name: 'Marie Lefèvre', role: 'manager' };

beforeEach(() => vi.resetAllMocks());

describe('authSlice', () => {
  it('starts idle with nobody logged in', () => {
    expect(setupStore().getState().auth).toEqual({ user: null, status: 'idle', sessionExpired: false });
  });

  it('authenticates the user when a session already exists', async () => {
    authApi.me.mockResolvedValue(manager);
    const store = setupStore();

    await store.dispatch(fetchCurrentUser());

    expect(store.getState().auth).toMatchObject({ status: 'authenticated', user: manager });
  });

  it('marks the user as unauthenticated when there is no session', async () => {
    authApi.me.mockRejectedValue(new ApiError({ status: 401, message: 'Non authentifié.' }));
    const store = setupStore();

    await store.dispatch(fetchCurrentUser());

    expect(store.getState().auth).toMatchObject({ status: 'unauthenticated', user: null });
  });

  it('stores the user after a successful login and clears the expiry notice', async () => {
    authApi.login.mockResolvedValue(manager);
    const store = setupStore({ auth: { user: null, status: 'unauthenticated', sessionExpired: true } });

    await store.dispatch(login({ email: 'marie@example.test', password: 'x' })).unwrap();

    expect(store.getState().auth).toMatchObject({ status: 'authenticated', user: manager, sessionExpired: false });
  });

  it('rejects a failed login with a serializable error and stays logged out', async () => {
    authApi.login.mockRejectedValue(new ApiError({ status: 422, message: 'Identifiants incorrects.' }));
    const store = setupStore({ auth: { user: null, status: 'unauthenticated', sessionExpired: false } });

    await expect(store.dispatch(login({ email: 'a@b.test', password: 'x' })).unwrap()).rejects.toMatchObject({
      status: 422,
      message: 'Identifiants incorrects.',
    });
    expect(store.getState().auth.status).toBe('unauthenticated');
  });

  it('logs out even when the server session is already gone', async () => {
    authApi.logout.mockRejectedValue(new ApiError({ status: 401 }));
    const store = setupStore(authState('manager'));

    await store.dispatch(logout());

    expect(store.getState().auth).toMatchObject({ user: null, status: 'unauthenticated' });
  });

  it('flags an expired session', () => {
    const store = setupStore(authState('manager'));

    store.dispatch(sessionExpired());

    expect(store.getState().auth).toMatchObject({ user: null, status: 'unauthenticated', sessionExpired: true });
  });
});