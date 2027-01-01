import { beforeEach, describe, expect, it, vi } from 'vitest';
import { Route, Routes } from 'react-router-dom';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { apiClient } from '../../../api/client';
import { ApiError } from '../../../api/errors';
import { authState, renderWithProviders } from '../../../test/utils';
import ClaimDetailPage from './ClaimDetailPage';

vi.mock('../../../api/client', () => ({
  apiClient: vi.fn(),
  fetchCsrfCookie: vi.fn(),
  setUnauthorizedHandler: vi.fn(),
}));

const makeClaim = (overrides = {}) => ({
  id: 31,
  claim_number: 'CLM-2026-000031',
  status: 'under_analysis',
  status_label: "En cours d'analyse",
  available_transitions: [
    { status: 'awaiting_expertise', label: "En attente d'expertise" },
    { status: 'cancelled', label: 'Annulé' },
  ],
  insurer: { id: 1, name: 'Mutuelle des Alpes', code: 'ALPES' },
  client: { id: 12, client_number: 'CLI-000012', full_name: 'Camille Durand', phone: '06 12 34 56 78' },
  vehicle: { id: 8, registration_number: 'AB-123-CD', brand: 'Renault', model: 'Clio', year: 2019 },
  manager: { id: 3, full_name: 'Marie Lefèvre' },
  policy_number: 'POL-2026-77',
  incident_date: '2026-12-01T14:30:00+00:00',
  declaration_date: '2026-12-02T09:15:00+00:00',
  incident_location: 'Belfort',
  incident_type: 'collision',
  severity: 'medium',
  description: 'Collision entre deux véhicules.',
  estimated_amount: '2500.50',
  due_at: null,
  is_overdue: false,
  closed_at: null,
  archived_at: null,
  ...overrides,
});

const client = {
  id: 12,
  email: 'camille.durand@example.test',
  phone: '06 12 34 56 78',
  address: '12 rue des Lilas',
  postal_code: '25200',
  city: 'Montbéliard',
  vehicles: [{ id: 8, registration_number: 'AB-123-CD', vin: 'VF1RJA00123456789', mileage: 84500, year: 2019 }],
};

const history = [
  {
    id: 1,
    previous_status: null,
    new_status: { value: 'declared', label: 'Déclaré' },
    reason: null,
    author: { id: 3, full_name: 'Marie Lefèvre' },
    created_at: '2026-12-02T09:15:00+00:00',
  },
  {
    id: 2,
    previous_status: { value: 'declared', label: 'Déclaré' },
    new_status: { value: 'under_analysis', label: "En cours d'analyse" },
    reason: 'Pièces reçues.',
    author: { id: 3, full_name: 'Marie Lefèvre' },
    created_at: '2026-12-03T10:00:00+00:00',
  },
];

const notes = [
  {
    id: 1,
    content: 'Pièces justificatives manquantes.',
    is_internal: true,
    author: { id: 3, full_name: 'Marie Lefèvre', role: 'manager' },
    created_at: '2026-12-02T10:05:00+00:00',
  },
];

function mockApi({ claim = makeClaim(), notFound = false } = {}) {
  apiClient.mockImplementation(async ({ url, method = 'GET' }) => {
    if (url === '/claims/31' && notFound) throw new ApiError({ status: 404, message: 'Introuvable.' });
    if (url === '/claims/31') return { data: { data: claim } };
    if (url === '/claims/31/history') return { data: { data: history } };
    if (url === '/claims/31/notes') return { data: { data: method === 'GET' ? notes : {} } };
    if (url === '/clients/12') return { data: { data: client } };
    if (['/claims/31/assignments', '/claims/31/reports', '/claims/31/documents'].includes(url)) {
      return { data: { data: [] } };
    }
    throw new Error(`Requête inattendue : ${method} ${url}`);
  });
}

const calledUrls = () => apiClient.mock.calls.map(([config]) => config.url);

const renderPage = (role, route = '/claims/31') =>
  renderWithProviders(
    <Routes>
      <Route path="/claims/:id" element={<ClaimDetailPage />} />
    </Routes>,
    { preloadedState: authState(role), route },
  );

beforeEach(() => vi.resetAllMocks());

describe('ClaimDetailPage', () => {
  it('shows the header and the general information', async () => {
    mockApi();
    renderPage('manager');

    expect(await screen.findByRole('heading', { name: 'CLM-2026-000031' })).toBeInTheDocument();
    expect(screen.getByText('Mutuelle des Alpes (ALPES)')).toBeInTheDocument();
    expect(screen.getByText('Belfort')).toBeInTheDocument();
    expect(screen.getByText('Collision entre deux véhicules.')).toBeInTheDocument();
    expect(screen.getByText('POL-2026-77')).toBeInTheDocument();
  });

  it('warns when the claim is overdue', async () => {
    mockApi({ claim: makeClaim({ is_overdue: true, due_at: '2026-12-10T10:00:00+00:00' }) });
    renderPage('manager');

    expect(await screen.findByText(/Ce dossier est en retard/)).toBeInTheDocument();
  });

  it('explains when the claim does not exist', async () => {
    mockApi({ notFound: true });
    renderPage('manager');

    expect(await screen.findByText('Ce sinistre est introuvable.')).toBeInTheDocument();
  });

  it('gives the manager the edit link and the transitions of the backend', async () => {
    mockApi();
    renderPage('manager');
    await screen.findByRole('heading', { name: 'CLM-2026-000031' });

    expect(screen.getByRole('link', { name: 'Modifier' })).toHaveAttribute('href', '/claims/31/edit');
    expect(screen.getByRole('button', { name: /passer en/i })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Annuler le dossier' })).toBeInTheDocument();
  });

  it.each(['supervisor', 'expert'])('gives no action to a %s', async (role) => {
    mockApi({ claim: makeClaim({ available_transitions: [] }) });
    renderPage(role);
    await screen.findByRole('heading', { name: 'CLM-2026-000031' });

    expect(screen.queryByRole('link', { name: 'Modifier' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /passer en|annuler le dossier|archiver/i })).not.toBeInTheDocument();
  });

  it('offers the archive of a closed claim to the manager', async () => {
    mockApi({ claim: makeClaim({ status: 'closed', available_transitions: [] }) });
    renderPage('manager');
    await screen.findByRole('heading', { name: 'CLM-2026-000031' });

    expect(screen.getByRole('button', { name: 'Archiver' })).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Modifier' })).not.toBeInTheDocument();
  });

  it('only lets the administrator change the manager', async () => {
    mockApi();
    const { unmount } = renderPage('admin');

    expect(await screen.findByRole('button', { name: 'Changer' })).toBeInTheDocument();
    unmount();

    renderPage('manager');
    await screen.findByRole('heading', { name: 'CLM-2026-000031' });
    expect(screen.queryByRole('button', { name: 'Changer' })).not.toBeInTheDocument();
  });
});

describe('Véhicule et assuré', () => {
  it('shows the full details to staff, taken from the client record', async () => {
    mockApi();
    renderPage('manager', '/claims/31?tab=parties');

    expect(await screen.findByText('VF1RJA00123456789')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'camille.durand@example.test' })).toBeInTheDocument();
    expect(screen.getByText('12 rue des Lilas, 25200 Montbéliard')).toBeInTheDocument();
    expect(screen.getByText(/84\s500\skm/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Voir la fiche client' })).toHaveAttribute('href', '/clients/12');
  });

  it('gives an expert the essentials without calling the client endpoint', async () => {
    mockApi();
    renderPage('expert', '/claims/31?tab=parties');

    expect(await screen.findByText('Camille Durand')).toBeInTheDocument();
    expect(screen.getByText('AB-123-CD')).toBeInTheDocument();
    expect(screen.getByText('Renault Clio')).toBeInTheDocument();
    expect(calledUrls()).not.toContain('/clients/12');
    expect(screen.queryByText('Voir la fiche client')).not.toBeInTheDocument();
  });
});

describe('Historique et commentaires', () => {
  it('opens a tab from the address and switches tabs with a click', async () => {
    mockApi();
    const user = userEvent.setup();
    renderPage('manager', '/claims/31?tab=history');

    expect(await screen.findByText('Déclaration du dossier')).toBeInTheDocument();
    expect(screen.getByText(/Pièces reçues\./)).toBeInTheDocument();

    await user.click(screen.getByRole('tab', { name: 'Informations générales' }));

    expect(await screen.findByText('Belfort')).toBeInTheDocument();
    expect(screen.queryByText('Déclaration du dossier')).not.toBeInTheDocument();
  });

  it('shows the internal notes to staff with their flag', async () => {
    mockApi();
    renderPage('supervisor', '/claims/31?tab=history');

    expect(await screen.findByText('Pièces justificatives manquantes.')).toBeInTheDocument();
    expect(screen.getByText('Interne')).toBeInTheDocument();
    // Le superviseur lit sans pouvoir écrire
    expect(screen.queryByRole('textbox', { name: /nouveau commentaire/i })).not.toBeInTheDocument();
  });

  it('lets a manager publish an internal note by default', async () => {
    mockApi();
    const user = userEvent.setup();
    renderPage('manager', '/claims/31?tab=history');

    await user.type(await screen.findByRole('textbox', { name: /nouveau commentaire/i }), 'Dossier vérifié.');
    expect(screen.getByRole('switch', { name: /note interne/i })).toBeChecked();
    await user.click(screen.getByRole('button', { name: 'Publier' }));

    await waitFor(() =>
      expect(apiClient).toHaveBeenCalledWith(
        expect.objectContaining({
          url: '/claims/31/notes',
          method: 'POST',
          data: { content: 'Dossier vérifié.', is_internal: true },
        }),
      ),
    );
  });

  it('refuses an empty comment before calling the server', async () => {
    mockApi();
    const user = userEvent.setup();
    renderPage('manager', '/claims/31?tab=history');

    await user.click(await screen.findByRole('button', { name: 'Publier' }));

    expect(await screen.findByText('Le commentaire est vide.')).toBeInTheDocument();
    expect(apiClient.mock.calls.some(([config]) => config.method === 'POST')).toBe(false);
  });

  it('hides the status history and the internal switch from an expert, and never calls the history endpoint', async () => {
    mockApi();
    const user = userEvent.setup();
    renderPage('expert', '/claims/31?tab=history');

    await user.type(await screen.findByRole('textbox', { name: /nouveau commentaire/i }), 'Photos déposées.');

    expect(screen.queryByText('Historique des statuts')).not.toBeInTheDocument();
    expect(screen.queryByRole('switch')).not.toBeInTheDocument();
    expect(calledUrls()).not.toContain('/claims/31/history');

    await user.click(screen.getByRole('button', { name: 'Publier' }));

    await waitFor(() =>
      expect(apiClient).toHaveBeenCalledWith(
        expect.objectContaining({ method: 'POST', data: { content: 'Photos déposées.', is_internal: false } }),
      ),
    );
  });

  it('opens the expertise and documents tabs', async () => {
    mockApi();
    const user = userEvent.setup();
    renderPage('manager');
    await screen.findByRole('heading', { name: 'CLM-2026-000031' });

    await user.click(screen.getByRole('tab', { name: 'Documents' }));
    expect(await screen.findByText('Aucun document pour le moment.')).toBeInTheDocument();

    await user.click(screen.getByRole('tab', { name: 'Expertises et rapports' }));
    expect(await screen.findByText('Aucune affectation pour le moment.')).toBeInTheDocument();
    expect(screen.getByText('Aucun rapport pour le moment.')).toBeInTheDocument();
  });
});