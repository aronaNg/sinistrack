import { beforeEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ApiError } from '../../../api/errors';
import { authApi } from '../../../api/auth';
import { guestState, renderWithProviders, userFor } from '../../../test/utils';
import LoginPage from './LoginPage';

vi.mock('../../../api/auth', () => ({
  authApi: { login: vi.fn(), me: vi.fn(), logout: vi.fn() },
}));

beforeEach(() => vi.resetAllMocks());

const fillAndSubmit = async (user, email, password) => {
  if (email) await user.type(screen.getByLabelText('Adresse email'), email);
  if (password) await user.type(screen.getByLabelText(/^mot de passe$/i), password);
  await user.click(screen.getByRole('button', { name: 'Se connecter' }));
};

describe('LoginPage', () => {
  it('validates the form before calling the API', async () => {
    const user = userEvent.setup();
    renderWithProviders(<LoginPage />, { preloadedState: guestState() });

    await fillAndSubmit(user);

    expect(await screen.findByText("L'adresse email est obligatoire.")).toBeInTheDocument();
    expect(screen.getByText('Le mot de passe est obligatoire.')).toBeInTheDocument();
    expect(authApi.login).not.toHaveBeenCalled();
  });

  it('refuses a malformed email', async () => {
    const user = userEvent.setup();
    renderWithProviders(<LoginPage />, { preloadedState: guestState() });

    await fillAndSubmit(user, 'pas-un-email', 'secret');

    expect(await screen.findByText('Adresse email invalide.')).toBeInTheDocument();
    expect(authApi.login).not.toHaveBeenCalled();
  });

  it('submits the credentials and stores the user', async () => {
    authApi.login.mockResolvedValue(userFor('manager'));
    const user = userEvent.setup();
    const { store } = renderWithProviders(<LoginPage />, { preloadedState: guestState() });

    await fillAndSubmit(user, 'marie@example.test', 'secret');

    await waitFor(() => expect(store.getState().auth.status).toBe('authenticated'));
    expect(authApi.login).toHaveBeenCalledWith({ email: 'marie@example.test', password: 'secret' });
  });

  it('shows the server message when the credentials are wrong', async () => {
    authApi.login.mockRejectedValue(new ApiError({ status: 422, message: 'Identifiants incorrects.' }));
    const user = userEvent.setup();
    renderWithProviders(<LoginPage />, { preloadedState: guestState() });

    await fillAndSubmit(user, 'marie@example.test', 'mauvais');

    expect(await screen.findByText('Identifiants incorrects.')).toBeInTheDocument();
  });

  it('tells the user when their session has expired', () => {
    renderWithProviders(<LoginPage />, { preloadedState: guestState({ sessionExpired: true }) });

    expect(screen.getByText('Votre session a expiré. Reconnectez-vous.')).toBeInTheDocument();
  });
});