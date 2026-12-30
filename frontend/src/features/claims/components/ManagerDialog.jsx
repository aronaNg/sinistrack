import { useState } from 'react';
import { useDispatch } from 'react-redux';
import {
  Alert,
  Button,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  MenuItem,
  Stack,
  TextField,
} from '@mui/material';
import { showToast } from '../../ui/uiSlice';
import { useGetManagersQuery } from '../../users/usersApi';
import { useChangeClaimManagerMutation } from '../claimsApi';

/** Changement de gestionnaire (administrateur) : seuls les gestionnaires actifs sont proposés. */
export default function ManagerDialog({ claim, onClose }) {
  const dispatch = useDispatch();
  const { data: managers = [], isLoading } = useGetManagersQuery();
  const [changeManager] = useChangeClaimManagerMutation();
  const [value, setValue] = useState(claim.manager ? String(claim.manager.id) : '');
  const [error, setError] = useState(null);
  const [submitting, setSubmitting] = useState(false);

  const unchanged = !value || value === String(claim.manager?.id);

  const submit = async () => {
    setError(null);
    setSubmitting(true);

    try {
      await changeManager({ id: claim.id, manager_id: Number(value) }).unwrap();
      dispatch(showToast({ severity: 'success', message: 'Gestionnaire modifié.' }));
      onClose();
    } catch (apiError) {
      setError(apiError.errors?.manager_id?.[0] ?? apiError.message);
      setSubmitting(false);
    }
  };

  return (
    <Dialog open onClose={submitting ? undefined : onClose} fullWidth maxWidth="xs" aria-labelledby="manager-dialog-title">
      <DialogTitle id="manager-dialog-title">Changer de gestionnaire</DialogTitle>

      <DialogContent>
        <Stack spacing={2} sx={{ pt: 1 }}>
          {error && <Alert severity="error">{error}</Alert>}

          <TextField
            select
            fullWidth
            label="Gestionnaire"
            value={value}
            disabled={isLoading}
            onChange={(event) => setValue(event.target.value)}
          >
            {managers.map((manager) => (
              <MenuItem key={manager.id} value={String(manager.id)}>
                {manager.full_name}
              </MenuItem>
            ))}
          </TextField>
        </Stack>
      </DialogContent>

      <DialogActions>
        <Button onClick={onClose} disabled={submitting}>
          Retour
        </Button>
        <Button variant="contained" onClick={submit} disabled={submitting || unchanged}>
          Enregistrer
        </Button>
      </DialogActions>
    </Dialog>
  );
}