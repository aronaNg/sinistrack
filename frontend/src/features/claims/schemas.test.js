import { describe, expect, it } from 'vitest';
import { emptyClaimValues, toClaimPayload, toFormValues } from './claimForm';
import { claimSchema } from './schemas';

const valid = {
  client_id: '12',
  vehicle_id: '8',
  insurer_id: '2',
  policy_number: '',
  incident_date: '2026-12-01T14:30',
  incident_location: 'Besançon',
  incident_type: 'collision',
  severity: 'medium',
  description: 'Collision entre deux véhicules.',
  estimated_amount: '',
  due_at: '',
};

const messages = (values) => {
  const result = claimSchema.safeParse(values);

  return result.success ? [] : result.error.issues.map((issue) => issue.message);
};

describe('claimSchema', () => {
  it('accepts a complete claim', () => {
    expect(claimSchema.safeParse(valid).success).toBe(true);
  });

  it('requires the mandatory fields', () => {
    const errors = messages(emptyClaimValues);

    expect(errors).toContain('Sélectionnez un client.');
    expect(errors).toContain('Sélectionnez un véhicule.');
    expect(errors).toContain('Sélectionnez un assureur.');
    expect(errors).toContain('La date du sinistre est obligatoire.');
    expect(errors).toContain('Le lieu est obligatoire.');
    expect(errors).toContain('La description est obligatoire.');
  });

  it('refuses an incident in the future', () => {
    expect(messages({ ...valid, incident_date: '2999-01-01T10:00' })).toContain(
      'La date du sinistre ne peut pas être dans le futur.',
    );
  });

  it('refuses a due date before the incident', () => {
    expect(messages({ ...valid, due_at: '2026-11-01T10:00' })).toContain("L'échéance ne peut pas précéder le sinistre.");
    expect(messages({ ...valid, due_at: '2026-12-20T10:00' })).toEqual([]);
  });

  it.each([['12,50'], ['1800'], ['0.5'], ['']])('accepts the amount "%s"', (amount) => {
    expect(messages({ ...valid, estimated_amount: amount })).toEqual([]);
  });

  it.each([['10.123'], ['-5'], ['abc'], ['10000000000']])('refuses the amount "%s"', (amount) => {
    expect(messages({ ...valid, estimated_amount: amount })).toHaveLength(1);
  });
});

describe('toClaimPayload', () => {
  it('converts the form values to the API format', () => {
    const payload = toClaimPayload(
      { ...valid, policy_number: ' POL-77 ', estimated_amount: '2500,50', due_at: '2026-12-20T18:00' },
      { includeClient: true },
    );

    expect(payload).toMatchObject({
      client_id: 12,
      vehicle_id: 8,
      insurer_id: 2,
      policy_number: 'POL-77',
      estimated_amount: '2500.50',
      incident_type: 'collision',
    });
    expect(payload.incident_date).toMatch(/^2026-12-01T\d{2}:30:00\.000Z$/);
    expect(payload.due_at).toMatch(/^2026-12-20T/);
  });

  it('sends nulls for the empty optional fields', () => {
    const payload = toClaimPayload(valid, { includeClient: true });

    expect(payload).toMatchObject({ policy_number: null, estimated_amount: null, due_at: null });
  });

  it('leaves the client and the vehicle out when editing', () => {
    const payload = toClaimPayload(valid, { includeClient: false });

    expect(payload).not.toHaveProperty('client_id');
    expect(payload).not.toHaveProperty('vehicle_id');
  });
});

describe('toFormValues', () => {
  it('turns a claim from the API into form values', () => {
    const values = toFormValues({
      client: { id: 12 },
      vehicle: { id: 8 },
      insurer: { id: 2 },
      policy_number: null,
      incident_date: '2026-12-01T14:30:00+00:00',
      incident_location: 'Besançon',
      incident_type: 'collision',
      severity: 'medium',
      description: 'Collision.',
      estimated_amount: '2500.50',
      due_at: null,
    });

    expect(values).toMatchObject({
      client_id: '12',
      vehicle_id: '8',
      insurer_id: '2',
      policy_number: '',
      estimated_amount: '2500.50',
      due_at: '',
    });
  });

  it('starts empty for a new claim', () => {
    expect(toFormValues(null)).toEqual(emptyClaimValues);
  });
});