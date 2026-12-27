import { useState } from 'react';
import { Link as RouterLink } from 'react-router-dom';
import { useDispatch, useSelector } from 'react-redux';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Alert, Box, Button, IconButton, InputAdornment, Link, Stack, TextField, Typography } from '@mui/material';
import Visibility from '@mui/icons-material/Visibility';
import VisibilityOff from '@mui/icons-material/VisibilityOff';
import { login, selectSessionExpired } from '../authSlice';
import { loginSchema } from '../schemas';

export default function LoginPage() {
  const dispatch = useDispatch();
  const sessionExpired = useSelector(selectSessionExpired);
  const [formError, setFormError] = useState(null);
  const [showPassword, setShowPassword] = useState(false);

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm({ resolver: zodResolver(loginSchema), defaultValues: { email: '', password: '' } });

  // Après une connexion réussie, GuestOnly renvoie vers la page demandée ou l'accueil du rôle
  const onSubmit = async (values) => {
    setFormError(null);

    try {
      await dispatch(login(values)).unwrap();
    } catch (error) {
      setFormError(error.message);
    }
  };

  return (
    <Box component="form" noValidate onSubmit={handleSubmit(onSubmit)}>
      <Typography variant="h6" component="h1" sx={{ mb: 2 }}>
        Connexion
      </Typography>

      <Stack spacing={2}>
        {sessionExpired && !formError && <Alert severity="warning">Votre session a expiré. Reconnectez-vous.</Alert>}
        {formError && <Alert severity="error">{formError}</Alert>}

        <TextField
          label="Adresse email"
          type="email"
          autoComplete="username"
          autoFocus
          error={Boolean(errors.email)}
          helperText={errors.email?.message}
          {...register('email')}
        />

        <TextField
          label="Mot de passe"
          type={showPassword ? 'text' : 'password'}
          autoComplete="current-password"
          error={Boolean(errors.password)}
          helperText={errors.password?.message}
          slotProps={{
            input: {
              endAdornment: (
                <InputAdornment position="end">
                  <IconButton
                    aria-label={showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
                    onClick={() => setShowPassword((visible) => !visible)}
                    edge="end"
                  >
                    {showPassword ? <VisibilityOff /> : <Visibility />}
                  </IconButton>
                </InputAdornment>
              ),
            },
          }}
          {...register('password')}
        />

        <Button type="submit" variant="contained" size="large" disabled={isSubmitting}>
          {isSubmitting ? 'Connexion…' : 'Se connecter'}
        </Button>

        <Link component={RouterLink} to="/forgot-password" variant="body2" align="center">
          Mot de passe oublié ?
        </Link>
      </Stack>
    </Box>
  );
}