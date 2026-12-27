import { Navigate, Outlet, useLocation } from 'react-router-dom';
import FullScreenLoader from '../../../components/FullScreenLoader';
import { useAuth } from '../../../hooks/useAuth';

/** Toute la partie privée de l'application : attend la vérification de la session, sinon renvoie à la connexion. */
export default function RequireAuth() {
  const { status } = useAuth();
  const location = useLocation();

  if (status === 'idle' || status === 'loading') return <FullScreenLoader />;
  if (status !== 'authenticated') return <Navigate to="/login" replace state={{ from: location }} />;

  return <Outlet />;
}