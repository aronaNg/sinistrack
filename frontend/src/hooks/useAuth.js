import { useSelector } from 'react-redux';
import { hasRole } from '../features/auth/roles';
import { selectAuthStatus, selectUser } from '../features/auth/authSlice';

export function useAuth() {
  const user = useSelector(selectUser);
  const status = useSelector(selectAuthStatus);

  return {
    user,
    status,
    isAuthenticated: status === 'authenticated',
    hasRole: (...roles) => hasRole(user, ...roles),
  };
}