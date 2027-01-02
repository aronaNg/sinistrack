import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { apiClient } from '../../../../api/client';
import { renderWithProviders, userFor } from '../../../../test/utils';
import DocumentsTab from './DocumentsTab';

vi.mock('../../../../api/client', () => ({
  apiClient: vi.fn(),
  fetchCsrfCookie: vi.fn(),
  setUnauthorizedHandler: vi.fn(),
}));

const stateFor = (role) => ({ auth: { user: userFor(role), status: 'authenticated', sessionExpired: false } });

const makeClaim = (status = 'under_analysis') => ({ id: 31, claim_number: 'CLM-2026-000031', status });

const makeDocument = (overrides = {}) => ({
  id: 14,
  claim_id: 31,
  category: 'photo',
  original_name: 'avant-gauche.jpg',
  mime_type: 'image/jpeg',
  file_size: 245760,
  uploaded_by: { id: 3, full_name: 'Marie Lefèvre', role: 'manager' },
  created_at: '2026-12-06T15:10:00+00:00',
  ...overrides,
});

function mockApi(documents = [makeDocument()]) {
  apiClient.mockImplementation(async ({ url, method = 'GET' }) => {
    if (method === 'GET' && url === '/claims/31/documents') return { data: { data: documents } };
    if (method === 'GET' && url.endsWith('/download')) return { data: new Blob(['contenu']) };

    return { data: { data: makeDocument({ id: 99 }) } };
  });
}

const calls = (method, url) =>
  apiClient.mock.calls.map(([config]) => config).filter((config) => config.method === method && config.url === url);

const renderTab = (claim = makeClaim(), role = 'manager') =>
  renderWithProviders(<DocumentsTab claim={claim} />, { preloadedState: stateFor(role) });

const pickCategory = async (user, label) => {
  await user.click(screen.getByRole('combobox', { name: /catégorie/i }));
  await user.click(await screen.findByRole('option', { name: label }));
};

beforeEach(() => vi.resetAllMocks());
afterEach(() => vi.restoreAllMocks());

describe('Document list', () => {
  it('lists the documents with their category, size and author', async () => {
    mockApi([
      makeDocument(),
      makeDocument({ id: 15, category: 'quote', original_name: 'devis.pdf', mime_type: 'application/pdf', file_size: 1572864 }),
    ]);
    renderTab();

    expect(await screen.findByText('avant-gauche.jpg')).toBeInTheDocument();
    expect(screen.getByText('devis.pdf')).toBeInTheDocument();
    expect(screen.getByText('240 Ko')).toBeInTheDocument();
    expect(screen.getByText(/1,5\sMo/)).toBeInTheDocument();
    expect(screen.getAllByText('Marie Lefèvre')).toHaveLength(2);
  });

  it('filters by category', async () => {
    mockApi([makeDocument(), makeDocument({ id: 15, category: 'quote', original_name: 'devis.pdf', mime_type: 'application/pdf' })]);
    const user = userEvent.setup();
    renderTab();
    await screen.findByText('devis.pdf');

    await user.click(screen.getByRole('button', { name: 'Devis' }));

    expect(screen.getByText('devis.pdf')).toBeInTheDocument();
    expect(screen.queryByText('avant-gauche.jpg')).not.toBeInTheDocument();
  });

  it('shows an empty state', async () => {
    mockApi([]);
    renderTab();

    expect(await screen.findByText('Aucun document pour le moment.')).toBeInTheDocument();
  });

  it('only offers a preview for images', async () => {
    mockApi([makeDocument(), makeDocument({ id: 15, original_name: 'devis.pdf', mime_type: 'application/pdf', category: 'quote' })]);
    renderTab();
    await screen.findByText('devis.pdf');

    expect(screen.getByRole('button', { name: 'Aperçu de avant-gauche.jpg' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Aperçu de devis.pdf' })).not.toBeInTheDocument();
  });
});

describe('Upload', () => {
  it('uploads a file with its category as multipart data', async () => {
    mockApi([]);
    const user = userEvent.setup();
    renderTab();
    await screen.findByText('Aucun document pour le moment.');

    const file = new File(['contenu'], 'constat.pdf', { type: 'application/pdf' });
    await user.upload(screen.getByTestId('document-input'), file);
    await pickCategory(user, 'Constat amiable');
    await user.click(screen.getByRole('button', { name: 'Déposer' }));

    await waitFor(() => expect(calls('POST', '/claims/31/documents')).toHaveLength(1));
    const { data } = calls('POST', '/claims/31/documents')[0];

    expect(data).toBeInstanceOf(FormData);
    expect(data.get('category')).toBe('accident_report');
    expect(data.get('file').name).toBe('constat.pdf');
  });

  it('keeps the button disabled until a file and a category are chosen', async () => {
    mockApi([]);
    const user = userEvent.setup();
    renderTab();
    await screen.findByText('Aucun document pour le moment.');

    expect(screen.getByRole('button', { name: 'Déposer' })).toBeDisabled();

    await user.upload(screen.getByTestId('document-input'), new File(['x'], 'a.pdf', { type: 'application/pdf' }));
    expect(screen.getByRole('button', { name: 'Déposer' })).toBeDisabled();

    await pickCategory(user, 'Devis');
    expect(screen.getByRole('button', { name: 'Déposer' })).toBeEnabled();
  });

  it('refuses a wrong format and an oversized file before any request', async () => {
    mockApi([]);
    const user = userEvent.setup({ applyAccept: false });
    renderTab();
    await screen.findByText('Aucun document pour le moment.');

    const oversized = new File(['x'], 'gros.pdf', { type: 'application/pdf' });
    Object.defineProperty(oversized, 'size', { value: 11 * 1024 * 1024 });

    await user.upload(screen.getByTestId('document-input'), [
      new File(['x'], 'virus.exe', { type: 'application/x-msdownload' }),
      oversized,
    ]);

    expect(await screen.findByText(/virus\.exe : Format non accepté/)).toBeInTheDocument();
    expect(screen.getByText(/gros\.pdf : Fichier trop volumineux/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Déposer' })).toBeDisabled();
    expect(calls('POST', '/claims/31/documents')).toHaveLength(0);
  });

  it('limits the categories of an expert', async () => {
    mockApi([]);
    const user = userEvent.setup();
    renderTab(makeClaim(), 'expert');
    await screen.findByText('Aucun document pour le moment.');

    await user.click(screen.getByRole('combobox', { name: /catégorie/i }));
    const options = within(await screen.findByRole('listbox')).getAllByRole('option').map((option) => option.textContent);

    expect(options).toEqual(['Photo', "Rapport d'expertise (PDF)", 'Autre']);
  });

  it('offers every category to a manager', async () => {
    mockApi([]);
    const user = userEvent.setup();
    renderTab();
    await screen.findByText('Aucun document pour le moment.');

    await user.click(screen.getByRole('combobox', { name: /catégorie/i }));

    expect(within(await screen.findByRole('listbox')).getAllByRole('option')).toHaveLength(6);
  });

  it('gives a supervisor no upload form', async () => {
    mockApi();
    renderTab(makeClaim(), 'supervisor');
    await screen.findByText('avant-gauche.jpg');

    expect(screen.queryByTestId('document-input')).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Déposer' })).not.toBeInTheDocument();
  });

  it.each(['closed', 'cancelled'])('freezes the documents of a %s claim', async (status) => {
    mockApi();
    renderTab(makeClaim(status));

    // On attend la liste : sans cela, les assertions négatives réussiraient pendant le chargement
    expect(await screen.findByText('avant-gauche.jpg')).toBeInTheDocument();

    expect(screen.getByText(/sont figés/)).toBeInTheDocument();
    expect(screen.queryByTestId('document-input')).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /supprimer/i })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: /télécharger/i })).toBeInTheDocument();
  });
});

describe('Download and deletion', () => {
  it('downloads the file through the authenticated client', async () => {
    mockApi();
    URL.createObjectURL = vi.fn(() => 'blob:fichier');
    URL.revokeObjectURL = vi.fn();
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
    const user = userEvent.setup();
    renderTab();

    await user.click(await screen.findByRole('button', { name: 'Télécharger avant-gauche.jpg' }));

    await waitFor(() => expect(click).toHaveBeenCalledTimes(1));
    expect(calls('GET', '/documents/14/download')[0]).toMatchObject({ responseType: 'blob' });
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:fichier');
  });

  it('lets a manager delete a document after a confirmation', async () => {
    mockApi();
    const user = userEvent.setup();
    renderTab();

    await user.click(await screen.findByRole('button', { name: 'Supprimer avant-gauche.jpg' }));
    expect(await screen.findByText(/Le fichier reste conservé/)).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Supprimer' }));

    await waitFor(() => expect(calls('DELETE', '/documents/14')).toHaveLength(1));
  });

  it('lets an expert delete only their own uploads', async () => {
    mockApi([
      makeDocument({ id: 14, original_name: 'mienne.jpg', uploaded_by: { id: 1, full_name: 'Marie Lefèvre', role: 'expert' } }),
      makeDocument({ id: 15, original_name: 'autre.jpg' }),
    ]);
    renderTab(makeClaim(), 'expert');
    await screen.findByText('autre.jpg');

    expect(screen.getByRole('button', { name: 'Supprimer mienne.jpg' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Supprimer autre.jpg' })).not.toBeInTheDocument();
  });

  it('gives a supervisor no deletion', async () => {
    mockApi();
    renderTab(makeClaim(), 'supervisor');
    await screen.findByText('avant-gauche.jpg');

    expect(screen.queryByRole('button', { name: /supprimer/i })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Télécharger avant-gauche.jpg' })).toBeInTheDocument();
  });
});