import { useState } from 'react';
import { Link as RouterLink } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Alert, Box, Button, Link, Stack, TextField, Typography } from '@mui/material';
import { authApi } from '../../../api/auth';
import { forgotPasswordSchema } from '../schemas';

export default function ForgotPasswordPage() {
  const [message, setMessage] = useState(null);
  const [formError, setFormError] = useState(null);

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm({ resolver: zodResolver(forgotPasswordSchema), defaultValues: { email: '' } });

  const onSubmit = async ({ email }) => {
    setFormError(null);

    try {
      // La réponse est identique que l'adresse existe ou non : on ne révèle rien
      setMessage(await authApi.forgotPassword(email));
    } catch (error) {
      setFormError(error.message);
    }
  };

  return (
    <Box component="form" noValidate onSubmit={handleSubmit(onSubmit)}>
      <Typography variant="h6" component="h1" sx={{ mb: 1 }}>
        Mot de passe oublié
      </Typography>
      <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
        Saisissez votre adresse email : vous recevrez un lien pour choisir un nouveau mot de passe.
      </Typography>

      <Stack spacing={2}>
        {message && <Alert severity="success">{message}</Alert>}
        {formError && <Alert severity="error">{formError}</Alert>}

        {!message && (
          <>
            <TextField
              label="Adresse email"
              type="email"
              autoComplete="username"
              autoFocus
              error={Boolean(errors.email)}
              helperText={errors.email?.message}
              {...register('email')}
            />
            <Button type="submit" variant="contained" size="large" disabled={isSubmitting}>
              {isSubmitting ? 'Envoi…' : 'Envoyer le lien'}
            </Button>
          </>
        )}

        <Link component={RouterLink} to="/login" variant="body2" align="center">
          Retour à la connexion
        </Link>
      </Stack>
    </Box>
  );
}