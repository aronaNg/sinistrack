import { fromInputDateTime, toInputDateTime } from '../../utils/format';

export const emptyClaimValues = {
  client_id: '',
  vehicle_id: '',
  insurer_id: '',
  policy_number: '',
  incident_date: '',
  incident_location: '',
  incident_type: '',
  severity: '',
  description: '',
  estimated_amount: '',
  due_at: '',
};

/** Sinistre de l'API → valeurs du formulaire (tout en chaînes, comme les champs). */
export function toFormValues(claim) {
  if (!claim) return emptyClaimValues;

  return {
    client_id: String(claim.client.id),
    vehicle_id: String(claim.vehicle.id),
    insurer_id: String(claim.insurer.id),
    policy_number: claim.policy_number ?? '',
    incident_date: toInputDateTime(claim.incident_date),
    incident_location: claim.incident_location,
    incident_type: claim.incident_type,
    severity: claim.severity,
    description: claim.description,
    estimated_amount: claim.estimated_amount ?? '',
    due_at: toInputDateTime(claim.due_at),
  };
}

/** Valeurs du formulaire → corps de la requête. Le client et le véhicule ne sont envoyés qu'à la création. */
export function toClaimPayload(values, { includeClient }) {
  const payload = {
    insurer_id: Number(values.insurer_id),
    policy_number: values.policy_number.trim() || null,
    incident_date: fromInputDateTime(values.incident_date),
    incident_location: values.incident_location.trim(),
    incident_type: values.incident_type,
    severity: values.severity,
    description: values.description.trim(),
    estimated_amount: values.estimated_amount ? values.estimated_amount.replace(',', '.') : null,
    due_at: fromInputDateTime(values.due_at),
  };

  if (includeClient) {
    payload.client_id = Number(values.client_id);
    payload.vehicle_id = Number(values.vehicle_id);
  }

  return payload;
}