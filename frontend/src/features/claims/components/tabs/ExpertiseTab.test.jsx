import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { apiClient } from '../../../../api/client';
import { renderWithProviders, userFor } from '../../../../test/utils';
import ExpertiseTab from './ExpertiseTab';

vi.mock('../../../../api/client', () => ({
  apiClient: vi.fn(),
  fetchCsrfCookie: vi.fn(),
  setUnauthorizedHandler: vi.fn(),
}));

const stateFor = (role, expertId) => ({
  auth: {
    user: { ...userFor(role), ...(expertId ? { expert: { id: expertId } } : {}) },
    status: 'authenticated',
    sessionExpired: false,
  },
});

const makeClaim = (status, overrides = {}) => ({ id: 31, claim_number: 'CLM-2026-000031', status, ...overrides });

const makeAssignment = (overrides = {}) => ({
  id: 9,
  claim_id: 31,
  status: 'planned',
  assigned_at: '2026-12-03T08:00:00+00:00',
  scheduled_at: '2026-12-05T14:00:00+00:00',
  notes: 'Véhicule au garage de Belfort.',
  expert: { id: 2, registration_number: 'EXP-123456', specialization: 'Carrosserie', full_name: 'Camille Durand' },
  assigned_by: { id: 3, full_name: 'Marie Lefèvre' },
  ...overrides,
});

const makeReport = (overrides = {}) => ({
  id: 5,
  claim_id: 31,
  assignment_id: 9,
  status: 'draft',
  findings: 'Choc avant gauche, longeron déformé.',
  damage_description: 'Aile, pare-chocs et phare à remplacer.',
  repair_estimate: '3200.50',
  repair_duration_days: 6,
  recommendations: null,
  rejection_reason: null,
  submitted_at: null,
  validated_at: null,
  expert: { id: 2, full_name: 'Camille Durand' },
  validated_by: null,
  created_at: '2026-12-06T15:00:00+00:00',
  ...overrides,
});

const experts = [
  {
    id: 2,
    registration_number: 'EXP-123456',
    specialization: 'Carrosserie',
    is_available: true,
    user: { id: 4, full_name: 'Camille Durand', is_active: true },
    active_assignments_count: 1,
  },
  {
    id: 3,
    registration_number: 'EXP-654321',
    specialization: 'Mécanique',
    is_available: true,
    user: { id: 5, full_name: 'Paul Martin', is_active: true },
    active_assignments_count: 0,
  },
];

function mockApi({ assignments = [], reports = [] } = {}) {
  apiClient.mockImplementation(async ({ url, method = 'GET' }) => {
    if (method === 'GET' && url === '/claims/31/assignments') return { data: { data: assignments } };
    if (method === 'GET' && url === '/claims/31/reports') return { data: { data: reports } };
    if (method === 'GET' && url === '/experts') return { data: { data: experts } };

    // Toute mutation réussit ; un rapport créé reçoit l'identifiant 99
    return { data: { data: { id: 99 } } };
  });
}

const calls = (method, url) =>
  apiClient.mock.calls.map(([config]) => config).filter((config) => config.method === method && config.url === url);

const renderTab = (claim, role = 'manager', expertId) =>
  renderWithProviders(<ExpertiseTab claim={claim} />, { preloadedState: stateFor(role, expertId) });

beforeEach(() => vi.resetAllMocks());

describe('Assignments', () => {
  it('lets a manager assign an expert to a claim awaiting expertise', async () => {
    mockApi();
    const user = userEvent.setup();
    renderTab(makeClaim('awaiting_expertise'));

    await user.click(await screen.findByRole('button', { name: 'Affecter un expert' }));
    await user.click(await screen.findByRole('combobox', { name: /expert/i }));
    await user.click(await screen.findByRole('option', { name: /Camille Durand/ }));
    fireEvent.change(screen.getByLabelText(/date et heure de l'expertise/i), { target: { value: '2999-01-01T12:00' } });
    await user.type(screen.getByLabelText(/notes/i), 'Au garage.');
    await user.click(screen.getByRole('button', { name: 'Affecter' }));

    await waitFor(() => expect(calls('POST', '/claims/31/assignments')).toHaveLength(1));
    const { data } = calls('POST', '/claims/31/assignments')[0];

    expect(data).toMatchObject({ expert_id: 2, notes: 'Au garage.' });
    expect(data.scheduled_at).toMatch(/^2999-01-01T/);
  });

  it('asks for an expert and a date before calling the server', async () => {
    mockApi();
    const user = userEvent.setup();
    renderTab(makeClaim('awaiting_expertise'));

    await user.click(await screen.findByRole('button', { name: 'Affecter un expert' }));
    await user.click(await screen.findByRole('button', { name: 'Affecter' }));

    expect(await screen.findByText('Sélectionnez un expert.')).toBeInTheDocument();
    expect(screen.getByText("La date de l'expertise est obligatoire.")).toBeInTheDocument();
    expect(calls('POST', '/claims/31/assignments')).toHaveLength(0);
  });

  it.each([
    ['a claim that is not awaiting expertise', makeClaim('under_analysis'), 'manager'],
    ['a supervisor', makeClaim('awaiting_expertise'), 'supervisor'],
  ])('does not offer the assignment for %s', async (_label, claim, role) => {
    mockApi();
    renderTab(claim, role);

    await screen.findByText('Aucune affectation pour le moment.');

    expect(screen.queryByRole('button', { name: 'Affecter un expert' })).not.toBeInTheDocument();
  });

  it('lets a manager start the expertise of a planned assignment', async () => {
    mockApi({ assignments: [makeAssignment()] });
    const user = userEvent.setup();
    renderTab(makeClaim('expertise_scheduled'));

    expect(await screen.findByText('Camille Durand')).toBeInTheDocument();
    expect(screen.getByText('Planifiée')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: "Démarrer l'expertise" }));

    await waitFor(() => expect(calls('POST', '/assignments/9/start')).toHaveLength(1));
  });

  it('cancels a planned assignment with a reason', async () => {
    mockApi({ assignments: [makeAssignment()] });
    const user = userEvent.setup();
    renderTab(makeClaim('expertise_scheduled'));

    await user.click(await screen.findByRole('button', { name: "Annuler l'affectation" }));
    await user.type(await screen.findByRole('textbox', { name: /motif/i }), 'Expert indisponible.');
    await user.click(screen.getByRole('button', { name: "Confirmer l'annulation" }));

    await waitFor(() => expect(calls('POST', '/assignments/9/cancel')).toHaveLength(1));
    expect(calls('POST', '/assignments/9/cancel')[0].data).toEqual({ reason: 'Expert indisponible.' });
  });

  it('lets the assigned expert start, but not cancel', async () => {
    mockApi({ assignments: [makeAssignment()] });
    renderTab(makeClaim('expertise_scheduled'), 'expert', 2);

    expect(await screen.findByRole('button', { name: "Démarrer l'expertise" })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: "Annuler l'affectation" })).not.toBeInTheDocument();
  });

  it.each([
    ['another expert', 'expert', 3],
    ['a supervisor', 'supervisor', undefined],
  ])('gives no assignment action to %s', async (_label, role, expertId) => {
    mockApi({ assignments: [makeAssignment()] });
    renderTab(makeClaim('expertise_scheduled'), role, expertId);

    await screen.findByText('Camille Durand');

    expect(screen.queryByRole('button', { name: /démarrer|annuler/i })).not.toBeInTheDocument();
  });
});

describe('Reports', () => {
  const inProgress = () => mockApi({ assignments: [makeAssignment({ status: 'in_progress' })] });

  it('lets the expert save an incomplete draft', async () => {
    inProgress();
    const user = userEvent.setup();
    renderTab(makeClaim('expertise_in_progress'), 'expert', 2);

    await user.click(await screen.findByRole('button', { name: 'Rédiger le rapport' }));
    await user.type(screen.getByLabelText(/constats/i), 'Choc avant.');
    await user.click(screen.getByRole('button', { name: 'Enregistrer le brouillon' }));

    await waitFor(() => expect(calls('POST', '/claims/31/reports')).toHaveLength(1));
    expect(calls('POST', '/claims/31/reports')[0].data).toEqual({
      findings: 'Choc avant.',
      damage_description: null,
      repair_estimate: null,
      repair_duration_days: null,
      recommendations: null,
    });
  });

  it('refuses to submit an incomplete report without calling the server', async () => {
    inProgress();
    const user = userEvent.setup();
    renderTab(makeClaim('expertise_in_progress'), 'expert', 2);

    await user.click(await screen.findByRole('button', { name: 'Rédiger le rapport' }));
    await user.type(screen.getByLabelText(/constats/i), 'Choc avant.');
    await user.click(screen.getByRole('button', { name: 'Enregistrer et soumettre' }));

    expect(await screen.findByText('La description des dommages est obligatoire pour soumettre le rapport.')).toBeInTheDocument();
    expect(screen.getByText("L'estimation des réparations est obligatoire pour soumettre le rapport.")).toBeInTheDocument();
    expect(screen.getByText('La durée des réparations est obligatoire pour soumettre le rapport.')).toBeInTheDocument();
    expect(calls('POST', '/claims/31/reports')).toHaveLength(0);
  });

  it('creates then submits a complete report', async () => {
    inProgress();
    const user = userEvent.setup();
    renderTab(makeClaim('expertise_in_progress'), 'expert', 2);

    await user.click(await screen.findByRole('button', { name: 'Rédiger le rapport' }));
    await user.type(screen.getByLabelText(/constats/i), 'Choc avant.');
    await user.type(screen.getByLabelText(/description des dommages/i), 'Aile à remplacer.');
    await user.type(screen.getByLabelText(/estimation des réparations/i), '3200,50');
    await user.type(screen.getByLabelText(/durée estimée/i), '6');
    await user.click(screen.getByRole('button', { name: 'Enregistrer et soumettre' }));

    await waitFor(() => expect(calls('POST', '/reports/99/submit')).toHaveLength(1));
    expect(calls('POST', '/claims/31/reports')[0].data).toMatchObject({
      findings: 'Choc avant.',
      repair_estimate: '3200.50',
      repair_duration_days: 6,
    });
  });

  it('does not offer a new report when one is already open', async () => {
    mockApi({ assignments: [makeAssignment({ status: 'in_progress' })], reports: [makeReport()] });
    renderTab(makeClaim('expertise_in_progress'), 'expert', 2);

    expect(await screen.findByText('Brouillon')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Rédiger le rapport' })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Modifier le brouillon' })).toBeInTheDocument();
  });

  it('shows the rejection and lets the expert correct the report', async () => {
    mockApi({
      assignments: [makeAssignment({ status: 'in_progress' })],
      reports: [makeReport({ status: 'rejected', rejection_reason: 'Chiffrage incomplet.' })],
    });
    const user = userEvent.setup();
    renderTab(makeClaim('rejected'), 'expert', 2);

    expect(await screen.findByText('Rapport rejeté : Chiffrage incomplet.')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Corriger le rapport' }));

    // Le formulaire est prérempli avec le rapport rejeté
    expect(screen.getByLabelText(/constats/i)).toHaveValue('Choc avant gauche, longeron déformé.');
    await user.click(screen.getByRole('button', { name: 'Enregistrer le brouillon' }));

    await waitFor(() => expect(calls('PUT', '/reports/5')).toHaveLength(1));
    expect(calls('PUT', '/reports/5')[0].data).toMatchObject({ repair_estimate: '3200.50', repair_duration_days: 6 });
  });

  it('lets a manager validate a submitted report once the claim awaits validation', async () => {
    mockApi({ reports: [makeReport({ status: 'submitted', submitted_at: '2026-12-06T16:20:00+00:00' })] });
    const user = userEvent.setup();
    renderTab(makeClaim('awaiting_validation'));

    await user.click(await screen.findByRole('button', { name: 'Valider le rapport' }));
    await user.click(await screen.findByRole('button', { name: 'Confirmer la validation' }));

    await waitFor(() => expect(calls('POST', '/reports/5/validate')).toHaveLength(1));
  });

  it('requires a reason to reject a report', async () => {
    mockApi({ reports: [makeReport({ status: 'submitted', submitted_at: '2026-12-06T16:20:00+00:00' })] });
    const user = userEvent.setup();
    renderTab(makeClaim('awaiting_validation'));

    await user.click(await screen.findByRole('button', { name: 'Rejeter le rapport' }));
    await user.click(await screen.findByRole('button', { name: 'Confirmer le rejet' }));

    expect(await screen.findByText('Le motif est obligatoire.')).toBeInTheDocument();
    expect(calls('POST', '/reports/5/reject')).toHaveLength(0);

    await user.type(screen.getByRole('textbox', { name: /motif du rejet/i }), 'Chiffrage incomplet.');
    await user.click(screen.getByRole('button', { name: 'Confirmer le rejet' }));

    await waitFor(() => expect(calls('POST', '/reports/5/reject')).toHaveLength(1));
    expect(calls('POST', '/reports/5/reject')[0].data).toEqual({ reason: 'Chiffrage incomplet.' });
  });

  it('tells the manager to move the claim to « En attente de validation » first', async () => {
    mockApi({ reports: [makeReport({ status: 'submitted', submitted_at: '2026-12-06T16:20:00+00:00' })] });
    renderTab(makeClaim('report_submitted'));

    expect(await screen.findByText(/passez d'abord le dossier en « En attente de validation »/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /valider le rapport|rejeter le rapport/i })).not.toBeInTheDocument();
  });

  it('shows the validated report read-only to a supervisor', async () => {
    mockApi({
      reports: [
        makeReport({
          status: 'validated',
          validated_at: '2026-12-08T09:00:00+00:00',
          validated_by: { id: 3, full_name: 'Marie Lefèvre' },
        }),
      ],
    });
    renderTab(makeClaim('awaiting_validation'), 'supervisor');

    expect(await screen.findByText('Choc avant gauche, longeron déformé.')).toBeInTheDocument();
    expect(screen.getByText(/Validé par Marie Lefèvre/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /valider|rejeter|modifier|corriger|rédiger/i })).not.toBeInTheDocument();
  });
});