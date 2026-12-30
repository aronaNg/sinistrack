import { useState } from 'react';
import { Controller, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Alert, Box, Button, FormControlLabel, Stack, Switch, TextField } from '@mui/material';
import { applyServerErrors } from '../../../api/errors';
import { useAddClaimNoteMutation } from '../claimsApi';
import { noteSchema } from '../schemas';

/**
 * Ajout d'un commentaire. `canChooseVisibility` : seule l'équipe de gestion peut écrire une note interne ;
 * un expert écrit toujours une note visible par tous.
 */
export default function NoteForm({ claimId, canChooseVisibility }) {
  const [addNote] = useAddClaimNoteMutation();
  const [formError, setFormError] = useState(null);

  const {
    register,
    handleSubmit,
    control,
    reset,
    setError,
    formState: { errors, isSubmitting },
  } = useForm({
    resolver: zodResolver(noteSchema),
    defaultValues: { content: '', is_internal: canChooseVisibility },
  });

  const submit = async (values) => {
    setFormError(null);

    try {
      await addNote({ id: claimId, content: values.content.trim(), is_internal: canChooseVisibility && values.is_internal }).unwrap();
      reset({ content: '', is_internal: values.is_internal });
    } catch (error) {
      if (!applyServerErrors(setError, error)) setFormError(error.message);
    }
  };

  return (
    <Box component="form" noValidate onSubmit={handleSubmit(submit)}>
      <Stack spacing={1.5}>
        {formError && <Alert severity="error">{formError}</Alert>}

        <TextField
          label="Nouveau commentaire"
          multiline
          minRows={3}
          error={Boolean(errors.content)}
          helperText={errors.content?.message}
          {...register('content')}
        />

      <Stack direction="row" spacing={1} useFlexGap sx={{ justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap' }}>
          {canChooseVisibility ? (
            <Controller
              name="is_internal"
              control={control}
              render={({ field }) => (
                <FormControlLabel
                  control={<Switch checked={field.value} onChange={(event) => field.onChange(event.target.checked)} />}
                  label="Note interne (invisible pour l'expert)"
                />
              )}
            />
          ) : (
            <span />
          )}
          <Button type="submit" variant="contained" disabled={isSubmitting}>
            Publier
          </Button>
        </Stack>
      </Stack>
    </Box>
  );
}