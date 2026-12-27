import { Link as RouterLink } from 'react-router-dom';
import { Box, Button, Typography } from '@mui/material';
import { useAuth } from '../hooks/useAuth';
import { homePathFor } from '../features/auth/roles';

function ErrorPage({ code, title, message }) {
  const { user } = useAuth();

  return (
    <Box sx={{ textAlign: 'center', py: 8 }}>
      <Typography variant="h2" color="primary" sx={{ fontWeight: 700 }}>
        {code}
      </Typography>
      <Typography variant="h5" component="h1" sx={{ mt: 1 }}>
        {title}
      </Typography>
      <Typography color="text.secondary" sx={{ mt: 1, mb: 3 }}>
        {message}
      </Typography>
      <Button component={RouterLink} to={homePathFor(user)} variant="contained">
        Retour à l'accueil
      </Button>
    </Box>
  );
}

export const ForbiddenPage = () => (
  <ErrorPage code="403" title="Accès refusé" message="Votre rôle ne permet pas d'accéder à cette page." />
);

export const NotFoundPage = () => (
  <ErrorPage code="404" title="Page introuvable" message="Cette adresse n'existe pas." />
);