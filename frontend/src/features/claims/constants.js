export const CLAIM_STATUSES = {
  declared: { label: 'Déclaré', color: 'default' },
  under_analysis: { label: "En cours d'analyse", color: 'info' },
  awaiting_expertise: { label: "En attente d'expertise", color: 'warning' },
  expertise_scheduled: { label: 'Expertise planifiée', color: 'secondary' },
  expertise_in_progress: { label: 'Expertise en cours', color: 'primary' },
  report_submitted: { label: 'Rapport soumis', color: 'info' },
  awaiting_validation: { label: 'En attente de validation', color: 'warning' },
  rejected: { label: 'Rejeté', color: 'error' },
  closed: { label: 'Clôturé', color: 'success' },
  cancelled: { label: 'Annulé', color: 'default' },
};

export const SEVERITIES = {
  low: { label: 'Faible', color: 'success' },
  medium: { label: 'Moyenne', color: 'info' },
  high: { label: 'Élevée', color: 'warning' },
  critical: { label: 'Critique', color: 'error' },
};

export const INCIDENT_TYPES = {
  collision: 'Collision',
  theft: 'Vol',
  vandalism: 'Vandalisme',
  fire: 'Incendie',
  natural_disaster: 'Catastrophe naturelle',
  glass_breakage: 'Bris de glace',
  other: 'Autre',
};

const toOptions = (map) =>
  Object.entries(map).map(([value, item]) => ({ value, label: typeof item === 'string' ? item : item.label }));

export const STATUS_OPTIONS = toOptions(CLAIM_STATUSES);
export const SEVERITY_OPTIONS = toOptions(SEVERITIES);
export const INCIDENT_TYPE_OPTIONS = toOptions(INCIDENT_TYPES);

export const FINAL_STATUSES = ['closed', 'cancelled'];