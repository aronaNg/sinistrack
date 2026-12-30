import { useState } from 'react';
import {
  Alert,
  Button,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  Stack,
  TextField,
  Typography,
} from '@mui/material';

const MAX_REASON = 1000;

/**
 * Confirmation d'un changement de statut. Le motif est obligatoire pour une annulation.
 * `onConfirm(reason)` doit rejeter avec l'erreur de l'API pour que le refus du serveur s'affiche ici.
 */
export default function StatusDialog({ transition, onClose, onConfirm }) {
  const [reason, setReason] = useState('');
  const [error, setError] = useState(null);
  const [submitting, setSubmitting] = useState(false);

  const isCancellation = transition.status === 'cancelled';
  const isClosing = transition.status === 'closed';

  const submit = async () => {
    const trimmed = reason.trim();

    if (isCancellation && !trimmed) {
      setError('Le motif est obligatoire pour une annulation.');

      return;
    }
    if (trimmed.length > MAX_REASON) {
      setError(`Le motif ne peut pas dépasser ${MAX_REASON} caractères.`);

      return;
    }

    setError(null);
    setSubmitting(true);

    try {
      await onConfirm(trimmed);
    } catch (apiError) {
      setError(apiError.errors?.status?.[0] ?? apiError.errors?.reason?.[0] ?? apiError.message);
      setSubmitting(false);
    }
  };

  return (
    <Dialog open onClose={submitting ? undefined : onClose} fullWidth maxWidth="sm" aria-labelledby="status-dialog-title">
      <DialogTitle id="status-dialog-title">
        {isCancellation ? 'Annuler le dossier' : `Passer en « ${transition.label} »`}
      </DialogTitle>

      <DialogContent>
        <Stack spacing={2} sx={{ pt: 1 }}>
          {isCancellation && (
            <Alert severity="warning">L'annulation est définitive : le dossier ne pourra plus être modifié.</Alert>
          )}
          {isClosing && (
            <Alert severity="warning">
              La clôture est définitive : le dossier ne pourra plus être modifié. Elle exige un rapport d'expertise validé.
            </Alert>
          )}
          {!isCancellation && !isClosing && (
            <Typography color="text.secondary">Le changement de statut sera enregistré dans l'historique du dossier.</Typography>
          )}

          {error && <Alert severity="error">{error}</Alert>}

          <TextField
            label={isCancellation ? 'Motif' : 'Motif (facultatif)'}
            required={isCancellation}
            multiline
            minRows={3}
            value={reason}
            onChange={(event) => setReason(event.target.value)}
            helperText={`${reason.length} / ${MAX_REASON}`}
          />
        </Stack>
      </DialogContent>

      <DialogActions>
        <Button onClick={onClose} disabled={submitting}>
          Retour
        </Button>
        <Button
          variant="contained"
          color={isCancellation ? 'error' : 'primary'}
          onClick={submit}
          disabled={submitting}
        >
          {isCancellation ? "Confirmer l'annulation" : 'Confirmer'}
        </Button>
      </DialogActions>
    </Dialog>
  );
}