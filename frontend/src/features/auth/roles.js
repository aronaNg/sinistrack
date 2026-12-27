export const ROLES = {
  ADMIN: 'admin',
  MANAGER: 'manager',
  EXPERT: 'expert',
  SUPERVISOR: 'supervisor',
};

export const ROLE_LABELS = {
  admin: 'Administrateur',
  manager: 'Gestionnaire',
  expert: 'Expert automobile',
  supervisor: 'Superviseur',
};

/** Administrateur, gestionnaire et superviseur voient tous les dossiers. */
export const STAFF_ROLES = [ROLES.ADMIN, ROLES.MANAGER, ROLES.SUPERVISOR];

/** Administrateur et gestionnaire traitent les dossiers. */
export const HANDLER_ROLES = [ROLES.ADMIN, ROLES.MANAGER];

export const ALL_ROLES = Object.values(ROLES);

export const hasRole = (user, ...roles) => Boolean(user) && roles.includes(user.role);

/** Page d'accueil selon le rôle : l'expert arrive sur ses missions, les autres sur le tableau de bord. */
export const homePathFor = (user) => (user?.role === ROLES.EXPERT ? '/claims' : '/dashboard');