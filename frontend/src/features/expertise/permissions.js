import { HANDLER_ROLES, ROLES, hasRole } from '../auth/roles';
import { OPEN_REPORT_STATUSES } from './constants';

const isHandler = (user) => hasRole(user, ...HANDLER_ROLES);
const isOwnerExpert = (user, expert) => hasRole(user, ROLES.EXPERT) && Boolean(user.expert) && user.expert.id === expert?.id;

export const canAssign = (user, claim) => isHandler(user) && claim.status === 'awaiting_expertise';

export const canCancelAssignment = (user, assignment) => isHandler(user) && assignment.status === 'planned';

export const canStartAssignment = (user, assignment) =>
  assignment.status === 'planned' && (isHandler(user) || isOwnerExpert(user, assignment.expert));

/** L'expert dont l'expertise est démarrée, tant qu'aucun rapport n'est ouvert. */
export const canCreateReport = (user, claim, assignments, reports) =>
  claim.status === 'expertise_in_progress' &&
  assignments.some((assignment) => assignment.status === 'in_progress' && isOwnerExpert(user, assignment.expert)) &&
  !reports.some((report) => OPEN_REPORT_STATUSES.includes(report.status));

/** Un brouillon ou un rapport rejeté se modifie ; un rapport soumis ou validé est figé. */
export const canEditReport = (user, report) =>
  ['draft', 'rejected'].includes(report.status) && isOwnerExpert(user, report.expert);

/** Validation et rejet : le dossier doit être « En attente de validation ». */
export const canReviewReport = (user, claim, report) =>
  isHandler(user) && report.status === 'submitted' && claim.status === 'awaiting_validation';