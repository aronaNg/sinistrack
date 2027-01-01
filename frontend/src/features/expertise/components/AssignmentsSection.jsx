import { useState } from 'react';
import { useDispatch } from 'react-redux';
import { Alert, Box, Button, Card, CardContent, Skeleton, Stack, Typography } from '@mui/material';
import ActionDialog from '../../../components/ActionDialog';
import { useAuth } from '../../../hooks/useAuth';
import { formatDateTime } from '../../../utils/format';
import { showToast } from '../../ui/uiSlice';
import { ASSIGNMENT_STATUSES } from '../constants';
import { useCancelAssignmentMutation, useStartExpertiseMutation } from '../expertiseApi';
import { canAssign, canCancelAssignment, canStartAssignment } from '../permissions';
import AssignDialog from './AssignDialog';
import StatusBadge from './StatusBadge';

export default function AssignmentsSection({ claim, assignments, loading, error }) {
  const dispatch = useDispatch();
  const { user, hasRole } = useAuth();
  const [assigning, setAssigning] = useState(false);
  const [cancelling, setCancelling] = useState(null);
  const [startExpertise, { isLoading: starting }] = useStartExpertiseMutation();
  const [cancelAssignment] = useCancelAssignmentMutation();

  const ordered = [...assignments].sort((a, b) => b.id - a.id);
  const earlyStage = ['declared', 'under_analysis'].includes(claim.status);

  const handleStart = async (assignment) => {
    try {
      await startExpertise({ claimId: claim.id, assignmentId: assignment.id }).unwrap();
      dispatch(showToast({ severity: 'success', message: 'Expertise démarrée.' }));
    } catch (apiError) {
      dispatch(showToast({ severity: 'error', message: apiError.message }));
    }
  };

  const handleCancel = async (reason) => {
    await cancelAssignment({ claimId: claim.id, assignmentId: cancelling.id, reason }).unwrap();

    dispatch(showToast({ severity: 'success', message: 'Affectation annulée : le dossier est de nouveau en attente d\'expertise.' }));
    setCancelling(null);
  };

  return (
    <Box>
      <Stack direction="row" spacing={2} sx={{ mb: 1.5, justifyContent: 'space-between', alignItems: 'center' }}>
        <Typography variant="h6" component="h2">
          Affectations
        </Typography>
        {canAssign(user, claim) && (
          <Button variant="contained" onClick={() => setAssigning(true)}>
            Affecter un expert
          </Button>
        )}
      </Stack>

      {loading && <Skeleton variant="rounded" height={90} />}
      {error && <Alert severity="error">{error.message}</Alert>}

      {!loading && !error && ordered.length === 0 && (
        <>
          <Typography color="text.secondary">Aucune affectation pour le moment.</Typography>
          {earlyStage && hasRole('admin', 'manager') && (
            <Typography variant="caption" color="text.secondary">
              Le dossier doit être « En attente d'expertise » pour affecter un expert.
            </Typography>
          )}
        </>
      )}

      <Stack spacing={1.5}>
        {ordered.map((assignment) => (
          <Card key={assignment.id}>
            <CardContent>
              <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2} sx={{ justifyContent: 'space-between' }}>
                <Box>
                  <Stack direction="row" spacing={1} useFlexGap sx={{ alignItems: 'center', flexWrap: 'wrap' }}>
                    <Typography variant="subtitle1" sx={{ fontWeight: 600 }}>
                      {assignment.expert.full_name}
                    </Typography>
                    <StatusBadge statuses={ASSIGNMENT_STATUSES} status={assignment.status} />
                  </Stack>
                  <Typography variant="body2" color="text.secondary">
                    {[assignment.expert.specialization, assignment.expert.registration_number].filter(Boolean).join(' · ')}
                  </Typography>
                  <Typography variant="body2" sx={{ mt: 1 }}>
                    Expertise prévue le {formatDateTime(assignment.scheduled_at)}
                  </Typography>
                  {assignment.notes && (
                    <Typography variant="body2" sx={{ whiteSpace: 'pre-wrap' }}>
                      {assignment.notes}
                    </Typography>
                  )}
                  <Typography variant="caption" color="text.secondary">
                    Affecté par {assignment.assigned_by?.full_name ?? '—'} le {formatDateTime(assignment.assigned_at)}
                  </Typography>
                </Box>

                <Stack direction="row" spacing={1} useFlexGap sx={{ flexWrap: 'wrap', alignItems: 'flex-start' }}>
                  {canStartAssignment(user, assignment) && (
                    <Button variant="contained" onClick={() => handleStart(assignment)} disabled={starting}>
                      Démarrer l'expertise
                    </Button>
                  )}
                  {canCancelAssignment(user, assignment) && (
                    <Button color="error" variant="outlined" onClick={() => setCancelling(assignment)}>
                      Annuler l'affectation
                    </Button>
                  )}
                </Stack>
              </Stack>
            </CardContent>
          </Card>
        ))}
      </Stack>

      {assigning && <AssignDialog claim={claim} onClose={() => setAssigning(false)} />}

      {cancelling && (
        <ActionDialog
          title="Annuler l'affectation"
          warning="Le dossier repassera « En attente d'expertise » et l'expert sera prévenu."
          reasonLabel="Motif (facultatif)"
          confirmLabel="Confirmer l'annulation"
          confirmColor="error"
          onConfirm={handleCancel}
          onClose={() => setCancelling(null)}
        />
      )}
    </Box>
  );
}