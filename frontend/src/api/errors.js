/** Erreur d'API normalisée : toujours un statut, un message lisible et les erreurs par champ. */
export class ApiError extends Error {
  constructor({ status = 0, message = 'Une erreur est survenue.', errors = {} } = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors;
  }
}

const DEFAULT_MESSAGES = {
  0: 'Impossible de joindre le serveur. Vérifiez votre connexion.',
  401: 'Votre session a expiré. Reconnectez-vous.',
  403: "Vous n'avez pas les droits nécessaires pour cette action.",
  404: 'Ressource introuvable.',
  419: 'Votre session a expiré. Rechargez la page.',
  429: 'Trop de requêtes. Réessayez dans quelques instants.',
};

export function normalizeError(error) {
  if (error instanceof ApiError) return error;

  const response = error?.response;
  if (!response) return new ApiError({ status: 0, message: DEFAULT_MESSAGES[0] });

  const { status, data } = response;
  const fallback =
    DEFAULT_MESSAGES[status] ??
    (status >= 500 ? 'Une erreur est survenue. Réessayez plus tard.' : 'Requête invalide.');

  return new ApiError({ status, message: data?.message || fallback, errors: data?.errors ?? {} });
}

/** Version sérialisable (objet simple), exigée par Redux Toolkit pour les actions rejetées. */
export function toPlainError(error) {
  const { status, message, errors } = normalizeError(error);
  return { status, message, errors };
}

/**
 * Affiche les erreurs de validation du serveur sous les champs d'un formulaire React Hook Form.
 * Renvoie true si au moins une erreur de champ a été appliquée.
 */
export function applyServerErrors(setError, error) {
  const entries = Object.entries(error?.errors ?? {});

  entries.forEach(([field, messages]) => {
    setError(field, {
      type: 'server',
      message: Array.isArray(messages) ? messages[0] : String(messages),
    });
  });

  return entries.length > 0;
}