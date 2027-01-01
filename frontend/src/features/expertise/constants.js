export const ASSIGNMENT_STATUSES = {
  planned: { label: 'Planifiée', color: 'info' },
  in_progress: { label: 'En cours', color: 'primary' },
  completed: { label: 'Terminée', color: 'success' },
  cancelled: { label: 'Annulée', color: 'default' },
};

export const REPORT_STATUSES = {
  draft: { label: 'Brouillon', color: 'default' },
  submitted: { label: 'Soumis', color: 'info' },
  validated: { label: 'Validé', color: 'success' },
  rejected: { label: 'Rejeté', color: 'error' },
};

/** Un seul rapport ouvert à la fois par dossier. */
export const OPEN_REPORT_STATUSES = ['draft', 'submitted', 'rejected'];