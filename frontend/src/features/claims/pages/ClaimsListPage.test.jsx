import { beforeEach, describe, expect, it, vi } from 'vitest';
import { Route, Routes } from 'react-router-dom';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { apiClient } from '../../../api/client';
import { ApiError } from '../../../api/errors';
import { authState, renderWithProviders } from '../../../test/utils';
import ClaimsListPage from './ClaimsListPage';

vi.mock('../../../api/client', () => ({
  apiClient: vi.fn(),
  fetchCsrfCookie: vi.fn(),
  setUnauthorizedHandler: vi.fn(),
}));

const makeClaim = (overrides = {}) => ({
  id: 1,
  claim_number: 'CLM-2026-000001',
  status: 'under_analysis',
  status_label: "En cours d'analyse",
  client: { id: 1, client_number: 'CLI-000001', full_name: 'Camille Durand' },
  vehicle: { registration_number: 'AB-123-CD', brand: 'Renault', model: 'Clio' },
  manager: { id: 3, full_name: 'Marie Lefèvre' },
  declaration_date: '2026-12-02T09:15:00+00:00',
  incident_date: '2026-12-01T12:00:00+00:00',
  severity: 'medium',
  due_at: null,
  is_overdue: false,
  estimated_amount: '2500.50',
  ...overrides,
});

const pageOf = (claims, meta = {}) => ({
  data: claims,
  meta: { current_page: 1, last_page: 1, per_page: 15, total: claims.length, ...meta },
});

function mockApi(claimsResponse = pageOf([makeClaim()]), { failClaims = false } = {}) {
  apiClient.mockImplementation(async ({ url }) => {
    if (url === '/claims') {
      if (failClaims) throw new ApiError({ status: 500, message: 'Erreur serveur.' });

      return { data: claimsResponse };
    }
    if (url === '/insurers') return { data: { data: [{ id: 1, name: 'Mutuelle des Alpes', code: 'ALPES' }] } };
    if (url === '/experts') return { data: { data: [] } };

    throw new Error(`Requête inattendue : ${url}`);
  });
}

const claimsCalls = () => apiClient.mock.calls.map(([config]) => config).filter((config) => config.url === '/claims');

const renderPage = (role, route = '/claims') =>
  renderWithProviders(
    <Routes>
      <Route path="/claims" element={<ClaimsListPage />} />
    </Routes>,
    { preloadedState: authState(role), route },
  );

beforeEach(() => vi.resetAllMocks());

describe('ClaimsListPage', () => {
  it('lists the claims with their status, client, vehicle and overdue flag', async () => {
    mockApi(
      pageOf([
        makeClaim(),
        makeClaim({
          id: 2,
          claim_number: 'CLM-2026-000002',
          status: 'awaiting_expertise',
          vehicle: { registration_number: 'EF-456-GH', brand: 'Peugeot', model: '208' },
          due_at: '2026-12-10T10:00:00+00:00',
          is_overdue: true,
        }),
      ]),
    );
    renderPage('manager');

    expect(await screen.findByText('CLM-2026-000001')).toBeInTheDocument();
    expect(screen.getByText('CLM-2026-000002')).toBeInTheDocument();
    expect(screen.getByText("En cours d'analyse")).toBeInTheDocument();
    expect(screen.getByText("En attente d'expertise")).toBeInTheDocument();
    expect(screen.getByText('AB-123-CD')).toBeInTheDocument();
    expect(screen.getByText('En retard')).toBeInTheDocument();
    expect(screen.getByText('2 dossiers')).toBeInTheDocument();
  });

  it.each([
    ['admin', true],
    ['manager', true],
    ['supervisor', false],
    ['expert', false],
  ])('%s sees the declaration button: %s', async (role, visible) => {
    mockApi();
    renderPage(role);
    await screen.findByText('CLM-2026-000001');

    expect(Boolean(screen.queryByRole('link', { name: 'Déclarer un sinistre' }))).toBe(visible);
  });

  it('shows « Mes missions » to an expert and never calls the staff-only endpoints', async () => {
    mockApi();
    const user = userEvent.setup();
    renderPage('expert');
    await screen.findByText('CLM-2026-000001');

    expect(screen.getByRole('heading', { name: 'Mes missions' })).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: /filtres/i }));

    expect(screen.queryByRole('combobox', { name: 'Assureur' })).not.toBeInTheDocument();
    expect(apiClient.mock.calls.some(([config]) => ['/insurers', '/experts'].includes(config.url))).toBe(false);
  });

  it('offers the insurer filter to staff', async () => {
    mockApi();
    const user = userEvent.setup();
    renderPage('manager');
    await screen.findByText('CLM-2026-000001');

    await user.click(screen.getByRole('button', { name: /filtres/i }));

    expect(await screen.findByRole('combobox', { name: 'Assureur' })).toBeInTheDocument();
  });

  it('turns the address into API parameters', async () => {
    mockApi();
    renderPage('manager', '/claims?status=declared&status=under_analysis&overdue=1&sort=due_at&direction=asc&page=2');
    await screen.findByText('CLM-2026-000001');

    expect(claimsCalls()[0].params).toMatchObject({
      status: ['declared', 'under_analysis'],
      overdue: 1,
      sort: 'due_at',
      direction: 'asc',
      page: 2,
      per_page: 15,
    });
  });

  it('shows an empty state when nothing matches', async () => {
    mockApi(pageOf([]));
    renderPage('manager');

    expect(await screen.findByText('Aucun sinistre ne correspond à votre recherche.')).toBeInTheDocument();
  });

  it('shows the error and lets the user retry', async () => {
    mockApi(pageOf([]), { failClaims: true });
    const user = userEvent.setup();
    renderPage('manager');

    expect(await screen.findByText('Erreur serveur.')).toBeInTheDocument();
    const before = claimsCalls().length;

    await user.click(screen.getByRole('button', { name: 'Réessayer' }));

    await waitFor(() => expect(claimsCalls().length).toBeGreaterThan(before));
  });

  it('sorts when a column header is clicked', async () => {
    mockApi();
    const user = userEvent.setup();
    renderPage('manager');
    await screen.findByText('CLM-2026-000001');

    await user.click(screen.getByRole('button', { name: /n° dossier/i }));

    await waitFor(() => expect(claimsCalls().at(-1).params).toMatchObject({ sort: 'claim_number', direction: 'asc' }));
  });

  it('goes to the next page', async () => {
    mockApi(pageOf([makeClaim()], { total: 40, last_page: 3 }));
    const user = userEvent.setup();
    renderPage('manager');
    await screen.findByText('CLM-2026-000001');

    await user.click(screen.getByRole('button', { name: 'Page suivante' }));

    await waitFor(() => expect(claimsCalls().at(-1).params.page).toBe(2));
  });

  it('searches after a pause in typing', async () => {
    mockApi();
    const user = userEvent.setup();
    renderPage('manager');
    await screen.findByText('CLM-2026-000001');

    await user.type(screen.getByRole('textbox', { name: /rechercher un sinistre/i }), 'dupont');

    await waitFor(() => expect(claimsCalls().at(-1).params.search).toBe('dupont'));
    // Un seul appel de recherche, pas un par touche
    expect(claimsCalls().filter((config) => config.params.search).length).toBe(1);
  });
});