export const DOCUMENT_CATEGORIES = {
  photo: 'Photo',
  accident_report: 'Constat amiable',
  invoice: 'Facture',
  quote: 'Devis',
  expert_report: "Rapport d'expertise (PDF)",
  other: 'Autre',
};

/** Un expert dépose des photos, son rapport et des documents divers ; le reste relève de la gestion. */
export const EXPERT_CATEGORIES = ['photo', 'expert_report', 'other'];

export const ALLOWED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
export const ACCEPT = ALLOWED_MIME_TYPES.join(',');
export const MAX_FILE_SIZE = 10 * 1024 * 1024;

export const categoryOptionsFor = (role) =>
  (role === 'expert' ? EXPERT_CATEGORIES : Object.keys(DOCUMENT_CATEGORIES)).map((value) => ({
    value,
    label: DOCUMENT_CATEGORIES[value],
  }));

/** Contrôle de confort avant l'envoi ; le backend vérifie le contenu réel du fichier. */
export function validateFile(file) {
  if (!ALLOWED_MIME_TYPES.includes(file.type)) return 'Format non accepté (JPEG, PNG, WebP ou PDF uniquement).';
  if (file.size === 0) return 'Le fichier est vide.';
  if (file.size > MAX_FILE_SIZE) return 'Fichier trop volumineux (10 Mo au plus).';

  return null;
}