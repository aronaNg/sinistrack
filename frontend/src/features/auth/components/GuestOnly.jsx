import { Navigate, Outlet, useLocation } from 'react-router-dom';
import FullScreenLoader from '../../../components/FullScreenLoader';
import { useAuth } from '../../../hooks/useAuth';
import { homePathFor } from '../roles';

/** Pages publiques (connexion…) : un utilisateur déjà connecté est renvoyé vers sa page d'accueil. */
export default function GuestOnly() {
  const { status, user } = useAuth();
  const location = useLocation();

  if (status === 'idle' || status === 'loading') return <FullScreenLoader />;

  if (status === 'authenticated') {
    const from = location.state?.from?.pathname;

    return <Navigate to={from && from !== '/login' ? from : homePathFor(user)} replace />;
  }

  return <Outlet />;
}