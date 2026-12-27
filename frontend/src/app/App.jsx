import { useEffect, useMemo } from 'react';
import { useDispatch } from 'react-redux';
import { RouterProvider } from 'react-router-dom';
import { CssBaseline, ThemeProvider } from '@mui/material';
import ToastHost from '../components/ToastHost';
import { fetchCurrentUser } from '../features/auth/authSlice';
import { createAppRouter } from '../routes';
import { theme } from './theme';

export default function App() {
  const dispatch = useDispatch();
  const router = useMemo(() => createAppRouter(), []);

  // Au démarrage : y a-t-il déjà une session ouverte ? Les routes attendent la réponse.
  useEffect(() => {
    dispatch(fetchCurrentUser());
  }, [dispatch]);

  return (
    <ThemeProvider theme={theme}>
      <CssBaseline />
      <RouterProvider router={router} />
      <ToastHost />
    </ThemeProvider>
  );
}