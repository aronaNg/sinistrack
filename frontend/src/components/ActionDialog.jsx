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
 * Confirmation d'une action, avec un motif facultatif ou obligatoire (`reasonLabel`).
 * `onConfirm(reason)` doit rejeter avec l'erreur de l'API pour que le refus du serveur s'affiche ici.
 */
export default function ActionDialog({
  title,
  description,
  warning,
  reasonLabel,
  reasonRequired = false,
  confirmLabel,
  confirmColor = 'primary',
  onConfirm,
  onClose,
}) {
  const [reason, setReason] = useState('');
  const [error, setError] = useState(null);
  const [submitting, setSubmitting] = useState(false);

  const submit = async () => {
    const trimmed = reason.trim();

    if (reasonRequired && !trimmed) {
      setError('Le motif est obligatoire.');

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
      setError(Object.values(apiError.errors ?? {}).flat()[0] ?? apiError.message);
      setSubmitting(false);
    }
  };

  return (
    <Dialog open onClose={submitting ? undefined : onClose} fullWidth maxWidth="sm" aria-labelledby="action-dialog-title">
      <DialogTitle id="action-dialog-title">{title}</DialogTitle>

      <DialogContent>
        <Stack spacing={2} sx={{ pt: 1 }}>
          {description && <Typography color="text.secondary">{description}</Typography>}
          {warning && <Alert severity="warning">{warning}</Alert>}
          {error && <Alert severity="error">{error}</Alert>}

          {reasonLabel && (
            <TextField
              label={reasonLabel}
              required={reasonRequired}
              multiline
              minRows={3}
              value={reason}
              onChange={(event) => setReason(event.target.value)}
              helperText={`${reason.length} / ${MAX_REASON}`}
            />
          )}
        </Stack>
      </DialogContent>

      <DialogActions>
        <Button onClick={onClose} disabled={submitting}>
          Retour
        </Button>
        <Button variant="contained" color={confirmColor} onClick={submit} disabled={submitting}>
          {confirmLabel}
        </Button>
      </DialogActions>
    </Dialog>
  );
}