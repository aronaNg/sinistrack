import { z } from 'zod';

const email = z
  .string()
  .min(1, "L'adresse email est obligatoire.")
  .email('Adresse email invalide.');

export const passwordSchema = z
  .string()
  .min(12, 'Au moins 12 caractères.')
  .regex(/[a-z]/, 'Au moins une minuscule.')
  .regex(/[A-Z]/, 'Au moins une majuscule.')
  .regex(/\d/, 'Au moins un chiffre.');

export const loginSchema = z.object({
  email,
  password: z.string().min(1, 'Le mot de passe est obligatoire.'),
});

export const forgotPasswordSchema = z.object({ email });

export const resetPasswordSchema = z
  .object({
    password: passwordSchema,
    password_confirmation: z.string().min(1, 'Confirmez le mot de passe.'),
  })
  .refine((values) => values.password === values.password_confirmation, {
    message: 'Les mots de passe ne correspondent pas.',
    path: ['password_confirmation'],
  });