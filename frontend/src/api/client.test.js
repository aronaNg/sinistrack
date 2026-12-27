import axios, { AxiosError } from 'axios';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { apiClient, setUnauthorizedHandler } from './client';

const failing = (status, data = {}) => async (config) => {
  throw new AxiosError('Request failed', 'ERR_BAD_REQUEST', config, null, {
    data, status, statusText: '', headers: {}, config,
  });
};

afterEach(() => {
  setUnauthorizedHandler(null);
  vi.restoreAllMocks();
});

describe('apiClient interceptors', () => {
  it('notifies the application when the session has expired', async () => {
    const handler = vi.fn();
    setUnauthorizedHandler(handler);

    await expect(apiClient.get('/claims', { adapter: failing(401) })).rejects.toMatchObject({ status: 401 });

    expect(handler).toHaveBeenCalledOnce();
  });

  it('does not treat a 401 as an expired session when the call opted out (session check at startup)', async () => {
    const handler = vi.fn();
    setUnauthorizedHandler(handler);

    await expect(
      apiClient.get('/auth/me', { adapter: failing(401), skipUnauthorizedHandler: true }),
    ).rejects.toMatchObject({ status: 401 });

    expect(handler).not.toHaveBeenCalled();
  });

  it('renews the CSRF cookie and replays the request once on a 419', async () => {
    const csrf = vi.spyOn(axios, 'get').mockResolvedValue({});
    let calls = 0;
    const adapter = async (config) => {
      calls += 1;
      if (calls === 1) return failing(419)(config);

      return { data: { ok: true }, status: 200, statusText: 'OK', headers: {}, config };
    };

    const response = await apiClient.post('/claims', { a: 1 }, { adapter });

    expect(response.data.ok).toBe(true);
    expect(calls).toBe(2);
    expect(csrf).toHaveBeenCalledWith('/sanctum/csrf-cookie', expect.anything());
  });

  it('gives up after a single replay', async () => {
    vi.spyOn(axios, 'get').mockResolvedValue({});

    await expect(apiClient.post('/claims', {}, { adapter: failing(419) })).rejects.toMatchObject({ status: 419 });
  });

  it('turns validation failures into normalized errors', async () => {
    const adapter = failing(422, { message: 'Invalide.', errors: { email: ['Obligatoire.'] } });

    await expect(apiClient.post('/auth/login', {}, { adapter })).rejects.toMatchObject({
      status: 422,
      message: 'Invalide.',
      errors: { email: ['Obligatoire.'] },
    });
  });
});