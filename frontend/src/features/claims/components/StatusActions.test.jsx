import { beforeEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { apiClient } from '../../../api/client';
import { ApiError } from '../../../api/errors';
import { authState, renderWithProviders } from '../../../test/utils';
import StatusActions from './StatusActions';

vi.mock('../../../api/client', () => ({
  apiClient: vi.fn(),
  fetchCsrfCookie: vi.fn(),
  setUnauthorizedHandler: vi.fn(),
}));

const makeClaim = (overrides = {}) => ({
  id: 31,
  claim_number: 'CLM-2026-000031',
  status: 'under_analysis',
  available_transitions: [
    { status: 'cancelled', label: 'Annulé' },
    { status: 'awaiting_expertise', label: "En attente d'expertise" },
  ],
  ...overrides,
});

const statusCalls = () =>
  apiClient.mock.calls.map(([config]) => config).filter((config) => config.url === '/claims/31/status');

const renderActions = (claim = makeClaim()) =>
  renderWithProviders(<StatusActions claim={claim} />, { preloadedState: authState('manager') });

beforeEach(() => {
  vi.resetAllMocks();
  apiClient.mockResolvedValue({ data: { data: {} } });
});

describe('StatusActions', () => {
  it('renders nothing when no transition is available', () => {
    const { container } = renderActions(makeClaim({ available_transitions: [] }));

    expect(container).toBeEmptyDOMElement();
  });

  it('offers one button per transition, the cancellation last', () => {
    renderActions();

    const buttons = screen.getAllByRole('button').map((button) => button.textContent);

    expect(buttons).toEqual(["Passer en « En attente d'expertise »", 'Annuler le dossier']);
  });

  it('moves the claim forward after a confirmation', async () => {
    const user = userEvent.setup();
    renderActions();

    await user.click(screen.getByRole('button', { name: /passer en/i }));
    expect(await screen.findByRole('dialog', { name: /passer en/i })).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Confirmer' }));

    await waitFor(() => expect(statusCalls()).toHaveLength(1));
    expect(statusCalls()[0]).toMatchObject({ method: 'PATCH', data: { status: 'awaiting_expertise' } });
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
  });

  it('requires a reason to cancel and does not call the API without it', async () => {
    const user = userEvent.setup();
    renderActions();

    await user.click(screen.getByRole('button', { name: 'Annuler le dossier' }));
    await user.click(await screen.findByRole('button', { name: "Confirmer l'annulation" }));

    expect(await screen.findByText('Le motif est obligatoire pour une annulation.')).toBeInTheDocument();
    expect(statusCalls()).toHaveLength(0);
  });

  it('sends the reason of a cancellation', async () => {
    const user = userEvent.setup();
    renderActions();

    await user.click(screen.getByRole('button', { name: 'Annuler le dossier' }));
    await user.type(await screen.findByRole('textbox', { name: /motif/i }), 'Déclaration en double.');
    await user.click(screen.getByRole('button', { name: "Confirmer l'annulation" }));

    await waitFor(() => expect(statusCalls()).toHaveLength(1));
    expect(statusCalls()[0].data).toEqual({ status: 'cancelled', reason: 'Déclaration en double.' });
  });

  it("shows the server's refusal inside the dialog and keeps it open", async () => {
    apiClient.mockRejectedValue(
      new ApiError({
        status: 422,
        message: 'Transition refusée.',
        errors: { status: ["Un dossier ne peut être clôturé qu'avec un rapport d'expertise validé."] },
      }),
    );
    const user = userEvent.setup();
    renderActions(makeClaim({ status: 'awaiting_validation', available_transitions: [{ status: 'closed', label: 'Clôturé' }] }));

    await user.click(screen.getByRole('button', { name: /passer en/i }));
    expect(await screen.findByText(/La clôture est définitive/)).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Confirmer' }));

    expect(await screen.findByText("Un dossier ne peut être clôturé qu'avec un rapport d'expertise validé.")).toBeInTheDocument();
    expect(screen.getByRole('dialog')).toBeInTheDocument();
  });
});