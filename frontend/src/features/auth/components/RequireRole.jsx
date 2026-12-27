import { Outlet } from 'react-router-dom';
import { ForbiddenPage } from '../../../components/ErrorPages';
import { useAuth } from '../../../hooks/useAuth';

/**
 * Réserve des routes à certains rôles. C'est de l'ergonomie, pas de la sécurité :
 * le backend refuse de toute façon (403) ce que le rôle n'a pas le droit de faire.
 */
export default function RequireRole({ roles }) {
  const { hasRole } = useAuth();

  return hasRole(...roles) ? <Outlet /> : <ForbiddenPage />;
}