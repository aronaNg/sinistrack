import { useState } from 'react';
import { useDispatch } from 'react-redux';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Alert, Box, Button, Stack, TextField } from '@mui/material';
import { applyServerErrors } from '../../../api/errors';
import { showToast } from '../../ui/uiSlice';
import { useCreateReportMutation, useSubmitReportMutation, useUpdateReportMutation } from '../expertiseApi';
import { missingForSubmission, reportSchema, toReportFormValues, toReportPayload } from '../schemas';

const REQUIRED_HINT = 'Obligatoire pour soumettre le rapport.';

/**
 * Rédaction d'un rapport (`report` vaut null pour un nouveau rapport) ou correction d'un brouillon / rapport rejeté.
 * Le brouillon peut être incomplet ; la soumission exige les quatre champs principaux.
 */
export default function ReportForm({ claim, report, onClose }) {
  const dispatch = useDispatch();
  const [createReport] = useCreateReportMutation();
  const [updateReport] = useUpdateReportMutation();
  const [submitReport] = useSubmitReportMutation();
  const [formError, setFormError] = useState(null);
  // Le rapport enregistré : si la soumission échoue après l'enregistrement, un nouvel essai le met à jour au lieu d'en créer un second
  const [saved, setSaved] = useState(report);

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm({ resolver: zodResolver(reportSchema), defaultValues: toReportFormValues(report) });

  const persist = async (values) => {
    const body = toReportPayload(values);
    const result = saved
      ? await updateReport({ claimId: claim.id, reportId: saved.id, body }).unwrap()
      : await createReport({ claimId: claim.id, body }).unwrap();

    setSaved(result);

    return result;
  };

  const handleError = (error) => {
    setFormError(applyServerErrors(setError, error) ? 'Corrigez les champs signalés.' : error.message);
  };

  const saveDraft = handleSubmit(async (values) => {
    setFormError(null);

    try {
      await persist(values);
      dispatch(showToast({ severity: 'success', message: 'Brouillon enregistré.' }));
      onClose();
    } catch (error) {
      handleError(error);
    }
  });

  const saveAndSubmit = handleSubmit(async (values) => {
    setFormError(null);

    const missing = missingForSubmission(values);
    if (Object.keys(missing).length > 0) {
      Object.entries(missing).forEach(([field, message]) => setError(field, { type: 'required', message }));
      setFormError('Complétez les champs obligatoires pour soumettre le rapport.');

      return;
    }

    try {
      const result = await persist(values);
      await submitReport({ claimId: claim.id, reportId: result.id }).unwrap();

      dispatch(showToast({ severity: 'success', message: 'Rapport soumis : le gestionnaire a été prévenu.' }));
      onClose();
    } catch (error) {
      handleError(error);
    }
  });

  const field = (name) => ({
    error: Boolean(errors[name]),
    helperText: errors[name]?.message,
    ...register(name),
  });

  return (
    <Box
      component="form"
      noValidate
      onSubmit={(event) => {
        event.preventDefault();
        saveDraft();
      }}
    >
      <Stack spacing={2}>
        {report?.status === 'rejected' && (
          <Alert severity="warning">
            Rapport rejeté : « {report.rejection_reason} ». Enregistrer vos corrections le repassera en brouillon.
          </Alert>
        )}
        {formError && <Alert severity="error">{formError}</Alert>}

        <TextField label="Constats" multiline minRows={4} {...field('findings')} helperText={errors.findings?.message ?? REQUIRED_HINT} />
        <TextField
          label="Description des dommages"
          multiline
          minRows={4}
          {...field('damage_description')}
          helperText={errors.damage_description?.message ?? REQUIRED_HINT}
        />

        <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', sm: '1fr 1fr' } }}>
          <TextField
            label="Estimation des réparations (€)"
            inputMode="decimal"
            {...field('repair_estimate')}
            helperText={errors.repair_estimate?.message ?? REQUIRED_HINT}
          />
          <TextField
            label="Durée estimée (jours)"
            inputMode="numeric"
            {...field('repair_duration_days')}
            helperText={errors.repair_duration_days?.message ?? REQUIRED_HINT}
          />
        </Box>

        <TextField label="Recommandations" multiline minRows={3} {...field('recommendations')} />

        <Stack direction="row" spacing={1} useFlexGap sx={{ justifyContent: 'flex-end', flexWrap: 'wrap' }}>
          <Button onClick={onClose} disabled={isSubmitting}>
            Annuler
          </Button>
          <Button variant="outlined" onClick={saveDraft} disabled={isSubmitting}>
            Enregistrer le brouillon
          </Button>
          <Button variant="contained" onClick={saveAndSubmit} disabled={isSubmitting}>
            Enregistrer et soumettre
          </Button>
        </Stack>
      </Stack>
    </Box>
  );
}