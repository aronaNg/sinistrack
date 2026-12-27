import AssignmentOutlined from '@mui/icons-material/AssignmentOutlined';
import DirectionsCarOutlined from '@mui/icons-material/DirectionsCarOutlined';
import EngineeringOutlined from '@mui/icons-material/EngineeringOutlined';
import ManageAccountsOutlined from '@mui/icons-material/ManageAccountsOutlined';
import PeopleAltOutlined from '@mui/icons-material/PeopleAltOutlined';
import SpaceDashboardOutlined from '@mui/icons-material/SpaceDashboardOutlined';
import { ALL_ROLES, ROLES, STAFF_ROLES } from '../features/auth/roles';

/** Source unique du menu : chaque entrée n'apparaît que pour les rôles autorisés (miroir des Policies). */
export const navigationItems = [
  { path: '/dashboard', label: 'Tableau de bord', icon: <SpaceDashboardOutlined />, roles: STAFF_ROLES },
  { path: '/claims', label: 'Sinistres', icon: <AssignmentOutlined />, roles: ALL_ROLES },
  { path: '/clients', label: 'Clients', icon: <PeopleAltOutlined />, roles: STAFF_ROLES },
  { path: '/vehicles', label: 'Véhicules', icon: <DirectionsCarOutlined />, roles: STAFF_ROLES },
  { path: '/experts', label: 'Experts', icon: <EngineeringOutlined />, roles: STAFF_ROLES },
  { path: '/users', label: 'Utilisateurs', icon: <ManageAccountsOutlined />, roles: [ROLES.ADMIN] },
];