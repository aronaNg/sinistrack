import { useState } from 'react';
import { Link as RouterLink, useNavigate, useSearchParams } from 'react-router-dom';
import { useDispatch } from 'react-redux';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Alert, Box, Button, Link, Stack, TextField, Typography } from '@mui/material';
import { authApi } from '../../../api/auth';
import { applyServerErrors } from '../../../api/errors';
import { showToast } from '../../ui/uiSlice';
import { resetPasswordSchema } from '../schemas';

export default function ResetPasswordPage() {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const dispatch = useDispatch();
  const [formError, setFormError] = useState(null);

  // Le lien de l'email contient le jeton et l'adresse
  const token = params.get('token');
  const email = params.get('email');

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm({
    resolver: zodResolver(resetPasswordSchema),
    defaultValues: { password: '', password_confirmation: '' },
  });

  const onSubmit = async (values) => {
    setFormError(null);

    try {
      await authApi.resetPassword({ token, email, ...values });
      dispatch(showToast({ severity: 'success', message: 'Mot de passe réinitialisé. Vous pouvez vous connecter.' }));
      navigate('/login', { replace: true });
    } catch (error) {
      // Une erreur sur « email » signifie lien invalide ou expiré : ce n'est pas un champ du formulaire
      const { email: linkErrors, ...fieldErrors } = error.errors ?? {};
      const applied = applyServerErrors(setError, { errors: fieldErrors });

      if (linkErrors) setFormError(linkErrors[0]);
      else if (!applied) setFormError(error.message);
    }
  };

  if (!token || !email) {
    return (
      <Stack spacing={2}>
        <Alert severity="error">Ce lien de réinitialisation est incomplet. Demandez-en un nouveau.</Alert>
        <Link component={RouterLink} to="/forgot-password" variant="body2" align="center">
          Demander un nouveau lien
        </Link>
      </Stack>
    );
  }

  return (
    <Box component="form" noValidate onSubmit={handleSubmit(onSubmit)}>
      <Typography variant="h6" component="h1" sx={{ mb: 1 }}>
        Nouveau mot de passe
      </Typography>
      <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
        12 caractères minimum, avec une minuscule, une majuscule et un chiffre.
      </Typography>

      <Stack spacing={2}>
        {formError && <Alert severity="error">{formError}</Alert>}

        <TextField
          label="Nouveau mot de passe"
          type="password"
          autoComplete="new-password"
          autoFocus
          error={Boolean(errors.password)}
          helperText={errors.password?.message}
          {...register('password')}
        />
        <TextField
          label="Confirmation"
          type="password"
          autoComplete="new-password"
          error={Boolean(errors.password_confirmation)}
          helperText={errors.password_confirmation?.message}
          {...register('password_confirmation')}
        />

        <Button type="submit" variant="contained" size="large" disabled={isSubmitting}>
          {isSubmitting ? 'Enregistrement…' : 'Réinitialiser le mot de passe'}
        </Button>

        <Link component={RouterLink} to="/login" variant="body2" align="center">
          Retour à la connexion
        </Link>
      </Stack>
    </Box>
  );
}