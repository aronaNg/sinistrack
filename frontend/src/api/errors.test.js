import { describe, expect, it, vi } from 'vitest';
import { ApiError, applyServerErrors, normalizeError, toPlainError } from './errors';

describe('normalizeError', () => {
  it('keeps the server message and the field errors of a validation failure', () => {
    const error = normalizeError({
      response: { status: 422, data: { message: 'Identifiants incorrects.', errors: { email: ['Identifiants incorrects.'] } } },
    });

    expect(error).toBeInstanceOf(ApiError);
    expect(error.status).toBe(422);
    expect(error.message).toBe('Identifiants incorrects.');
    expect(error.errors.email).toEqual(['Identifiants incorrects.']);
  });

  it('explains a network failure', () => {
    const error = normalizeError(new Error('Network Error'));

    expect(error.status).toBe(0);
    expect(error.message).toContain('Impossible de joindre le serveur');
  });

  it('falls back to a readable message when the server sends none', () => {
    expect(normalizeError({ response: { status: 403, data: {} } }).message).toContain('droits');
    expect(normalizeError({ response: { status: 500, data: {} } }).message).toContain('Réessayez plus tard');
  });

  it('does not wrap an error twice', () => {
    const error = new ApiError({ status: 409, message: 'Conflit.' });

    expect(normalizeError(error)).toBe(error);
  });
});

describe('toPlainError', () => {
  it('returns a serializable object', () => {
    const plain = toPlainError({ response: { status: 404, data: {} } });

    expect(plain).toEqual({ status: 404, message: 'Ressource introuvable.', errors: {} });
  });
});

describe('applyServerErrors', () => {
  it('sets the first message of every field and reports whether it did', () => {
    const setError = vi.fn();

    const applied = applyServerErrors(setError, { errors: { password: ['Trop court.', 'Autre'], email: ['Invalide.'] } });

    expect(applied).toBe(true);
    expect(setError).toHaveBeenCalledWith('password', { type: 'server', message: 'Trop court.' });
    expect(setError).toHaveBeenCalledWith('email', { type: 'server', message: 'Invalide.' });
  });

  it('returns false when there is no field error', () => {
    expect(applyServerErrors(vi.fn(), { errors: {} })).toBe(false);
  });
});