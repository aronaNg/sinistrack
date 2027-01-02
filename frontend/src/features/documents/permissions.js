import { FINAL_STATUSES } from '../claims/constants';
import { HANDLER_ROLES, ROLES, hasRole } from '../auth/roles';

const isFinal = (claim) => FINAL_STATUSES.includes(claim.status);

/** Un dossier clôturé ou annulé est figé : plus de dépôt ni de suppression. */
export const canUploadDocument = (user, claim) => hasRole(user, ...HANDLER_ROLES, ROLES.EXPERT) && !isFinal(claim);

/** L'équipe de gestion supprime tout ; un expert uniquement ses propres dépôts. */
export const canDeleteDocument = (user, item, claim) =>
  !isFinal(claim) &&
  (hasRole(user, ...HANDLER_ROLES) || (hasRole(user, ROLES.EXPERT) && item.uploaded_by?.id === user.id));