import { createBrowserRouter, Navigate } from 'react-router-dom';
import { NotFoundPage } from '../components/ErrorPages';
import PlaceholderPage from '../components/PlaceholderPage';
import GuestOnly from '../features/auth/components/GuestOnly';
import RequireAuth from '../features/auth/components/RequireAuth';
import RequireRole from '../features/auth/components/RequireRole';
import ForgotPasswordPage from '../features/auth/pages/ForgotPasswordPage';
import LoginPage from '../features/auth/pages/LoginPage';
import ResetPasswordPage from '../features/auth/pages/ResetPasswordPage';
import { HANDLER_ROLES, ROLES, STAFF_ROLES, homePathFor } from '../features/auth/roles';
import SettingsPage from '../features/settings/pages/SettingsPage';
import { useAuth } from '../hooks/useAuth';
import AppLayout from '../layouts/AppLayout';
import AuthLayout from '../layouts/AuthLayout';

function HomeRedirect() {
  const { user } = useAuth();

  return <Navigate to={homePathFor(user)} replace />;
}

const soon = (title, step) => <PlaceholderPage title={title} step={step} />;

export const routes = [
  {
    element: <AuthLayout />,
    children: [
      {
        element: <GuestOnly />,
        children: [
          { path: '/login', element: <LoginPage /> },
          { path: '/forgot-password', element: <ForgotPasswordPage /> },
        ],
      },
      // Accessible même connecté : le lien de l'email peut être ouvert depuis n'importe quelle session
      { path: '/reset-password', element: <ResetPasswordPage /> },
    ],
  },
  {
    element: <RequireAuth />,
    children: [
      {
        element: <AppLayout />,
        children: [
          { index: true, element: <HomeRedirect /> },

          {
            element: <RequireRole roles={STAFF_ROLES} />,
            children: [
              { path: 'dashboard', element: soon('Tableau de bord', '6e') },
              { path: 'clients', element: soon('Clients', '6d') },
              { path: 'clients/:id', element: soon('Fiche client', '6d') },
              { path: 'vehicles', element: soon('Véhicules', '6d') },
              { path: 'experts', element: soon('Experts', '6d') },
            ],
          },

          // Sinistres : tous les rôles (l'expert ne reçoit que ses dossiers, filtrés par le backend)
          { path: 'claims', element: soon('Sinistres', '6b') },
          {
            element: <RequireRole roles={HANDLER_ROLES} />,
            children: [
              { path: 'claims/create', element: soon('Déclarer un sinistre', '6b') },
              { path: 'claims/:id/edit', element: soon('Modifier le sinistre', '6b') },
            ],
          },
          { path: 'claims/:id', element: soon('Fiche sinistre', '6c') },

          {
            element: <RequireRole roles={[ROLES.ADMIN]} />,
            children: [{ path: 'users', element: soon('Utilisateurs', '6d') }],
          },

          { path: 'notifications', element: soon('Notifications', '6d') },
          { path: 'settings', element: <SettingsPage /> },
          { path: '*', element: <NotFoundPage /> },
        ],
      },
    ],
  },
];

export const createAppRouter = () => createBrowserRouter(routes);