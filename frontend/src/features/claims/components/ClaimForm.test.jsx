import { beforeEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { apiClient } from '../../../api/client';
import { authState, renderWithProviders } from '../../../test/utils';
import ClaimForm from './ClaimForm';

vi.mock('../../../api/client', () => ({
  apiClient: vi.fn(),
  fetchCsrfCookie: vi.fn(),
  setUnauthorizedHandler: vi.fn(),
}));

const claim = {
  id: 31,
  claim_number: 'CLM-2026-000031',
  client: { id: 12, client_number: 'CLI-000012', full_name: 'Camille Durand' },
  vehicle: { id: 8, registration_number: 'AB-123-CD', brand: 'Renault', model: 'Clio', year: 2019 },
  insurer: { id: 1, name: 'Mutuelle des Alpes', code: 'ALPES' },
  policy_number: null,
  incident_date: '2026-12-01T14:30:00+00:00',
  incident_location: 'Belfort',
  incident_type: 'collision',
  severity: 'medium',
  description: 'Collision entre deux véhicules.',
  estimated_amount: '2500.50',
  due_at: null,
};

beforeEach(() => {
  vi.resetAllMocks();
  apiClient.mockImplementation(async ({ url }) => {
    if (url === '/insurers') {
      return { data: { data: [{ id: 1, name: 'Mutuelle des Alpes', code: 'ALPES' }, { id: 2, name: 'Auto Sécurité', code: 'AUTOSEC' }] } };
    }

    throw new Error(`Requête inattendue : ${url}`);
  });
});

const renderForm = (props) =>
  renderWithProviders(<ClaimForm submitLabel="Enregistrer" {...props} />, { preloadedState: authState('manager') });

describe('ClaimForm (edit)', () => {
  it('shows the client and the vehicle as read-only information', () => {
    renderForm({ mode: 'edit', claim, onSubmit: vi.fn() });

    expect(screen.getByText(/Camille Durand — CLI-000012/)).toBeInTheDocument();
    expect(screen.getByText(/AB-123-CD — Renault Clio/)).toBeInTheDocument();
    expect(screen.queryByRole('combobox', { name: /client/i })).not.toBeInTheDocument();
  });

  it('submits the modified claim without the client and the vehicle', async () => {
    const onSubmit = vi.fn().mockResolvedValue(undefined);
    const user = userEvent.setup();
    renderForm({ mode: 'edit', claim, onSubmit });

    const location = screen.getByLabelText(/lieu du sinistre/i);
    await user.clear(location);
    await user.type(location, 'Sochaux');
    await user.click(screen.getByRole('button', { name: 'Enregistrer' }));

    await waitFor(() => expect(onSubmit).toHaveBeenCalledTimes(1));
    const payload = onSubmit.mock.calls[0][0];

    expect(payload).toMatchObject({
      insurer_id: 1,
      policy_number: null,
      incident_date: '2026-12-01T14:30:00.000Z',
      incident_location: 'Sochaux',
      incident_type: 'collision',
      severity: 'medium',
      estimated_amount: '2500.50',
      due_at: null,
    });
    expect(payload).not.toHaveProperty('client_id');
    expect(payload).not.toHaveProperty('vehicle_id');
  });

  it('shows the server validation errors under their fields', async () => {
    const onSubmit = vi.fn().mockRejectedValue({
      status: 422,
      message: 'Invalide.',
      errors: { incident_location: ["Le lieu n'est pas valide."] },
    });
    const user = userEvent.setup();
    renderForm({ mode: 'edit', claim, onSubmit });

    await user.click(screen.getByRole('button', { name: 'Enregistrer' }));

    expect(await screen.findByText("Le lieu n'est pas valide.")).toBeInTheDocument();
    expect(screen.getByText('Corrigez les champs signalés.')).toBeInTheDocument();
  });

  it('shows a general error when the server refuses without field errors', async () => {
    const onSubmit = vi.fn().mockRejectedValue({
      status: 409,
      message: 'Un dossier clôturé ou annulé ne peut plus être modifié.',
      errors: {},
    });
    const user = userEvent.setup();
    renderForm({ mode: 'edit', claim, onSubmit });

    await user.click(screen.getByRole('button', { name: 'Enregistrer' }));

    expect(await screen.findByText('Un dossier clôturé ou annulé ne peut plus être modifié.')).toBeInTheDocument();
  });
});

describe('ClaimForm (create)', () => {
  it('validates the required fields before calling the server', async () => {
    const onSubmit = vi.fn();
    const user = userEvent.setup();
    renderForm({ mode: 'create', onSubmit });

    await user.click(screen.getByRole('button', { name: 'Enregistrer' }));

    expect(await screen.findByText('Sélectionnez un client.')).toBeInTheDocument();
    expect(screen.getByText('Sélectionnez un assureur.')).toBeInTheDocument();
    expect(screen.getByText('La description est obligatoire.')).toBeInTheDocument();
    expect(onSubmit).not.toHaveBeenCalled();
  });

  it('keeps the vehicle disabled until a client is chosen', () => {
    renderForm({ mode: 'create', onSubmit: vi.fn() });

    expect(screen.getByRole('combobox', { name: /véhicule/i })).toHaveAttribute('aria-disabled', 'true');
  });
});