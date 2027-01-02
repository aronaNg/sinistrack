import { z } from 'zod';

const requiredText = (label, max) =>
  z
    .string()
    .trim()
    .min(1, `${label} est obligatoire.`)
    .max(max, `${max} caractères au plus.`);

const notInFuture = (value) => new Date(value) <= new Date();

export const validAmount = (value) => {
  if (value === '') return true;

  const normalized = value.replace(',', '.');

  return /^\d+(\.\d{1,2})?$/.test(normalized) && Number(normalized) <= 9999999999.99;
};

export const claimSchema = z
  .object({
    client_id: z.string().min(1, 'Sélectionnez un client.'),
    vehicle_id: z.string().min(1, 'Sélectionnez un véhicule.'),
    insurer_id: z.string().min(1, 'Sélectionnez un assureur.'),
    policy_number: z.string().trim().max(50, '50 caractères au plus.'),
    incident_date: z
      .string()
      .min(1, 'La date du sinistre est obligatoire.')
      .refine(notInFuture, 'La date du sinistre ne peut pas être dans le futur.'),
    incident_location: requiredText('Le lieu', 255),
    incident_type: z.string().min(1, 'Sélectionnez un type de sinistre.'),
    severity: z.string().min(1, 'Sélectionnez une gravité.'),
    description: requiredText('La description', 5000),
    estimated_amount: z.string().refine(validAmount, 'Montant invalide (deux décimales au plus, 9 999 999 999,99 maximum).'),
    due_at: z.string(),
  })
  .refine((values) => !values.due_at || !values.incident_date || new Date(values.due_at) >= new Date(values.incident_date), {
    message: "L'échéance ne peut pas précéder le sinistre.",
    path: ['due_at'],
  });
  export const noteSchema = z.object({
  content: z
    .string()
    .trim()
    .min(1, 'Le commentaire est vide.')
    .max(5000, '5000 caractères au plus.'),
  is_internal: z.boolean(),
});