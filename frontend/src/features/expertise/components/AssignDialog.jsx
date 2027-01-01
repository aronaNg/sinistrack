import { useState } from 'react';
import { useDispatch } from 'react-redux';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import {
  Alert,
  Box,
  Button,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  Stack,
  TextField,
} from '@mui/material';
import { applyServerErrors } from '../../../api/errors';
import FormSelect from '../../../components/form/FormSelect';
import { useGetAvailableExpertsQuery } from '../../experts/expertsApi';
import { showToast } from '../../ui/uiSlice';
import { useAssignExpertMutation } from '../expertiseApi';
import { assignSchema, toAssignPayload } from '../schemas';

const SHRINK = { inputLabel: { shrink: true } };

export default function AssignDialog({ claim, onClose }) {
  const dispatch = useDispatch();
  const { data: experts = [], isLoading } = useGetAvailableExpertsQuery();
  const [assignExpert] = useAssignExpertMutation();
  const [formError, setFormError] = useState(null);

  const {
    register,
    handleSubmit,
    control,
    setError,
    formState: { errors, isSubmitting },
  } = useForm({ resolver: zodResolver(assignSchema), defaultValues: { expert_id: '', scheduled_at: '', notes: '' } });

  const options = experts
    .filter((expert) => expert.user?.is_active !== false)
    .map((expert) => ({
      value: String(expert.id),
      label: `${expert.user?.full_name ?? expert.registration_number} — ${expert.specialization ?? 'Généraliste'} (${expert.active_assignments_count ?? 0} en cours)`,
    }));

  const submit = async (values) => {
    setFormError(null);

    try {
      await assignExpert({ claimId: claim.id, body: toAssignPayload(values) }).unwrap();
      dispatch(showToast({ severity: 'success', message: 'Expert affecté : il a été prévenu.' }));
      onClose();
    } catch (error) {
      setFormError(applyServerErrors(setError, error) ? 'Corrigez les champs signalés.' : error.message);
    }
  };

  return (
    <Dialog open onClose={isSubmitting ? undefined : onClose} fullWidth maxWidth="sm" aria-labelledby="assign-dialog-title">
      <Box component="form" noValidate onSubmit={handleSubmit(submit)}>
        <DialogTitle id="assign-dialog-title">Affecter un expert</DialogTitle>

        <DialogContent>
          <Stack spacing={2} sx={{ pt: 1 }}>
            {formError && <Alert severity="error">{formError}</Alert>}

            <FormSelect
              control={control}
              name="expert_id"
              label="Expert"
              required
              disabled={isLoading}
              options={options}
              helperText={!isLoading && options.length === 0 ? 'Aucun expert disponible.' : undefined}
            />
            <TextField
              label="Date et heure de l'expertise"
              type="datetime-local"
              required
              slotProps={SHRINK}
              error={Boolean(errors.scheduled_at)}
              helperText={errors.scheduled_at?.message}
              {...register('scheduled_at')}
            />
            <TextField
              label="Notes (facultatif)"
              multiline
              minRows={2}
              error={Boolean(errors.notes)}
              helperText={errors.notes?.message}
              {...register('notes')}
            />
          </Stack>
        </DialogContent>

        <DialogActions>
          <Button onClick={onClose} disabled={isSubmitting}>
            Retour
          </Button>
          <Button type="submit" variant="contained" disabled={isSubmitting}>
            Affecter
          </Button>
        </DialogActions>
      </Box>
    </Dialog>
  );
}