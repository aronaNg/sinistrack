import { Navigate } from 'react-router-dom';
import { homePathFor } from '../features/auth/roles';
import { useAuth } from '../hooks/useAuth';

/** Renvoie l'utilisateur connecté vers l'accueil de son rôle (tableau de bord, ou missions pour un expert). */
export default function HomeRedirect() {
  const { user } = useAuth();

  return <Navigate to={homePathFor(user)} replace />;
}