import { z } from 'zod';
import { fromInputDateTime } from '../../utils/format';
import { validAmount } from '../claims/schemas';

export const assignSchema = z.object({
  expert_id: z.string().min(1, 'Sélectionnez un expert.'),
  scheduled_at: z
    .string()
    .min(1, "La date de l'expertise est obligatoire.")
    .refine((value) => new Date(value) > new Date(), "La date de l'expertise doit être dans le futur."),
  notes: z.string().trim().max(2000, '2000 caractères au plus.'),
});

export function toAssignPayload(values) {
  const notes = values.notes.trim();

  return {
    expert_id: Number(values.expert_id),
    scheduled_at: fromInputDateTime(values.scheduled_at),
    ...(notes ? { notes } : {}),
  };
}

const validDuration = (value) => value === '' || (/^\d+$/.test(value) && Number(value) >= 1 && Number(value) <= 1000);
const longText = (label) => z.string().trim().max(10000, `${label} : 10 000 caractères au plus.`);

/** Un brouillon peut être incomplet : seul le format est contrôlé. */
export const reportSchema = z.object({
  findings: longText('Constats'),
  damage_description: longText('Description des dommages'),
  repair_estimate: z.string().refine(validAmount, 'Montant invalide (deux décimales au plus, 9 999 999 999,99 maximum).'),
  repair_duration_days: z.string().refine(validDuration, 'Durée invalide (de 1 à 1000 jours).'),
  recommendations: longText('Recommandations'),
});

export const emptyReportValues = {
  findings: '',
  damage_description: '',
  repair_estimate: '',
  repair_duration_days: '',
  recommendations: '',
};

export function toReportFormValues(report) {
  if (!report) return emptyReportValues;

  return {
    findings: report.findings ?? '',
    damage_description: report.damage_description ?? '',
    repair_estimate: report.repair_estimate ?? '',
    repair_duration_days: report.repair_duration_days == null ? '' : String(report.repair_duration_days),
    recommendations: report.recommendations ?? '',
  };
}

export function toReportPayload(values) {
  return {
    findings: values.findings.trim() || null,
    damage_description: values.damage_description.trim() || null,
    repair_estimate: values.repair_estimate ? values.repair_estimate.replace(',', '.') : null,
    repair_duration_days: values.repair_duration_days ? Number(values.repair_duration_days) : null,
    recommendations: values.recommendations.trim() || null,
  };
}

const REQUIRED_FOR_SUBMISSION = {
  findings: 'Les constats sont obligatoires pour soumettre le rapport.',
  damage_description: 'La description des dommages est obligatoire pour soumettre le rapport.',
  repair_estimate: "L'estimation des réparations est obligatoire pour soumettre le rapport.",
  repair_duration_days: 'La durée des réparations est obligatoire pour soumettre le rapport.',
};

/** Champs manquants pour une soumission (mêmes exigences que le backend) : { champ: message }. */
export function missingForSubmission(values) {
  return Object.fromEntries(
    Object.entries(REQUIRED_FOR_SUBMISSION).filter(([field]) => !String(values[field]).trim()),
  );
}