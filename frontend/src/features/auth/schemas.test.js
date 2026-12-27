import { describe, expect, it } from 'vitest';
import { forgotPasswordSchema, loginSchema, resetPasswordSchema } from './schemas';

const messages = (result) => result.error.issues.map((issue) => issue.message);

describe('loginSchema', () => {
  it('accepts valid credentials', () => {
    expect(loginSchema.safeParse({ email: 'marie@example.test', password: 'x' }).success).toBe(true);
  });

  it('requires both fields', () => {
    const result = loginSchema.safeParse({ email: '', password: '' });

    expect(messages(result)).toContain("L'adresse email est obligatoire.");
    expect(messages(result)).toContain('Le mot de passe est obligatoire.');
  });

  it('rejects a malformed email', () => {
    expect(messages(loginSchema.safeParse({ email: 'pas-un-email', password: 'x' }))).toContain('Adresse email invalide.');
  });
});

describe('forgotPasswordSchema', () => {
  it('requires a valid email', () => {
    expect(forgotPasswordSchema.safeParse({ email: 'a@b.test' }).success).toBe(true);
    expect(forgotPasswordSchema.safeParse({ email: 'nope' }).success).toBe(false);
  });
});

describe('resetPasswordSchema', () => {
  const valid = { password: 'Str0ngPassword-2026', password_confirmation: 'Str0ngPassword-2026' };

  it('accepts a password that follows the backend policy', () => {
    expect(resetPasswordSchema.safeParse(valid).success).toBe(true);
  });

  it.each([
    ['Court1a', 'Au moins 12 caractères.'],
    ['MAJUSCULES-ET-123456', 'Au moins une minuscule.'],
    ['minuscules-et-123456', 'Au moins une majuscule.'],
    ['MotDePasseSansChiffre', 'Au moins un chiffre.'],
  ])('refuses %s', (password, expected) => {
    const result = resetPasswordSchema.safeParse({ password, password_confirmation: password });

    expect(messages(result)).toContain(expected);
  });

  it('requires the confirmation to match, reported on the confirmation field', () => {
    const result = resetPasswordSchema.safeParse({ ...valid, password_confirmation: 'Autre-Passw0rd-2026' });

    expect(result.success).toBe(false);
    expect(result.error.issues[0].path).toEqual(['password_confirmation']);
    expect(messages(result)).toContain('Les mots de passe ne correspondent pas.');
  });
});