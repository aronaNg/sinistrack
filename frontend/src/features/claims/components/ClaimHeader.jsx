import { Link as RouterLink } from 'react-router-dom';
import { useDispatch } from 'react-redux';
import { Box, Button, Chip, Stack, Typography } from '@mui/material';
import ArrowBackIcon from '@mui/icons-material/ArrowBack';
import EditOutlined from '@mui/icons-material/EditOutlined';
import { useAuth } from '../../../hooks/useAuth';
import { HANDLER_ROLES } from '../../auth/roles';
import { showToast } from '../../ui/uiSlice';
import { useArchiveClaimMutation, useUnarchiveClaimMutation } from '../claimsApi';
import { FINAL_STATUSES, INCIDENT_TYPES } from '../constants';
import StatusActions from './StatusActions';
import StatusChip from './StatusChip';

export default function ClaimHeader({ claim }) {
  const dispatch = useDispatch();
  const { hasRole } = useAuth();
  const [archive, { isLoading: archiving }] = useArchiveClaimMutation();
  const [unarchive, { isLoading: unarchiving }] = useUnarchiveClaimMutation();

  const canHandle = hasRole(...HANDLER_ROLES);
  const isFinal = FINAL_STATUSES.includes(claim.status);

  const toggleArchive = async () => {
    const restoring = Boolean(claim.archived_at);

    try {
      await (restoring ? unarchive(claim.id) : archive(claim.id)).unwrap();
      dispatch(showToast({ severity: 'success', message: restoring ? 'Dossier restauré.' : 'Dossier archivé.' }));
    } catch (error) {
      dispatch(showToast({ severity: 'error', message: error.message }));
    }
  };

  return (
    <Box sx={{ mb: 3 }}>
      <Button component={RouterLink} to="/claims" startIcon={<ArrowBackIcon />} size="small" sx={{ mb: 1 }}>
        Sinistres
      </Button>

      <Stack direction={{ xs: 'column', md: 'row' }} spacing={2} sx={{ justifyContent: 'space-between' }}>
        <Box>
          <Stack direction="row" spacing={1} useFlexGap sx={{ alignItems: 'center', flexWrap: 'wrap' }}>
            <Typography variant="h5" component="h1">
              {claim.claim_number}
            </Typography>
            <StatusChip status={claim.status} label={claim.status_label} />
            {claim.is_overdue && <Chip size="small" color="error" label="En retard" />}
            {claim.archived_at && <Chip size="small" variant="outlined" label="Archivé" />}
          </Stack>
          <Typography variant="body2" color="text.secondary">
            {[claim.client.full_name, claim.vehicle.registration_number, INCIDENT_TYPES[claim.incident_type]]
              .filter(Boolean)
              .join(' · ')}
          </Typography>
        </Box>

        {canHandle && (
          <Stack direction="row" spacing={1} useFlexGap sx={{ flexWrap: 'wrap', alignItems: 'flex-start' }}>
            {!isFinal && (
              <Button component={RouterLink} to={`/claims/${claim.id}/edit`} variant="outlined" startIcon={<EditOutlined />}>
                Modifier
              </Button>
            )}
            <StatusActions claim={claim} />
            {isFinal && (
              <Button variant="outlined" onClick={toggleArchive} disabled={archiving || unarchiving}>
                {claim.archived_at ? 'Restaurer' : 'Archiver'}
              </Button>
            )}
          </Stack>
        )}
      </Stack>
    </Box>
  );
}