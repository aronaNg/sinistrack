import { describe, expect, it } from 'vitest';
import {
  assignSchema,
  emptyReportValues,
  missingForSubmission,
  reportSchema,
  toAssignPayload,
  toReportFormValues,
  toReportPayload,
} from './schemas';

const messages = (schema, values) => {
  const result = schema.safeParse(values);

  return result.success ? [] : result.error.issues.map((issue) => issue.message);
};

describe('assignSchema', () => {
  const valid = { expert_id: '2', scheduled_at: '2999-01-01T12:00', notes: '' };

  it('accepts an expert and a future date', () => {
    expect(messages(assignSchema, valid)).toEqual([]);
  });

  it('requires an expert and a date', () => {
    const errors = messages(assignSchema, { expert_id: '', scheduled_at: '', notes: '' });

    expect(errors).toContain('Sélectionnez un expert.');
    expect(errors).toContain("La date de l'expertise est obligatoire.");
  });

  it('refuses a date in the past', () => {
    expect(messages(assignSchema, { ...valid, scheduled_at: '2020-01-01T10:00' })).toContain(
      "La date de l'expertise doit être dans le futur.",
    );
  });

  it('builds the payload, leaving out empty notes', () => {
    const payload = toAssignPayload(valid);

    expect(payload.expert_id).toBe(2);
    expect(payload.scheduled_at).toMatch(/^2999-01-01T/);
    expect(payload).not.toHaveProperty('notes');
    expect(toAssignPayload({ ...valid, notes: ' Garage de Belfort ' }).notes).toBe('Garage de Belfort');
  });
});

describe('reportSchema', () => {
  it('accepts an empty draft', () => {
    expect(messages(reportSchema, emptyReportValues)).toEqual([]);
  });

  it.each([['3200,50'], ['3200.5'], ['0']])('accepts the estimate "%s"', (repair_estimate) => {
    expect(messages(reportSchema, { ...emptyReportValues, repair_estimate })).toEqual([]);
  });

  it.each([['12.345'], ['-4'], ['abc']])('refuses the estimate "%s"', (repair_estimate) => {
    expect(messages(reportSchema, { ...emptyReportValues, repair_estimate })).toHaveLength(1);
  });

  it.each([['0'], ['1001'], ['2.5'], ['abc']])('refuses the duration "%s"', (repair_duration_days) => {
    expect(messages(reportSchema, { ...emptyReportValues, repair_duration_days })).toContain(
      'Durée invalide (de 1 à 1000 jours).',
    );
  });

  it.each([['1'], ['6'], ['1000']])('accepts the duration "%s"', (repair_duration_days) => {
    expect(messages(reportSchema, { ...emptyReportValues, repair_duration_days })).toEqual([]);
  });
});

describe('report payload', () => {
  it('converts the form values, with nulls for the empty fields', () => {
    const payload = toReportPayload({
      findings: ' Choc avant gauche. ',
      damage_description: '',
      repair_estimate: '3200,50',
      repair_duration_days: '6',
      recommendations: '',
    });

    expect(payload).toEqual({
      findings: 'Choc avant gauche.',
      damage_description: null,
      repair_estimate: '3200.50',
      repair_duration_days: 6,
      recommendations: null,
    });
  });

  it('keeps an estimate of zero', () => {
    expect(toReportPayload({ ...emptyReportValues, repair_estimate: '0' }).repair_estimate).toBe('0');
  });

  it('turns a report from the API into form values', () => {
    expect(
      toReportFormValues({
        findings: 'Choc.',
        damage_description: null,
        repair_estimate: '3200.50',
        repair_duration_days: 6,
        recommendations: null,
      }),
    ).toEqual({
      findings: 'Choc.',
      damage_description: '',
      repair_estimate: '3200.50',
      repair_duration_days: '6',
      recommendations: '',
    });
    expect(toReportFormValues(null)).toEqual(emptyReportValues);
  });
});

describe('missingForSubmission', () => {
  it('lists every required field that is empty or blank', () => {
    expect(Object.keys(missingForSubmission({ ...emptyReportValues, findings: '   ' }))).toEqual([
      'findings',
      'damage_description',
      'repair_estimate',
      'repair_duration_days',
    ]);
  });

  it('finds nothing missing in a complete report, recommendations being optional', () => {
    expect(
      missingForSubmission({
        findings: 'Choc.',
        damage_description: 'Aile.',
        repair_estimate: '0',
        repair_duration_days: '3',
        recommendations: '',
      }),
    ).toEqual({});
  });
});