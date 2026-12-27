import { describe, expect, it } from 'vitest';
import { Route, Routes } from 'react-router-dom';
import { screen } from '@testing-library/react';
import { authState, guestState, renderWithProviders } from '../../test/utils';
import GuestOnly from './components/GuestOnly';
import RequireAuth from './components/RequireAuth';
import RequireRole from './components/RequireRole';
import { HANDLER_ROLES } from './roles';

function privateRoutes() {
  return (
    <Routes>
      <Route path="/login" element={<div>Page de connexion</div>} />
      <Route element={<RequireAuth />}>
        <Route element={<RequireRole roles={HANDLER_ROLES} />}>
          <Route path="/claims/create" element={<div>Déclaration</div>} />
        </Route>
      </Route>
    </Routes>
  );
}

describe('RequireAuth', () => {
  it('sends visitors without a session to the login page', () => {
    renderWithProviders(privateRoutes(), { preloadedState: guestState(), route: '/claims/create' });

    expect(screen.getByText('Page de connexion')).toBeInTheDocument();
  });

  it('shows a loader while the session is being checked', () => {
    renderWithProviders(privateRoutes(), {
      preloadedState: { auth: { user: null, status: 'loading', sessionExpired: false } },
      route: '/claims/create',
    });

    expect(screen.getByLabelText('Chargement')).toBeInTheDocument();
    expect(screen.queryByText('Page de connexion')).not.toBeInTheDocument();
  });
});

describe('RequireRole', () => {
  it.each(['admin', 'manager'])('lets a %s through', (role) => {
    renderWithProviders(privateRoutes(), { preloadedState: authState(role), route: '/claims/create' });

    expect(screen.getByText('Déclaration')).toBeInTheDocument();
  });

  it.each(['supervisor', 'expert'])('shows the forbidden page to a %s', (role) => {
    renderWithProviders(privateRoutes(), { preloadedState: authState(role), route: '/claims/create' });

    expect(screen.getByText('Accès refusé')).toBeInTheDocument();
    expect(screen.queryByText('Déclaration')).not.toBeInTheDocument();
  });
});

describe('GuestOnly', () => {
  function guestRoutes() {
    return (
      <Routes>
        <Route element={<GuestOnly />}>
          <Route path="/login" element={<div>Page de connexion</div>} />
        </Route>
        <Route path="/dashboard" element={<div>Tableau de bord</div>} />
        <Route path="/claims" element={<div>Mes missions</div>} />
      </Routes>
    );
  }

  it('shows the login page to visitors', () => {
    renderWithProviders(guestRoutes(), { preloadedState: guestState(), route: '/login' });

    expect(screen.getByText('Page de connexion')).toBeInTheDocument();
  });

  it('sends a logged-in manager to the dashboard and an expert to their missions', () => {
    renderWithProviders(guestRoutes(), { preloadedState: authState('manager'), route: '/login' });
    expect(screen.getByText('Tableau de bord')).toBeInTheDocument();
  });

  it('sends an expert to their missions', () => {
    renderWithProviders(guestRoutes(), { preloadedState: authState('expert'), route: '/login' });
    expect(screen.getByText('Mes missions')).toBeInTheDocument();
  });
});